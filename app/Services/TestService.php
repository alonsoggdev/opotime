<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionModel;
use App\Models\TestAttemptModel;
use CodeIgniter\Database\BaseBuilder;

// Creación y corrección de simulacros tipo test. Lo usan la app (TestController) y el servidor MCP,
// para que un test preparado por el asistente de IA del usuario funcione igual que uno de la app.
class TestService
{
    // Test con preguntas elegidas una a una: es parcial, así que cuenta para las estadísticas y los fallos, pero no da
    // temas por estudiados ni completa nada del calendario o de la sesión de hoy
    public const MODE_CUSTOM = 'custom';

    public const MAX_CUSTOM_QUESTIONS = 200;

    public const MAX_TITLE = 120;

    // Genera un simulacro con preguntas aleatorias. $data ya validado:
    // { mode: full|topics|failed|exam, question_count, duration_minutes?, topic_ids?, category_ids?, include_untagged?, exam_id?, prioritize_failed?,
    //   balanced?, include_learning? }
    // 'prioritize_failed' (solo en 'topics') da prioridad a las preguntas más falladas o en blanco, mezcladas con el resto.
    // 'balanced' reparte las preguntas por igual entre los temas. 'include_learning' (solo en 'failed') añade las
    // falladas que ya se han acertado alguna vez pero siguen en repetición espaciada, primero las que tocan ya.
    // 'failed' admite el mismo filtro por temas que 'topics'. exam_id es la prueba tipo test (por defecto,
    // la primera del proceso): da la penalización y el reparto, y en 'full' limita las preguntas a su temario.
    // Devuelve el detalle del test (con 'shortfall') o un mensaje de error.
    public function create(int $userId, array $data): array|string
    {
        $exam  = $this->testExam($userId, $data['exam_id'] ?? null);
        $mode  = (string) $data['mode'];
        $count = (int) $data['question_count'];

        // Huecos del reparto por bloques que no se han podido cubrir (modo 'exam')
        $shortfall = [];

        if ($mode === 'exam') {
            $picked = $this->pickByDistribution($userId, $exam);
            if (is_string($picked)) {
                return ($picked);
            }
            [$questionIds, $shortfall] = $picked;
        } else {
            $builder = $this->candidates($userId, $exam, $mode, $data);
            if (is_string($builder)) {
                return $builder;
            }

            // Repaso de un tema: primero las que más veces se han fallado o dejado en blanco, mezcladas con el resto
            $questionIds = $mode === 'topics' && ! empty($data['prioritize_failed'])
                ? $this->pickPrioritizingFailed($builder, $count)
                : (! empty($data['balanced'])
                    ? $this->chooseBalanced($builder->select('q.topic_id')->get()->getResultArray(), $count)
                    : $this->pickRandom($builder, $count, $mode === 'failed' && ! empty($data['include_learning'])));
        }

        if ($questionIds === []) {
            return (match ($mode) {
                'failed' => 'No tienes preguntas falladas pendientes',
                'review' => 'No tienes preguntas falladas ni temas pendientes de repaso',
                'topics' => 'No hay preguntas para esa selección',
                'exam'   => 'No tienes preguntas en los bloques del reparto',
                default  => 'Aún no tienes preguntas en tu banco',
            });
        }

        // Con 'proportional_duration' el tiempo se recalcula con las preguntas que tiene de verdad el test
        // (puede haber menos de las pedidas), manteniendo la proporción preguntas/tiempo del examen real
        $duration = ($data['duration_minutes'] ?? '') !== '' ? (int) $data['duration_minutes'] : null;
        if ($duration !== null && ! empty($data['proportional_duration'])) {
            $duration = $this->proportionalMinutes($exam, count($questionIds)) ?? $duration;
        }

        return [
            ...$this->store($userId, $exam, $mode, $questionIds, $duration),
            'shortfall' => $shortfall,
        ];
    }

