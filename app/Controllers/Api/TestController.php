<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\TestAttemptModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Simulacros tipo test sobre el banco de preguntas del usuario
class TestController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/tests?page=1&per_page=20 — historial paginado de simulacros + estadísticas de aciertos
    public function index(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $model   = new TestAttemptModel();
        $perPage = max(1, min(100, (int) ($this->request->getGet('per_page') ?: 20)));
        $page    = max(1, (int) ($this->request->getGet('page') ?: 1));
        $total   = $model->where('user_id', $userId)->countAllResults();
        $items   = $model->findForUser($userId, $perPage, ($page - 1) * $perPage);

        return $this->respond([
            'tests'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'has_more' => $page * $perPage < $total,
            'stats'    => $page === 1 ? $this->stats($userId) : null,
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

    // POST /api/tests/available — cuántas preguntas entran con ese filtro (mismo cuerpo que POST /api/tests;
    // para el modo 'exam' no aplica: el reparto por bloques se calcula en el cliente)
    public function available(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, [
            'mode'    => 'required|in_list[full,topics,failed,review]',
            'exam_id' => 'permit_empty|integer',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $result = service('tests')->available($userId, $data);

        return is_string($result) ? $this->fail($result) : $this->respond(['available' => $result]);
    }

    // POST /api/tests — genera un simulacro con preguntas aleatorias
    // { mode: full|topics|failed|exam, question_count, duration_minutes?, proportional_duration?, topic_ids?, category_ids?, include_untagged?, exam_id?, prioritize_failed? }
    // 'failed' y 'review' admiten el mismo filtro por temas que 'topics'. exam_id es la prueba tipo test (por defecto,
    // la primera del proceso): da la penalización y el reparto, y en 'full' limita las preguntas a su temario.
    public function create(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, [
            'mode'             => 'required|in_list[full,topics,failed,review,exam]',
            'question_count'   => 'required|integer|greater_than[0]|less_than_equal_to[500]',
            'duration_minutes' => 'permit_empty|integer|greater_than[0]',
            'exam_id'          => 'permit_empty|integer',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $result = service('tests')->create($userId, $data);

        return is_string($result) ? $this->fail($result) : $this->respondCreated($result);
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

        return $this->respond(service('tests')->complete($userId, $attempt, (array) ($this->payload()['answers'] ?? [])));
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

    private function detail(array $attempt): array
    {
        return service('tests')->detail($attempt);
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
            'summary'     => $this->completedSummary($userId),
        ];
    }

    // Tests corregidos, última nota y media de los 5 últimos (el historial va paginado)
    private function completedSummary(int $userId): array
    {
        $db    = db_connect();
        $count = (int) $db->table('test_attempts')->where('user_id', $userId)->where('status', 'completed')->countAllResults();
        $last5 = $db->table('test_attempts')
            ->select('score')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        $scores = array_map(static fn ($r) => (float) $r['score'], $last5);

        return [
            'completed'  => $count,
            'last_score' => $scores[0] ?? null,
            'avg_last5'  => $scores !== [] ? array_sum($scores) / count($scores) : null,
        ];
    }

    // % de aciertos según entre cuántas opciones se dudaba al contestar.
    // candidates = contestadas + posibles (1 = sin dudas). in_candidates cuenta las veces que
    // todas las correctas estaban entre las candidatas, aunque se eligiera mal.
    // Las respuestas sin dudas se agregan en SQL; solo las dudadas se procesan en PHP.
    private function doubtStats(int $userId): array
    {
        $db      = db_connect();
        $buckets = [];

        $plain = $db->query(
            "SELECT COUNT(*) AS total, COALESCE(SUM(taa.result = 'correct'), 0) AS correct
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             WHERE ta.user_id = ? AND ta.status = 'completed'
               AND taa.result IS NOT NULL AND taa.selected_option_ids IS NOT NULL
               AND taa.possible_option_ids IS NULL",
            [$userId],
        )->getRowArray();

        if ($plain && (int) $plain['total'] > 0) {
            $buckets[1] = ['candidates' => 1, 'total' => (int) $plain['total'], 'correct' => (int) $plain['correct'], 'in_candidates' => 0];
        }

        $rows = $db->query(
            "SELECT taa.question_id, taa.selected_option_ids, taa.possible_option_ids, taa.past_correct_option_ids, taa.result
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             WHERE ta.user_id = ? AND ta.status = 'completed'
               AND taa.result IS NOT NULL AND taa.selected_option_ids IS NOT NULL
               AND taa.possible_option_ids IS NOT NULL",
            [$userId],
        )->getResultArray();

        $correctByQuestion = [];
        $doubtedIds        = array_unique(array_map(static fn ($r) => (int) $r['question_id'], $rows));
        if ($doubtedIds !== []) {
            $options = $db->table('question_options')
                ->select('id, question_id')
                ->whereIn('question_id', $doubtedIds)
                ->where('is_correct', 1)
                ->get()
                ->getResultArray();
            foreach ($options as $option) {
                $correctByQuestion[(int) $option['question_id']][] = (int) $option['id'];
            }
        }

        foreach ($rows as $row) {
            $selected   = array_map('intval', (array) json_decode((string) $row['selected_option_ids'], true));
            $possible   = array_map('intval', (array) json_decode((string) $row['possible_option_ids'], true));
            $candidates = array_unique([...$selected, ...$possible]);
            // Sin dudas cuenta como 1 aunque la pregunta tuviera varias correctas marcadas
            $n = $possible === [] ? 1 : count($candidates);

            $buckets[$n] ??= ['candidates' => $n, 'total' => 0, 'correct' => 0, 'in_candidates' => 0];
            $buckets[$n]['total']++;
            if ($row['result'] === 'correct') {
                $buckets[$n]['correct']++;
            }
            if ($possible !== []) {
                $correctIds = $row['past_correct_option_ids'] !== null
                    ? array_map('intval', (array) json_decode((string) $row['past_correct_option_ids'], true))
                    : $correctByQuestion[(int) $row['question_id']] ?? [];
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
