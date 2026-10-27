<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\QuestionModel;
use App\Models\QuestionOptionModel;
use App\Models\TopicCategoryModel;
use App\Models\UserTopicModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Banco de preguntas tipo test del usuario
class QuestionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const MAX_OPTIONS = 10;
    private const MAX_IMPORT  = 1000;

    // GET /api/questions
    public function index(): ResponseInterface
    {
        $userId    = (int) $this->request->user['id'];
        $questions = (new QuestionModel())->findForUser($userId);

        return $this->respond(['questions' => $questions, 'total' => count($questions)]);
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

        $defaultTopic    = $this->nullableId($data['topic_id'] ?? null);
        $defaultCategory = $this->nullableId($data['category_id'] ?? null);
        $defaultExam     = $this->nullableId($data['exam_id'] ?? null);

        // Validar todo antes de insertar nada
        foreach ($questions as $i => &$question) {
            $question = (array) $question;
            $question['topic_id']    ??= $defaultTopic;
            $question['category_id'] ??= $defaultCategory;
            $question['exam_id']     ??= $defaultExam;

            $error = $this->validateQuestion($userId, $question);
            if ($error !== null) {
                return $this->fail('Pregunta ' . ($i + 1) . ': ' . $error);
            }
        }
        unset($question);

        $now = date('Y-m-d H:i:s');
        $db  = db_connect();
        $db->transStart();
        foreach ($questions as $question) {
            $this->insertQuestion($userId, $question, $now);
        }
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('No se pudieron importar las preguntas');
        }

        return $this->respondCreated(['imported' => count($questions)]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function insertQuestion(int $userId, array $data, string $now): int
    {
        $model = new QuestionModel();
        $model->insert([
            'user_id'     => $userId,
            'exam_id'     => $this->nullableId($data['exam_id'] ?? null),
            'statement'   => trim((string) $data['statement']),
            'explanation' => $this->nullableText($data['explanation'] ?? null),
            'topic_id'    => $this->nullableId($data['topic_id'] ?? null),
            'category_id' => $this->nullableId($data['category_id'] ?? null),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        $id = (int) $model->getInsertID();

        (new QuestionOptionModel())->replaceForQuestion($id, (array) $data['options']);

        return $id;
    }

    // Devuelve un mensaje de error o null si la pregunta es válida
    private function validateQuestion(int $userId, array $data, bool $checkOptions = true): ?string
    {
        if (trim((string) ($data['statement'] ?? '')) === '') {
            return 'El enunciado es obligatorio';
        }

        if ($checkOptions) {
            $options = $data['options'] ?? null;
            if (! is_array($options) || count($options) < 2) {
                return 'Cada pregunta necesita al menos 2 respuestas';
            }
            if (count($options) > self::MAX_OPTIONS) {
                return 'Máximo ' . self::MAX_OPTIONS . ' respuestas por pregunta';
            }

            $hasCorrect = false;
            foreach ($options as $option) {
                $option = (array) $option;
                if (trim((string) ($option['text'] ?? '')) === '') {
                    return 'Hay respuestas vacías';
                }
                $hasCorrect = $hasCorrect || ! empty($option['is_correct']);
            }
            if (! $hasCorrect) {
                return 'Marca al menos una respuesta correcta';
            }
        }

        $examId = $this->nullableId($data['exam_id'] ?? null);
        if ($examId !== null && service('process')->findOwnedExam($userId, $examId) === null) {
            return 'La prueba no existe';
        }

        return $this->validateLinks(
            $userId,
            $this->nullableId($data['topic_id'] ?? null),
            $this->nullableId($data['category_id'] ?? null),
        );
    }

    private function validateLinks(int $userId, ?int $topicId, ?int $categoryId): ?string
    {
        if ($topicId !== null && (new UserTopicModel())->findByUserAndTopic($userId, $topicId) === null) {
            return 'El tema no existe';
        }
        if ($categoryId !== null && (new TopicCategoryModel())->find($categoryId) === null) {
            return 'El bloque no existe';
        }

        return null;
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