    // Test con unas preguntas ya elegidas (el repaso mixto del día), con el tiempo proporcional al del examen real
    public function createFromQuestions(int $userId, string $mode, array $questionIds): array
    {
        $exam = $this->testExam($userId, null);

        return $this->store($userId, $exam, $mode, $questionIds, $this->proportionalMinutes($exam, count($questionIds)));
    }

    // Minutos para $count preguntas al ritmo del examen real; null si la prueba no tiene nº de preguntas o tiempo
    private function proportionalMinutes(?array $exam, int $count): ?int
    {
        $questions = (int) ($exam['test_question_count'] ?? 0);
        $minutes   = (int) ($exam['test_duration_minutes'] ?? 0);

        return $questions > 0 && $minutes > 0 ? max(1, (int) round($count * $minutes / $questions)) : null;
    }

    private function store(int $userId, ?array $exam, string $mode, array $questionIds, ?int $duration): array
    {
        $now          = date('Y-m-d H:i:s');
        $attemptModel = new TestAttemptModel();
        $attemptModel->insert([
            'user_id'          => $userId,
            'exam_id'          => $exam ? (int) $exam['id'] : null,
            'mode'             => $mode,
            'question_count'   => count($questionIds),
            'duration_minutes' => $duration,
            'penalty'          => round((float) ($exam['test_penalty'] ?? 0), 4),
            'status'           => 'in_progress',
            'started_at'       => $now,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);
        $attemptId = (int) $attemptModel->getInsertID();

        $db = db_connect();
        foreach ($questionIds as $i => $questionId) {
            $db->table('test_attempt_answers')->insert([
                'test_attempt_id' => $attemptId,
                'question_id'     => $questionId,
                'position'        => $i + 1,
                'created_at'      => $now,
            ]);
        }

        return $this->detail($attemptModel->find($attemptId));
    }

    // Preguntas al azar; con $dueFirst, antes las falladas que toca repetir ya según su repetición espaciada
    private function pickRandom(BaseBuilder $builder, int $count, bool $dueFirst): array
    {
        if ($dueFirst) {
            $builder->join('question_schedules qs', 'qs.question_id = q.id', 'left')
                ->orderBy('(qs.due_date IS NOT NULL AND qs.due_date <= CURDATE()) DESC', '', false);
        }

        return array_map('intval', array_column($builder->orderBy('RAND()', '', false)->limit($count)->get()->getResultArray(), 'id'));
    }

    // $rows: [{ id, topic_id }]. Reparte $count preguntas por igual entre los temas (si uno se queda sin preguntas,
    // las completan los demás) para que todos lleguen al mínimo que actualiza su repaso. Devuelve los ids mezclados.
    public function chooseBalanced(array $rows, int $count): array
    {
        shuffle($rows);
        $byTopic = [];
        foreach ($rows as $r) {
            $byTopic[(int) ($r['topic_id'] ?? 0)][] = (int) $r['id'];
        }

        $picked = [];
        while ($byTopic !== [] && count($picked) < $count) {
            foreach ($byTopic as $topic => $ids) {
                if (count($picked) >= $count) {
                    break;
                }
                $picked[] = array_pop($byTopic[$topic]);
                if ($byTopic[$topic] === []) {
                    unset($byTopic[$topic]);
                }
            }
        }
        shuffle($picked);

        return $picked;
    }

    // Parte del test de repaso que sale de las preguntas más falladas; el resto es del tema en general
    public const REVIEW_FAILED_SHARE = 0.6;

    // Elige $count preguntas del builder dando prioridad a las que más veces se han fallado o dejado en blanco
    // (en tests completados). Ver choosePrioritizingFailed para el reparto.
    private function pickPrioritizingFailed(BaseBuilder $builder, int $count): array
    {
        $failCount = "(SELECT COUNT(*) FROM test_attempt_answers taa
                JOIN test_attempts ta ON ta.id = taa.test_attempt_id
                WHERE taa.question_id = q.id AND ta.status = 'completed' AND taa.result IN ('wrong', 'blank'))";

        return $this->choosePrioritizingFailed($builder->select("{$failCount} AS fail_count", false)->get()->getResultArray(), $count);
    }

