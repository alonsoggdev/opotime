<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\QuestionModel;
use App\Models\QuestionOptionModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Banco de preguntas tipo test del usuario
class QuestionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const MAX_IMPORT  = \App\Services\QuestionService::MAX_IMPORT;

    // GET /api/questions?page=1&per_page=50&filter=all|untagged|topic:ID|block:ID&search=texto
    public function index(): ResponseInterface
    {
        $userId  = (int) $this->request->user['id'];
        $model   = new QuestionModel();
        $filters = [
            'filter' => (string) $this->request->getGet('filter'),
            'search' => (string) $this->request->getGet('search'),
        ];

        $perPage = max(1, min(200, (int) ($this->request->getGet('per_page') ?: 50)));
        $page    = max(1, (int) ($this->request->getGet('page') ?: 1));
        $total   = $model->countForUser($userId, $filters);
        $items   = $model->findForUser($userId, null, $filters, $perPage, ($page - 1) * $perPage);

        return $this->respond([
            'questions' => $items,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'has_more'  => $page * $perPage < $total,
        ]);
    }

    // GET /api/questions/summary — todo el banco en versión ligera (ids, tema, bloque) para contar
    public function summary(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $items  = (new QuestionModel())->summaryForUser($userId);

        return $this->respond(['questions' => $items, 'total' => count($items)]);
    }

    // POST /api/questions
    public function store(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        $error = $this->validateQuestion($userId, $data);
        if ($error !== null) {
            return $this->fail($error);
        }

        $id = $this->insertQuestion($userId, $data, date('Y-m-d H:i:s'));

        return $this->respondCreated(['question' => $this->loadOne($userId, $id)]);
    }

    // PUT /api/questions/:id — actualización parcial; si llegan 'options' se sustituyen todas
    public function update(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();
        $model  = new QuestionModel();

        $question = $model->findOwned($userId, $id);
        if ($question === null) {
            return $this->failNotFound('Pregunta no encontrada');
        }

        $merged = [
            'statement'   => $data['statement'] ?? $question['statement'],
            'exam_id'     => array_key_exists('exam_id', $data) ? $data['exam_id'] : $question['exam_id'],
            'topic_id'    => array_key_exists('topic_id', $data) ? $data['topic_id'] : $question['topic_id'],
            'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $question['category_id'],
            'options'     => $data['options'] ?? null,
        ];

        $error = $this->validateQuestion($userId, $merged, isset($data['options']));
        if ($error !== null) {
            return $this->fail($error);
        }

        $update = [
            'statement'   => trim((string) $merged['statement']),
            'exam_id'     => $this->nullableId($merged['exam_id']),
            'topic_id'    => $this->nullableId($merged['topic_id']),
            'category_id' => $this->nullableId($merged['category_id']),
            'updated_at'  => date('Y-m-d H:i:s'),
        ];
        if (array_key_exists('explanation', $data)) {
            $update['explanation'] = $this->nullableText($data['explanation']);
        }

        $model->update($id, $update);

        if (isset($data['options'])) {
            (new QuestionOptionModel())->replaceForQuestion($id, (array) $data['options']);
        }

        return $this->respond(['question' => $this->loadOne($userId, $id)]);
    }

    // DELETE /api/questions/:id
    public function delete(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $model  = new QuestionModel();

        if ($model->findOwned($userId, $id) === null) {
            return $this->failNotFound('Pregunta no encontrada');
        }

        $model->deleteWithOptions($id);

        return $this->respondDeleted(['deleted' => true]);
    }

    // DELETE /api/questions — borrado múltiple { ids: [] }
    public function deleteBatch(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $ids    = array_map('intval', (array) ($this->payload()['ids'] ?? []));

        if ($ids === []) {
            return $this->fail('Se requiere "ids"');
        }

        $model = new QuestionModel();
        $owned = array_column($model->where('user_id', $userId)->whereIn('id', $ids)->findAll(), 'id');

        foreach ($owned as $id) {
            $model->deleteWithOptions((int) $id);
        }

        return $this->respondDeleted(['deleted' => count($owned)]);
    }

    // POST /api/questions/assign — asigna tema/bloque a varias preguntas { ids, topic_id, category_id }
    public function assign(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();
        $ids    = array_map('intval', (array) ($data['ids'] ?? []));

        if ($ids === []) {
            return $this->fail('Se requiere "ids"');
        }

        $topicId    = $this->nullableId($data['topic_id'] ?? null);
        $categoryId = $this->nullableId($data['category_id'] ?? null);

        $error = $this->validateLinks($userId, $topicId, $categoryId);
        if ($error !== null) {
            return $this->fail($error);
        }

        $model = new QuestionModel();
        $model->set([
            'topic_id'    => $topicId,
            'category_id' => $categoryId,
            'updated_at'  => date('Y-m-d H:i:s'),
        ])
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->update();

        return $this->respond(['updated' => db_connect()->affectedRows()]);
    }

    // POST /api/questions/import — alta masiva { questions: [...], topic_id?, category_id? }
    // El tema/bloque de nivel superior se aplica a las preguntas que no traigan el suyo.
    public function import(): ResponseInterface
    {
        $userId    = (int) $this->request->user['id'];
        $data      = $this->payload();
        $questions = (array) ($data['questions'] ?? []);

        if ($questions === []) {
            return $this->fail('No hay preguntas que importar');
        }
        if (count($questions) > self::MAX_IMPORT) {
            return $this->fail('Máximo ' . self::MAX_IMPORT . ' preguntas por importación');
        }

        $result = service('questions')->import($userId, $questions, $data);
        if (is_string($result)) {
            return $this->fail($result);
        }

        return $this->respondCreated(['imported' => $result['imported']]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function insertQuestion(int $userId, array $data, string $now): int
    {
        return service('questions')->insertQuestion($userId, $data, $now);
    }

    // Devuelve un mensaje de error o null si la pregunta es válida
    private function validateQuestion(int $userId, array $data, bool $checkOptions = true): ?string
    {
        return service('questions')->validateQuestion($userId, $data, $checkOptions);
    }

    private function validateLinks(int $userId, ?int $topicId, ?int $categoryId): ?string
    {
        return service('questions')->validateLinks($userId, $topicId, $categoryId);
    }

    private function loadOne(int $userId, int $id): ?array
    {
        return (new QuestionModel())->findForUser($userId, $id)[0] ?? null;
    }

    private function nullableId(mixed $value): ?int
    {
        return ($value === null || $value === '' || (int) $value <= 0) ? null : (int) $value;
    }

    private function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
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
