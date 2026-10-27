<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\QuestionModel;
use App\Models\TestAttemptModel;
use App\Services\ProcessService;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Simulacros tipo test sobre el banco de preguntas del usuario
class TestController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/tests — historial de simulacros + estadísticas de aciertos por tema y bloque
    public function index(): ResponseInterface
    {
        $userId   = (int) $this->request->user['id'];
        $attempts = (new TestAttemptModel())->findForUser($userId);

        return $this->respond([
            'tests' => $attempts,
            'total' => count($attempts),
            'stats' => $this->stats($userId),
        ]);
    }

    // GET /api/tests/:id
    public function show(int $id): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $attempt = (new TestAttemptModel())->findOwned($userId, $id);

        if ($attempt === null) {
            return $this->failNotFound('Test no encontrado');
        }

        return $this->respond($this->detail($attempt));
    }

    // POST /api/tests — genera un simulacro con preguntas aleatorias
    // { mode: full|topics|failed|exam, question_count, duration_minutes?, topic_ids?, category_ids?, include_untagged?, exam_id? }
    // 'failed' admite el mismo filtro por temas que 'topics'. exam_id es la prueba tipo test (por defecto,
    // la primera del proceso): da la penalización y el reparto, y en 'full' limita las preguntas a su temario.
    public function create(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, [
            'mode'             => 'required|in_list[full,topics,failed,exam]',
            'question_count'   => 'required|integer|greater_than[0]|less_than_equal_to[500]',
            'duration_minutes' => 'permit_empty|integer|greater_than[0]',
            'exam_id'          => 'permit_empty|integer',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $exam  = $this->testExam($userId, $data['exam_id'] ?? null);
        $mode  = (string) $data['mode'];
        $count = (int) $data['question_count'];

        // Huecos del reparto por bloques que no se han podido cubrir (modo 'exam')
        $shortfall = [];

        if ($mode === 'exam') {
            $picked = $this->pickByDistribution($userId, $exam);
            if (is_string($picked)) {
                return $this->fail($picked);
            }
            [$questionIds, $shortfall] = $picked;
        } else {
            $builder = db_connect()->table('questions q')
                ->select('q.id')
                ->join('topics t', 't.id = q.topic_id', 'left')
                ->where('q.user_id', $userId);

            // Filtro por temas: obligatorio en modo 'topics' y opcional en 'failed'
            // (si no llega ningún campo de filtro, las falladas salen de todo el banco)
            $hasFilter = array_key_exists('topic_ids', $data)
                || array_key_exists('category_ids', $data)
                || array_key_exists('include_untagged', $data);

            if ($mode === 'topics' || ($mode === 'failed' && $hasFilter)) {
                $topicIds        = array_map('intval', (array) ($data['topic_ids'] ?? []));
                $categoryIds     = array_map('intval', (array) ($data['category_ids'] ?? []));
                $includeUntagged = ! empty($data['include_untagged']);

                if ($topicIds === [] && $categoryIds === [] && ! $includeUntagged) {
                    return $this->fail('Elige al menos un tema o bloque');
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

            if ($mode === 'failed') {
                // Preguntas cuya última respuesta (en un test completado) fue fallo o blanco
                $builder->where("(SELECT taa.result FROM test_attempt_answers taa
                    JOIN test_attempts ta ON ta.id = taa.test_attempt_id
                    WHERE taa.question_id = q.id AND ta.status = 'completed' AND taa.result IS NOT NULL
                    ORDER BY ta.completed_at DESC, taa.id DESC LIMIT 1) IN ('wrong', 'blank')", null, false);
            }

            $questionIds = array_map(
                'intval',
                array_column($builder->orderBy('RAND()', '', false)->limit($count)->get()->getResultArray(), 'id'),
            );
        }

        if ($questionIds === []) {
            return $this->fail(match ($mode) {
                'failed' => 'No tienes preguntas falladas pendientes',
                'topics' => 'No hay preguntas para esa selección',
                'exam'   => 'No tienes preguntas en los bloques del reparto',
                default  => 'Aún no tienes preguntas en tu banco',
            });
        }

        $now          = date('Y-m-d H:i:s');
        $attemptModel = new TestAttemptModel();
        $attemptModel->insert([
            'user_id'          => $userId,
            'exam_id'          => $exam ? (int) $exam['id'] : null,
            'mode'             => $mode,
            'question_count'   => count($questionIds),
            'duration_minutes' => ($data['duration_minutes'] ?? '') !== '' ? (int) $data['duration_minutes'] : null,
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

        return $this->respondCreated([
            ...$this->detail($attemptModel->find($attemptId)),
            'shortfall' => $shortfall,
        ]);
    }

    // POST /api/tests/:id/complete — corrige, guarda la nota y actualiza el SM-2 de los temas
    // { answers: [{ question_id, option_ids: [], possible_option_ids?: [] }] }
    // possible_option_ids son las opciones entre las que se dudó; no afectan a la nota.
    public function complete(int $id): ResponseInterface
    {
        $userId       = (int) $this->request->user['id'];
        $attemptModel = new TestAttemptModel();
        $attempt      = $attemptModel->findOwned($userId, $id);

        if ($attempt === null) {
            return $this->failNotFound('Test no encontrado');
        }
        if ($attempt['status'] === 'completed') {
            return $this->fail('El test ya está corregido');
        }

        $selectedByQuestion = [];
        $possibleByQuestion = [];
        foreach ((array) ($this->payload()['answers'] ?? []) as $answer) {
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
        $graded = [];
        $counts = ['correct' => 0, 'wrong' => 0, 'blank' => 0];

        foreach ($rows as $row) {
            $validIds   = array_map(static fn ($o) => (int) $o['id'], $row['options']);
            $correctIds = array_map(
                static fn ($o) => (int) $o['id'],
                array_filter($row['options'], static fn ($o) => (int) $o['is_correct'] === 1),
            );
            // Ignorar IDs que no pertenecen a la pregunta
            $selected = array_values(array_intersect($selectedByQuestion[(int) $row['question_id']] ?? [], $validIds));
            // Solo hay dudas si se contestó algo; las posibles no pueden repetir las contestadas
            $possible = $selected === [] ? [] : array_values(array_diff(
                array_intersect($possibleByQuestion[(int) $row['question_id']] ?? [], $validIds),
                $selected,
            ));
            $result = $scoring->gradeQuestion($correctIds, $selected);

            $counts[$result]++;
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

        $topicSummary = $scoring->applyToTopics($userId, $scoring->groupByTopic($graded), $now);

        return $this->respond([
            ...$this->detail($attemptModel->find($id)),
            'topic_summary' => $topicSummary,
        ]);
    }

    // DELETE /api/tests/:id
    public function delete(int $id): ResponseInterface
    {
        $userId       = (int) $this->request->user['id'];
        $attemptModel = new TestAttemptModel();

        if ($attemptModel->findOwned($userId, $id) === null) {
            return $this->failNotFound('Test no encontrado');
        }

        $attemptModel->deleteWithAnswers($id);

        return $this->respondDeleted(['deleted' => true]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    // Simulacro con sus preguntas. Mientras está en curso no se envía qué opción es correcta.
    private function detail(array $attempt): array
    {
        $completed = $attempt['status'] === 'completed';
        $rows      = (new TestAttemptModel())->findAnswers((int) $attempt['id']);

        $questions = (new QuestionModel())->attachOptions(
            array_map(static fn ($row) => [...$row, 'id' => $row['question_id']], $rows),
        );

        $questions = array_map(static function (array $q) use ($completed): array {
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

    // % de aciertos acumulado por tema, por bloque y de preguntas sin clasificar
    private function stats(int $userId): array
    {
        $rows = db_connect()->query(
            "SELECT q.topic_id, COALESCE(q.category_id, t.category_id) AS category_id,
                    t.title AS topic_title, t.topic_number, tc.name AS category_name,
                    COUNT(*) AS total,
                    SUM(taa.result = 'correct') AS correct
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             JOIN questions q ON q.id = taa.question_id
             LEFT JOIN topics t ON t.id = q.topic_id
             LEFT JOIN topic_categories tc ON tc.id = COALESCE(q.category_id, t.category_id)
             WHERE ta.user_id = ? AND ta.status = 'completed' AND taa.result IS NOT NULL
             GROUP BY q.topic_id, COALESCE(q.category_id, t.category_id), t.title, t.topic_number, tc.name",
            [$userId],
        )->getResultArray();

        $byTopic    = [];
        $byCategory = [];
        $untagged   = ['total' => 0, 'correct' => 0];

        foreach ($rows as $row) {
            $total   = (int) $row['total'];
            $correct = (int) $row['correct'];

            if ($row['topic_id'] !== null) {
                $byTopic[] = [
                    'topic_id'     => (int) $row['topic_id'],
                    'topic_title'  => $row['topic_title'],
                    'topic_number' => $row['topic_number'] !== null ? (int) $row['topic_number'] : null,
                    'total'        => $total,
                    'correct'      => $correct,
                ];
            }

            if ($row['category_id'] !== null) {
                $cid = (int) $row['category_id'];
                $byCategory[$cid] ??= ['category_id' => $cid, 'category_name' => $row['category_name'], 'total' => 0, 'correct' => 0];
                $byCategory[$cid]['total']   += $total;
                $byCategory[$cid]['correct'] += $correct;
            } elseif ($row['topic_id'] === null) {
                $untagged['total']   += $total;
                $untagged['correct'] += $correct;
            }
        }

        usort($byTopic, static fn ($a, $b) => ($a['topic_number'] ?? 0) <=> ($b['topic_number'] ?? 0));

        return [
            'by_topic'    => $byTopic,
            'by_category' => array_values($byCategory),
            'untagged'    => $untagged,
            'by_doubt'    => $this->doubtStats($userId),
        ];
    }

    // % de aciertos según entre cuántas opciones se dudaba al contestar.
    // candidates = contestadas + posibles (1 = sin dudas). in_candidates cuenta las veces que
    // todas las correctas estaban entre las candidatas, aunque se eligiera mal.
    private function doubtStats(int $userId): array
    {
        $rows = db_connect()->query(
            "SELECT taa.question_id, taa.selected_option_ids, taa.possible_option_ids, taa.result
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             WHERE ta.user_id = ? AND ta.status = 'completed'
               AND taa.result IS NOT NULL AND taa.selected_option_ids IS NOT NULL",
            [$userId],
        )->getResultArray();

        $correctByQuestion = [];
        $doubtedIds        = array_unique(array_map(
            static fn ($r) => (int) $r['question_id'],
            array_filter($rows, static fn ($r) => $r['possible_option_ids'] !== null),
        ));
        if ($doubtedIds !== []) {
            $options = db_connect()->table('question_options')
                ->select('id, question_id')
                ->whereIn('question_id', $doubtedIds)
                ->where('is_correct', 1)
                ->get()
                ->getResultArray();
            foreach ($options as $option) {
                $correctByQuestion[(int) $option['question_id']][] = (int) $option['id'];
            }
        }

        $buckets = [];
        foreach ($rows as $row) {
            $selected   = array_map('intval', (array) json_decode((string) $row['selected_option_ids'], true));
            $possible   = $row['possible_option_ids'] !== null
                ? array_map('intval', (array) json_decode((string) $row['possible_option_ids'], true))
                : [];
            $candidates = array_unique([...$selected, ...$possible]);
            // Sin dudas cuenta como 1 aunque la pregunta tuviera varias correctas marcadas
            $n = $possible === [] ? 1 : count($candidates);

            $buckets[$n] ??= ['candidates' => $n, 'total' => 0, 'correct' => 0, 'in_candidates' => 0];
            $buckets[$n]['total']++;
            if ($row['result'] === 'correct') {
                $buckets[$n]['correct']++;
            }
            if ($possible !== []) {
                $correctIds = $correctByQuestion[(int) $row['question_id']] ?? [];
                if ($correctIds !== [] && array_diff($correctIds, $candidates) === []) {
                    $buckets[$n]['in_candidates']++;
                }
            }
        }

        ksort($buckets);

        return array_values($buckets);
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        if (is_array($json)) {
            return $json;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }
}