    // $rows: [{ id, fail_count }]. Hasta REVIEW_FAILED_SHARE del test son las más falladas (a igualdad de fallos,
    // al azar); el resto, preguntas del tema que no se han fallado, al azar. Si faltan de un tipo se completa con
    // el otro. Devuelve los ids mezclados.
    public function choosePrioritizingFailed(array $rows, int $count): array
    {
        // Mezclar antes de ordenar desempata al azar (el orden de PHP 8 es estable)
        shuffle($rows);

        $failed  = array_values(array_filter($rows, static fn ($r) => (int) $r['fail_count'] > 0));
        $general = array_values(array_filter($rows, static fn ($r) => (int) $r['fail_count'] === 0));
        usort($failed, static fn ($a, $b) => (int) $b['fail_count'] <=> (int) $a['fail_count']);

        $fromFailed  = array_slice($failed, 0, min(count($failed), (int) ceil($count * self::REVIEW_FAILED_SHARE)));
        $fromGeneral = array_slice($general, 0, $count - count($fromFailed));
        $picked      = [...$fromFailed, ...$fromGeneral];

        // Sin preguntas generales suficientes, se completa con más falladas
        if (count($picked) < $count) {
            $picked = [...$picked, ...array_slice($failed, count($fromFailed), $count - count($picked))];
        }

        shuffle($picked);

        return array_map(static fn ($r) => (int) $r['id'], $picked);
    }

    // Test "rápido" de unos temas o bloques, con el tiempo proporcional al del examen real si no se indica.
    // Con question_ids lleva exactamente esas preguntas, en ese orden, y es parcial (ver MODE_CUSTOM).
    // Lo usan el MCP (create_practice_test) y el calendario de estudio. $opts:
    // { mode?: full|topics|failed|review, topic_ids?, block_ids?, question_count?, duration_minutes?, only_failed?,
    //   balanced?, include_learning?, question_ids?, title? }
    // Los temas, los bloques y el título deben venir ya validados, y question_ids sin repetidos. Devuelve el resumen del test o un mensaje de error.
    public function createPractice(int $userId, array $opts): array|string
    {
        $exam      = service('process')->defaultExam($userId, ProcessService::TEST_TYPES);
        $examCount = (int) ($exam['test_question_count'] ?? 0);
        $count     = isset($opts['question_count']) && is_numeric($opts['question_count'])
            ? max(1, min(200, (int) $opts['question_count']))
            : ($examCount > 0 ? $examCount : 20);

        $topicIds = array_values(array_map('intval', (array) ($opts['topic_ids'] ?? [])));
        $blockIds = array_values(array_map('intval', (array) ($opts['block_ids'] ?? [])));
        $filtered = $topicIds !== [] || $blockIds !== [];

        $mode = $opts['mode'] ?? (! empty($opts['only_failed']) ? 'failed' : ($filtered ? 'topics' : 'full'));
        $data = [
            'mode'             => $mode,
            'question_count'   => $count,
            'exam_id'          => $exam['id'] ?? null,
            'balanced'         => $opts['balanced'] ?? false,
            'include_learning' => $opts['include_learning'] ?? false,
        ];
        if ($filtered && in_array($mode, ['topics', 'failed', 'review'], true)) {
            $data['topic_ids']    = $topicIds;
            $data['category_ids'] = $blockIds;
        }

        $questionIds = $opts['question_ids'] ?? null;
        if ($questionIds !== null) {
            $missing = $this->missingQuestions($userId, $questionIds);
            if ($missing !== []) {
                return 'Estas preguntas no están en su banco: ' . implode(', ', $missing) . '. No se ha creado el test. Consulta list_questions.';
            }
        }

        $result = $questionIds !== null
            ? $this->createFromQuestions($userId, self::MODE_CUSTOM, $questionIds)
            : $this->create($userId, $data);
        if (is_string($result)) {
            return $result;
        }

        // Tiempo: el indicado o proporcional al del examen real (con el nº real de preguntas del test)
        $real    = (int) $result['test']['question_count'];
        $minutes = array_key_exists('duration_minutes', $opts) && $opts['duration_minutes'] !== null
            ? max(0, (int) $opts['duration_minutes'])
            : ($this->proportionalMinutes($exam, $real) ?? 0);
        $testId = (int) $result['test']['id'];
        $title  = $opts['title'] ?? null;
        (new TestAttemptModel())->update($testId, ['duration_minutes' => $minutes > 0 ? $minutes : null, 'title' => $title]);

        return [
            'test_id'          => $testId,
            ...($title !== null ? ['title' => $title] : []),
            'question_count'   => $real,
            'duration_minutes' => $minutes ?: null,
            'penalty'          => (float) $result['test']['penalty'],
            'app_url'          => service('oauth')->frontendUrl() . '/tests?open=' . $testId,
            'topics'           => array_values(array_unique(array_filter(array_map(
                static fn ($q) => $q['topic_title'] ?? null,
                $result['questions'],
            )))),
        ];
    }

