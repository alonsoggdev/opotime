<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ExamModel;
use App\Models\ProcessModel;
use App\Models\UserModel;

// Procesos de oposición y sus pruebas (tabla exams).
// Temario efectivo de una prueba = sus temas propios (topics.exam_id) + el temario efectivo de las
// pruebas que incluye (exam_includes), entero o filtrado por bloque.
class ProcessService
{
    public const TYPES = ['test', 'desarrollo', 'mixto', 'caso_practico', 'idiomas'];

    // Tipos con ejercicio tipo test / con desarrollo de temas sorteados
    public const TEST_TYPES        = ['test', 'mixto'];
    public const DEVELOPMENT_TYPES = ['desarrollo', 'mixto'];

    public const LANGUAGE_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];
    public const LANGUAGE_SKILLS = ['reading', 'listening', 'writing', 'speaking', 'grammar'];

    public function activeProcess(int $userId): ?array
    {
        return (new ProcessModel())->findActiveForUser($userId);
    }

    // Devuelve el proceso activo y, si no hay, crea uno con la oposición del usuario
    public function ensureActiveProcess(int $userId, ?string $name = null): array
    {
        $process = $this->activeProcess($userId);
        if ($process !== null) {
            return $process;
        }

        $user        = (new UserModel())->find($userId);
        $oposicionId = $user['oposicion_id'] ?? null;
        $oposicion   = $oposicionId
            ? db_connect()->table('oposiciones')->where('id', $oposicionId)->get()->getRowArray()
            : null;

        $now   = date('Y-m-d H:i:s');
        $model = new ProcessModel();
        $model->insert([
            'user_id'      => $userId,
            'oposicion_id' => $oposicionId,
            'name'         => trim((string) ($name ?: ($oposicion['name'] ?? 'Mi oposición'))),
            'is_active'    => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return $model->find((int) $model->getInsertID());
    }

    // Prueba del usuario (de cualquiera de sus procesos) o null
    public function findOwnedExam(int $userId, int $examId): ?array
    {
        $row = db_connect()->table('exams e')
            ->select('e.*')
            ->join('processes p', 'p.id = e.process_id')
            ->where('e.id', $examId)
            ->where('p.user_id', $userId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    // Primera prueba (por orden) del proceso activo, opcionalmente limitada a unos tipos
    public function defaultExam(int $userId, ?array $types = null): ?array
    {
        $process = $this->activeProcess($userId);
        if ($process === null) {
            return null;
        }

        foreach ((new ExamModel())->findForProcess((int) $process['id']) as $exam) {
            if ($types === null || in_array($exam['type'], $types, true)) {
                return $exam;
            }
        }

        return null;
    }

    // Pruebas del proceso listas para la API: config decodificada, inclusiones y temario
    public function examsForProcess(int $processId): array
    {
        $exams = (new ExamModel())->findForProcess($processId);
        if ($exams === []) {
            return [];
        }

        $ids       = array_map(static fn (array $e): int => (int) $e['id'], $exams);
        $includes  = $this->includesByExam($ids);
        $own       = $this->ownTopicsByExam($ids);
        $effective = $this->resolveEffective($ids, $own, $includes);
        $practice  = $this->practiceByExam($ids);

        return array_map(static function (array $exam) use ($includes, $own, $effective, $practice): array {
            $id = (int) $exam['id'];

            return [
                ...$exam,
                'id'                  => $id,
                'process_id'          => (int) $exam['process_id'],
                'position'            => (int) $exam['position'],
                'is_eliminatory'      => (bool) $exam['is_eliminatory'],
                'config'              => $exam['config'] ? json_decode((string) $exam['config'], true) : null,
                'includes'            => $includes[$id] ?? [],
                'own_topic_count'     => count($own[$id] ?? []),
                'effective_topic_ids' => array_keys($effective[$id] ?? []),
                'practice_count'      => $practice[$id]['count'] ?? 0,
                'practice_minutes'    => $practice[$id]['minutes'] ?? 0,
            ];
        }, $exams);
    }

    public function formattedExam(int $examId): ?array
    {
        $exam = (new ExamModel())->find($examId);
        if ($exam === null) {
            return null;
        }

        foreach ($this->examsForProcess((int) $exam['process_id']) as $formatted) {
            if ($formatted['id'] === $examId) {
                return $formatted;
            }
        }

        return null;
    }

    // IDs de los temas del temario efectivo de una prueba
    public function effectiveTopicIds(int $examId): array
    {
        return $this->formattedExam($examId)['effective_topic_ids'] ?? [];
    }

    // Fecha límite de cada tema del proceso activo: la prueba pendiente con fecha (hoy o después) más
    // cercana cuyo temario lo incluye; a igual fecha, la eliminatoria. [topic_id => [date, eliminatory]]
    public function topicDeadlines(int $userId): array
    {
        $process = $this->activeProcess($userId);
        if ($process === null) {
            return [];
        }

        $today     = date('Y-m-d');
        $deadlines = [];
        foreach ($this->examsForProcess((int) $process['id']) as $exam) {
            if ($exam['status'] !== 'pending' || $exam['exam_date'] === null || $exam['exam_date'] < $today) {
                continue;
            }
            foreach ($exam['effective_topic_ids'] as $topicId) {
                $current = $deadlines[$topicId] ?? null;
                if ($current === null || $exam['exam_date'] < $current['date']
                    || ($exam['exam_date'] === $current['date'] && $exam['is_eliminatory'])) {
                    $deadlines[$topicId] = ['date' => $exam['exam_date'], 'eliminatory' => $exam['is_eliminatory']];
                }
            }
        }

        return $deadlines;
    }

    // Temas que ya no entran en ninguna prueba pendiente (todas las suyas se han hecho o ya pasaron).
    // Si no queda ninguna prueba pendiente, no se retira nada: se sigue estudiando todo.
    public function retiredTopicIds(int $userId): array
    {
        $process = $this->activeProcess($userId);
        if ($process === null) {
            return [];
        }

        $today   = date('Y-m-d');
        $pending = [];
        $all     = [];
        $any     = false;
        foreach ($this->examsForProcess((int) $process['id']) as $exam) {
            $isPending = $exam['status'] === 'pending' && ($exam['exam_date'] === null || $exam['exam_date'] >= $today);
            $any       = $any || $isPending;
            foreach ($exam['effective_topic_ids'] as $topicId) {
                $all[$topicId] = true;
                if ($isPending) {
                    $pending[$topicId] = true;
                }
            }
        }

        return $any ? array_keys(array_diff_key($all, $pending)) : [];
    }

    // Nueva convocatoria: desactiva el proceso activo y crea otro con las mismas pruebas (sin fecha ni
    // resultado) y sus inclusiones. El temario (y con él el progreso SM-2) pasa a las pruebas nuevas;
    // el proceso anterior queda como historial con sus resultados.
    public function startNewProcess(int $userId, ?string $name = null): array
    {
        $db        = db_connect();
        $model     = new ProcessModel();
        $examModel = new ExamModel();
        $old       = $this->activeProcess($userId);
        $now       = date('Y-m-d H:i:s');

        $db->transStart();

        if ($old !== null) {
            $model->update((int) $old['id'], [
                'is_active'   => 0,
                'finished_at' => $old['finished_at'] ?? $now,
                'updated_at'  => $now,
            ]);
        }

        $process = $this->ensureActiveProcess($userId, $name ?: ($old['name'] ?? null));
        $newId   = (int) $process['id'];

        if ($old !== null) {
            $map = [];
            foreach ($examModel->findForProcess((int) $old['id']) as $exam) {
                $copy = $exam;
                unset($copy['id']);
                $examModel->insert([
                    ...$copy,
                    'process_id'   => $newId,
                    'exam_date'    => null,
                    'status'       => 'pending',
                    'result_score' => null,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                $map[(int) $exam['id']] = (int) $examModel->getInsertID();
            }

            foreach ($this->includesByExam(array_keys($map)) as $from => $list) {
                foreach ($list as $include) {
                    if (isset($map[$include['exam_id']])) {
                        $db->table('exam_includes')->insert([
                            'exam_id'          => $map[$from],
                            'included_exam_id' => $map[$include['exam_id']],
                            'category_id'      => $include['category_id'],
                            'created_at'       => $now,
                        ]);
                    }
                }
            }

            foreach ($map as $oldExamId => $newExamId) {
                $db->table('topics')->where('exam_id', $oldExamId)->update(['exam_id' => $newExamId, 'updated_at' => $now]);
                $db->table('questions')->where('exam_id', $oldExamId)->update(['exam_id' => $newExamId]);
            }
        }

        $db->transComplete();

        return $model->find($newId);
    }

    // Sustituye las inclusiones de una prueba. Devuelve un mensaje de error o null.
    // $includes: [{ exam_id: prueba incluida, category_id: bloque o null para la prueba entera }]
    public function setIncludes(array $exam, array $includes): ?string
    {
        $examId    = (int) $exam['id'];
        $processId = (int) $exam['process_id'];
        $siblings  = array_map(
            static fn (array $e): int => (int) $e['id'],
            (new ExamModel())->findForProcess($processId),
        );

        $rows = [];
        foreach ($includes as $include) {
            $include    = (array) $include;
            $includedId = (int) ($include['exam_id'] ?? 0);
            $categoryId = ($include['category_id'] ?? null) !== null && $include['category_id'] !== ''
                ? (int) $include['category_id']
                : null;

            if ($includedId === $examId) {
                return 'Una prueba no puede incluir su propio temario';
            }
            if (! in_array($includedId, $siblings, true)) {
                return 'Solo puedes incluir temario de pruebas del mismo proceso';
            }
            if ($categoryId !== null && db_connect()->table('topic_categories')->where('id', $categoryId)->countAllResults() === 0) {
                return 'Un bloque incluido no existe';
            }

            $rows[$includedId . ':' . ($categoryId ?? 'all')] = [$includedId, $categoryId];
        }

        // Sin ciclos: ninguna prueba incluida puede llegar (directa o indirectamente) a esta
        $graph = [];
        foreach ($this->includesByExam($siblings) as $from => $list) {
            if ($from !== $examId) {
                $graph[$from] = array_column($list, 'exam_id');
            }
        }
        $graph[$examId] = array_column($rows, 0);
        if ($this->reaches($graph, $examId, $examId, [])) {
            return 'Esas inclusiones forman un ciclo entre pruebas';
        }

        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $db->table('exam_includes')->where('exam_id', $examId)->delete();
        foreach ($rows as [$includedId, $categoryId]) {
            $db->table('exam_includes')->insert([
                'exam_id'          => $examId,
                'included_exam_id' => $includedId,
                'category_id'      => $categoryId,
                'created_at'       => $now,
            ]);
        }

        return null;
    }

    // Reasigna posiciones 1..N respetando el orden actual
    public function renumber(int $processId): void
    {
        $model = new ExamModel();
        foreach ($model->findForProcess($processId) as $i => $exam) {
            if ((int) $exam['position'] !== $i + 1) {
                $model->update((int) $exam['id'], ['position' => $i + 1]);
            }
        }
    }

    // Normaliza la configuración propia de cada tipo (columna config). Devuelve el array, null o un error.
    public function normalizeConfig(string $type, mixed $config): array|string|null
    {
        $config = is_array($config) ? $config : [];
        $int    = static fn (string $key): ?int => isset($config[$key]) && $config[$key] !== '' && (int) $config[$key] > 0
            ? (int) $config[$key]
            : null;

        if ($type === 'caso_practico') {
            $normalized = [
                'cases_count'      => $int('cases_count'),
                'cases_to_choose'  => $int('cases_to_choose'),
                'duration_minutes' => $int('duration_minutes'),
            ];
            if ($normalized['cases_count'] !== null && $normalized['cases_to_choose'] !== null
                && $normalized['cases_to_choose'] > $normalized['cases_count']) {
                return 'No puedes elegir más casos de los que se proponen';
            }

            return $normalized;
        }

        if ($type === 'idiomas') {
            $level  = strtoupper(trim((string) ($config['level'] ?? '')));
            $skills = array_values(array_intersect(self::LANGUAGE_SKILLS, (array) ($config['skills'] ?? [])));

            return [
                'language'         => mb_substr(trim((string) ($config['language'] ?? '')), 0, 50),
                'level'            => in_array($level, self::LANGUAGE_LEVELS, true) ? $level : null,
                'skills'           => $skills,
                'duration_minutes' => $int('duration_minutes'),
            ];
        }

        return null;
    }

    // ─── Internos ────────────────────────────────────────────────────────────

    // [exam_id => [{ exam_id: incluida, category_id }]]
    private function includesByExam(array $examIds): array
    {
        if ($examIds === []) {
            return [];
        }

        $rows = db_connect()->table('exam_includes')
            ->whereIn('exam_id', $examIds)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['exam_id']][] = [
                'exam_id'     => (int) $row['included_exam_id'],
                'category_id' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
            ];
        }

        return $map;
    }

    // Sesiones de práctica registradas por prueba: [exam_id => [count, minutes]]
    private function practiceByExam(array $examIds): array
    {
        $rows = db_connect()->table('practice_sessions')
            ->select('exam_id, COUNT(*) AS count, COALESCE(SUM(duration_minutes), 0) AS minutes')
            ->whereIn('exam_id', $examIds)
            ->groupBy('exam_id')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['exam_id']] = ['count' => (int) $row['count'], 'minutes' => (int) $row['minutes']];
        }

        return $map;
    }

    // [exam_id => [topic_id => category_id|null]]
    private function ownTopicsByExam(array $examIds): array
    {
        $rows = db_connect()->table('topics')
            ->select('id, exam_id, category_id')
            ->whereIn('exam_id', $examIds)
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['exam_id']][(int) $row['id']] = $row['category_id'] !== null ? (int) $row['category_id'] : null;
        }

        return $map;
    }

    // [exam_id => [topic_id => category_id|null]] con el temario efectivo de cada prueba
    private function resolveEffective(array $examIds, array $own, array $includes): array
    {
        $memo    = [];
        $resolve = function (int $id, array $visiting) use (&$resolve, &$memo, $own, $includes): array {
            if (isset($memo[$id])) {
                return $memo[$id];
            }
            if (isset($visiting[$id])) {
                return [];
            }
            $visiting[$id] = true;

            $topics = $own[$id] ?? [];
            foreach ($includes[$id] ?? [] as $include) {
                foreach ($resolve($include['exam_id'], $visiting) as $topicId => $categoryId) {
                    if ($include['category_id'] === null || $include['category_id'] === $categoryId) {
                        $topics[$topicId] = $categoryId;
                    }
                }
            }

            return $memo[$id] = $topics;
        };

        $result = [];
        foreach ($examIds as $id) {
            $result[$id] = $resolve($id, []);
        }

        return $result;
    }

    private function reaches(array $graph, int $from, int $target, array $seen): bool
    {
        foreach ($graph[$from] ?? [] as $next) {
            if ($next === $target) {
                return true;
            }
            if (! isset($seen[$next])) {
                $seen[$next] = true;
                if ($this->reaches($graph, $next, $target, $seen)) {
                    return true;
                }
            }
        }

        return false;
    }
}