    // De esas preguntas, las que no están en el banco del usuario (no existen o son de otro)
    private function missingQuestions(int $userId, array $questionIds): array
    {
        $own = array_column(
            db_connect()->table('questions')->select('id')->where('user_id', $userId)->whereIn('id', $questionIds)->get()->getResultArray(),
            'id',
        );

        return array_values(array_diff($questionIds, array_map('intval', $own)));
    }

    // Preguntas que pueden salir en un test de los modos full/topics/failed/review. Devuelve el builder
    // (select q.id) o un mensaje de error si el filtro no es válido.
    private function candidates(int $userId, ?array $exam, string $mode, array $data): BaseBuilder|string
    {
        $builder = db_connect()->table('questions q')
            ->select('q.id')
            ->join('topics t', 't.id = q.topic_id', 'left')
            ->where('q.user_id', $userId);

        // Filtro por temas: obligatorio en modo 'topics' y opcional en 'failed'
        // (si no llega ningún campo de filtro, las falladas salen de todo el banco)
        $hasFilter = array_key_exists('topic_ids', $data)
            || array_key_exists('category_ids', $data)
            || array_key_exists('include_untagged', $data);

        if ($mode === 'topics' || (in_array($mode, ['failed', 'review'], true) && $hasFilter)) {
            $topicIds        = array_map('intval', (array) ($data['topic_ids'] ?? []));
            $categoryIds     = array_map('intval', (array) ($data['category_ids'] ?? []));
            $includeUntagged = ! empty($data['include_untagged']);

            if ($topicIds === [] && $categoryIds === [] && ! $includeUntagged) {
                return 'Elige al menos un tema o bloque';
            }

            $builder->groupStart();
            // Condición neutra para poder encadenar orWhere* sin preocuparse del primero
            $builder->where('1 = 0', null, false);
            if ($topicIds !== []) {
                $builder->orWhereIn('q.topic_id', $topicIds);
            }
            if ($categoryIds !== []) {
                $builder->orWhereIn('q.category_id', $categoryIds)
                    ->orWhereIn('t.category_id', $categoryIds);
            }
            if ($includeUntagged) {
                $builder->orGroupStart()
                    ->where('q.topic_id', null)
                    ->where('q.category_id', null);
                $this->onlyExamUntagged($builder, $exam);
                $builder->groupEnd();
            }
            $builder->groupEnd();
        }

        // Test completo de una prueba: preguntas de su temario efectivo y las que no tienen tema
        if ($mode === 'full' && $exam !== null) {
            $topicIds = service('process')->effectiveTopicIds((int) $exam['id']);
            $builder->groupStart()->groupStart()->where('q.topic_id', null);
            $this->onlyExamUntagged($builder, $exam);
            $builder->groupEnd();
            if ($topicIds !== []) {
                $builder->orWhereIn('q.topic_id', $topicIds);
            }
            $builder->groupEnd();
        }

        // Preguntas cuya última respuesta (en un test completado) fue fallo o blanco
        $lastFailed = "(SELECT taa.result FROM test_attempt_answers taa
                JOIN test_attempts ta ON ta.id = taa.test_attempt_id
                WHERE taa.question_id = q.id AND ta.status = 'completed' AND taa.result IS NOT NULL
                ORDER BY ta.completed_at DESC, taa.id DESC LIMIT 1) IN ('wrong', 'blank')";

        if ($mode === 'failed') {
            $builder->groupStart()->where($lastFailed, null, false);
            if (! empty($data['include_learning'])) {
                $builder->orWhere('q.id IN (SELECT question_id FROM question_schedules WHERE due_date IS NOT NULL)', null, false);
            }
            $builder->groupEnd();
        }

        // Repaso inteligente: las falladas y las de temas ya estudiados cuyo repaso toca (o está vencido)
        if ($mode === 'review') {
            $builder->groupStart()
                ->where($lastFailed, null, false)
                ->orWhere("q.topic_id IN (SELECT ut.topic_id FROM user_topics ut
                    WHERE ut.user_id = " . $userId . " AND ut.status <> 'not_started'
                    AND ut.next_review_at IS NOT NULL AND ut.next_review_at <= NOW())", null, false)
                ->groupEnd();
        }

        return $builder;
    }

    // Cuántas preguntas entran con ese filtro (modos full/topics/failed), o un mensaje de error
    public function available(int $userId, array $data): int|string
    {
        $builder = $this->candidates($userId, $this->testExam($userId, $data['exam_id'] ?? null), (string) $data['mode'], $data);

        return is_string($builder) ? $builder : $builder->countAllResults();
    }

    // Corrige, guarda la nota y actualiza el SM-2 de los temas (salvo en un test parcial). El test debe existir, ser del usuario y estar en curso.
    // $answers: [{ question_id, option_ids: [], possible_option_ids?: [] }]
    // possible_option_ids son las opciones entre las que se dudó; no afectan a la nota. Una pregunta con
    // dudas y sin contestar cuenta como en blanco.
    public function complete(int $userId, array $attempt, array $answers): array
    {
        $id           = (int) $attempt['id'];
        $attemptModel = new TestAttemptModel();
        $selectedByQuestion = [];
        $possibleByQuestion = [];
        foreach ($answers as $answer) {
            $answer     = (array) $answer;
            $questionId = (int) ($answer['question_id'] ?? 0);
            $selectedByQuestion[$questionId] = array_map('intval', (array) ($answer['option_ids'] ?? []));
            $possibleByQuestion[$questionId] = array_map('intval', (array) ($answer['possible_option_ids'] ?? []));
        }

        $scoring = service('testScoring');
        $rows    = (new QuestionModel())->attachOptions(
            // Preguntas borradas desde que empezó el test no se pueden corregir: se ignoran
            array_values(array_filter(
                array_map(static fn ($row) => [...$row, 'id' => $row['question_id']], $attemptModel->findAnswers($id)),
                static fn ($row) => $row['statement'] !== null,
            )),
        );

        $db     = db_connect();
        $graded  = [];
        $results = [];
        $counts  = ['correct' => 0, 'wrong' => 0, 'blank' => 0];

        foreach ($rows as $row) {
            $validIds   = array_map(static fn ($o) => (int) $o['id'], $row['options']);
            $correctIds = array_map(
                static fn ($o) => (int) $o['id'],
                array_filter($row['options'], static fn ($o) => (int) $o['is_correct'] === 1),
            );
            // Ignorar IDs que no pertenecen a la pregunta
            $selected = array_values(array_intersect($selectedByQuestion[(int) $row['question_id']] ?? [], $validIds));
            // Se puede dudar sin contestar (queda en blanco); las posibles no pueden repetir las contestadas
            $possible = array_values(array_diff(
                array_intersect($possibleByQuestion[(int) $row['question_id']] ?? [], $validIds),
                $selected,
            ));
            $result = $scoring->gradeQuestion($correctIds, $selected);

            $counts[$result]++;
            $results[(int) $row['question_id']] = $result;
            $graded[] = ['topic_id' => $row['topic_id'], 'result' => $result];

            $db->table('test_attempt_answers')
                ->where('test_attempt_id', $id)
                ->where('question_id', (int) $row['question_id'])
                ->update([
                    'selected_option_ids' => $selected === [] ? null : json_encode($selected),
                    'possible_option_ids' => $possible === [] ? null : json_encode(array_values(array_unique($possible))),
                    'result'              => $result,
                ]);
        }

        $now   = date('Y-m-d H:i:s');
        $total = count($rows);

        $attemptModel->update($id, [
            'status'         => 'completed',
            'question_count' => $total,
            'correct_count'  => $counts['correct'],
            'wrong_count'    => $counts['wrong'],
            'blank_count'    => $counts['blank'],
            'score'          => $scoring->score($counts['correct'], $counts['wrong'], $total, (float) $attempt['penalty']),
            'completed_at'   => $now,
            'updated_at'     => $now,
        ]);

        // Las falladas vuelven a tocar a los 1, 3, 7 y 21 días
        service('questionSchedule')->record($userId, $results, substr($now, 0, 10));

        // Un test parcial no mide el tema: ni lo da por estudiado ni mueve su repaso
        $topicSummary = $attempt['mode'] === self::MODE_CUSTOM
            ? []
            : $scoring->applyToTopics($userId, $scoring->groupByTopic($graded), $now);

        return [
            ...$this->detail($attemptModel->find($id)),
            'topic_summary' => $topicSummary,
        ];
    }

    // Simulacro con sus preguntas. Mientras está en curso no se envía qué opción es correcta.
    public function detail(array $attempt): array
    {
        $completed = $attempt['status'] === 'completed';
        $rows      = (new TestAttemptModel())->findAnswers((int) $attempt['id']);

        $questions = (new QuestionModel())->attachOptions(
            array_map(static fn ($row) => [...$row, 'id' => $row['question_id']], $rows),
        );

        $attemptId = (int) $attempt['id'];
        $inNotes   = $this->questionsInNotes((int) $attempt['user_id'], array_map(static fn ($q) => (int) $q['question_id'], $questions));
        $questions = array_map(function (array $q) use ($completed, $attemptId, $inNotes): array {
            // Un test corregido muestra la respuesta que era correcta entonces, aunque luego se haya cambiado
            if ($completed && $q['past_correct_option_ids'] !== null) {
                $correct      = array_map('intval', (array) json_decode((string) $q['past_correct_option_ids'], true));
                $q['options'] = array_map(static fn (array $o) => [...$o, 'is_correct' => in_array((int) $o['id'], $correct, true) ? 1 : 0], $q['options']);
            }
            unset($q['past_correct_option_ids'], $q['past_topic_id']);
            $q['in_notes'] = isset($inNotes[(int) $q['question_id']]);
            $q['options'] = $this->shuffleOptions($q['options'], $attemptId, (int) $q['question_id']);
            foreach (['selected_option_ids', 'possible_option_ids'] as $field) {
                $q[$field] = $q[$field] !== null
                    ? array_map('intval', (array) json_decode((string) $q[$field], true))
                    : [];
            }
            // Se indica si hay varias correctas (para elegir casillas o radio), pero no cuáles
            $q['is_multiple'] = count(array_filter($q['options'], static fn ($o) => (int) $o['is_correct'] === 1)) > 1;
            if (! $completed) {
                $q['options'] = array_map(static function (array $o): array {
                    unset($o['is_correct']);

                    return $o;
                }, $q['options']);
                unset($q['explanation']);
            }
            unset($q['id']);

            return $q;
        }, $questions);

        return ['test' => $attempt, 'questions' => $questions];
    }

    // Preguntas (de las dadas) que el usuario ya ha enviado a sus apuntes: [question_id => true]
    private function questionsInNotes(int $userId, array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }

        $rows = db_connect()->table('topic_note_questions')
            ->select('question_id')
            ->where('user_id', $userId)
            ->whereIn('question_id', $questionIds)
            ->get()
            ->getResultArray();

        return array_fill_keys(array_map('intval', array_column($rows, 'question_id')), true);
    }

    // Desordena las opciones para que no se memorice la letra de la respuesta. El orden depende solo
    // del test y la pregunta, así que es distinto en cada test pero estable al recargar uno concreto.
    // Si alguna opción se refiere a otras ("La a y la b son correctas", "a y c", "Ambas", "Todas/Ninguna
    // de las anteriores"...) pierde el sentido al cambiar de sitio, así que esa pregunta no se baraja.
    private function shuffleOptions(array $options, int $attemptId, int $questionId): array
    {
        foreach ($options as $o) {
            if (QuestionModel::referencesOtherOptions((string) $o['text'])) {
                return $options;
            }
        }

        usort($options, static fn ($a, $b) => crc32("{$attemptId}-{$questionId}-{$a['id']}") <=> crc32("{$attemptId}-{$questionId}-{$b['id']}"));

        return $options;
    }

    // Preguntas sin tema: las de la prueba y las que no son de ninguna
    private function onlyExamUntagged($builder, ?array $exam): void
    {
        if ($exam !== null) {
            $builder->groupStart()
                ->where('q.exam_id', null)
                ->orWhere('q.exam_id', (int) $exam['id'])
                ->groupEnd();
        }
    }

    // Prueba tipo test (o mixta) del usuario: la indicada o la primera del proceso activo
    private function testExam(int $userId, mixed $examId): ?array
    {
        if ($examId !== null && $examId !== '') {
            $exam = service('process')->findOwnedExam($userId, (int) $examId);
            if ($exam !== null && in_array($exam['type'], ProcessService::TEST_TYPES, true)) {
                return $exam;
            }
        }

        return service('process')->defaultExam($userId, ProcessService::TEST_TYPES);
    }

    // Elige preguntas al azar según el reparto por bloques de la prueba.
    // El bloque de una pregunta es el suyo o, si no tiene, el de su tema.
    // Devuelve [ids en orden de los grupos, huecos sin cubrir] o un mensaje de error.
    private function pickByDistribution(int $userId, ?array $exam): array|string
    {
        $groups = json_decode((string) ($exam['test_block_distribution'] ?? ''), true);

        if (! is_array($groups) || $groups === []) {
            return 'Esta prueba no tiene reparto de preguntas por bloques';
        }

        $ids       = [];
        $shortfall = [];

        foreach ($groups as $group) {
            $categoryIds = array_map('intval', (array) ($group['category_ids'] ?? []));
            $count       = (int) ($group['count'] ?? 0);
            if ($categoryIds === [] || $count <= 0) {
                continue;
            }

            $builder = db_connect()->table('questions q')
                ->select('q.id')
                ->join('topics t', 't.id = q.topic_id', 'left')
                ->where('q.user_id', $userId)
                ->whereIn('COALESCE(q.category_id, t.category_id)', $categoryIds, false);
            if ($ids !== []) {
                $builder->whereNotIn('q.id', $ids);
            }

            $found = array_map(
                'intval',
                array_column($builder->orderBy('RAND()', '', false)->limit($count)->get()->getResultArray(), 'id'),
            );

            if (count($found) < $count) {
                $shortfall[] = ['category_ids' => $categoryIds, 'requested' => $count, 'available' => count($found)];
            }

            $ids = [...$ids, ...$found];
        }

        return [$ids, $shortfall];
    }
}
