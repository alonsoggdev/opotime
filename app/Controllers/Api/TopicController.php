<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\QuestionModel;
use App\Models\TopicCategoryModel;
use App\Models\TopicModel;
use App\Models\UserTopicModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class TopicController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const TITLE_MAX_LENGTH = 255;

    // GET /api/topics — temas del usuario autenticado
    public function index(): ResponseInterface
    {
        $user   = $this->request->user;
        $topics = (new UserTopicModel())->findForUser((int) $user['id']);

        return $this->respond([
            'topics' => $topics,
            'total'  => count($topics),
        ]);
    }

    // POST /api/topics — crear uno o varios temas y vincularlos al usuario
    public function store(): ResponseInterface
    {
        $user    = $this->request->user;
        $payload = $this->payload();

        if (isset($payload['topics']) && is_array($payload['topics'])) {
            // exam_id al nivel del payload = prueba por defecto para todos los temas del lote
            $items = array_map(
                static fn ($item) => is_array($item) ? [...['exam_id' => $payload['exam_id'] ?? null], ...$item] : $item,
                $payload['topics'],
            );

            return $this->storeBatch((int) $user['id'], $items);
        }

        return $this->storeSingle((int) $user['id'], $payload);
    }

    private function storeSingle(int $userId, array $data): ResponseInterface
    {
        if (! $this->validateData($data, [
            'title'      => 'required|max_length[255]',
            'importance' => 'permit_empty|in_list[1,2,3]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $topicId = $this->insertTopic($userId, $data);

        if ($topicId === null) {
            return $this->failValidationErrors(['title' => 'No se pudo guardar el tema']);
        }

        $userTopic = $this->linkTopic($userId, $topicId, $data);

        return $this->respondCreated(['user_topic' => $userTopic]);
    }

    private function storeBatch(int $userId, array $items): ResponseInterface
    {
        $items = array_filter($items, static fn($i) => is_array($i) && ! empty($i['title']) && is_string($i['title']));

        if (empty($items)) {
            return $this->fail('No se recibieron temas válidos');
        }

        $userTopicModel = new UserTopicModel();
        $existing       = $userTopicModel->findForUser($userId);
        $nextNumber     = count($existing) + 1;
        $created        = [];

        $db = db_connect();
        $db->transStart();

        foreach (array_values($items) as $i => $item) {
            $topicNumber = $this->validTopicNumber($item['topic_number'] ?? null) ?? $nextNumber + $i;

            $topicId = $this->insertTopic($userId, array_merge($item, ['topic_number' => $topicNumber]));

            if ($topicId === null) {
                $db->transRollback();

                return $this->failValidationErrors([
                    'topics' => 'No se pudo guardar el tema ' . ($i + 1) . ': ' . mb_substr((string) $item['title'], 0, 80),
                ]);
            }

            $created[] = $this->linkTopic($userId, $topicId, $item);
        }

        $db->transComplete();

        return $this->respondCreated([
            'user_topics' => $created,
            'total'       => count($created),
        ]);
    }

    // Número de tema válido para la columna (SMALLINT UNSIGNED, > 0) o null
    private function validTopicNumber(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (int) $value;

        return ($number > 0 && $number <= 65535) ? $number : null;
    }

    // Vincula el tema al usuario y guarda la importancia si viene indicada
    private function linkTopic(int $userId, int $topicId, array $data): array
    {
        $userTopicModel = new UserTopicModel();
        $userTopic      = $userTopicModel->findOrCreate($userId, $topicId);
        $importance     = $this->parseImportance($data['importance'] ?? null);

        if ($importance !== null) {
            $userTopicModel->update((int) $userTopic['id'], ['importance' => $importance]);
            $userTopic['importance'] = $importance;
        }

        return $userTopic;
    }

    // 1 = baja, 2 = media, 3 = alta. Cualquier otro valor (o vacío) = sin indicar
    private function parseImportance(mixed $value): ?int
    {
        return in_array((int) $value, [1, 2, 3], true) ? (int) $value : null;
    }

    // Prueba dueña del tema: la indicada si es del usuario o, si no, la primera del proceso activo
    private function resolveExamId(int $userId, mixed $examId): ?int
    {
        if ($examId !== null && $examId !== '' && service('process')->findOwnedExam($userId, (int) $examId) !== null) {
            return (int) $examId;
        }

        $default = service('process')->defaultExam($userId);

        return $default ? (int) $default['id'] : null;
    }

    // Elimina prefijos tipo "Tema 1: ", "1. ", "1) " del título
    private function cleanTitle(string $title): string
    {
        $clean = preg_replace('/^(?:tema\s+)?\d+[\s.):—–\-]+\s*/iu', '', trim($title));
        return ($clean !== null && $clean !== '') ? $clean : trim($title);
    }

    private function insertTopic(int $userId, array $data): ?int
    {
        $topicModel = new TopicModel();
        $nextNumber = $this->validTopicNumber($data['topic_number'] ?? null)
            ?? count((new UserTopicModel())->findForUser($userId)) + 1;
        $now        = date('Y-m-d H:i:s');

        $categoryId  = $this->resolveCategoryId($data);
        $title       = $this->cleanTitle((string) $data['title']);
        $description = $data['description'] ?? null;

        // Los títulos de temario oficial pueden superar los 255 caracteres de la columna:
        // se recorta el título y el texto completo se conserva en la descripción
        if (mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            if (empty($description)) {
                $description = $title;
            }
            $title = rtrim(mb_substr($title, 0, self::TITLE_MAX_LENGTH - 1)) . '…';
        }

        $inserted = $topicModel->insert([
            'exam_id'      => $this->resolveExamId($userId, $data['exam_id'] ?? null),
            'title'        => $title,
            'description'  => $description,
            'topic_number' => $nextNumber,
            'category'     => null,
            'category_id'  => $categoryId,
            'is_active'    => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return $inserted === false ? null : (int) $topicModel->getInsertID();
    }

    private function resolveCategoryId(array $data): ?int
    {
        if (isset($data['category_id']) && is_numeric($data['category_id'])) {
            return (int) $data['category_id'] ?: null;
        }

        if (! empty($data['category']) && is_string($data['category'])) {
            $cat = (new TopicCategoryModel())->findOrCreateByName(mb_substr(trim($data['category']), 0, 100));
            return (int) $cat['id'];
        }

        return null;
    }

    // PUT /api/topics/:id — actualizar título, número, categoría, importancia y prueba de un tema
    public function update(int $id): ResponseInterface
    {
        $user    = $this->request->user;
        $payload = $this->payload();

        $userTopicModel = new UserTopicModel();
        $link = $userTopicModel->where('user_id', (int) $user['id'])
            ->where('topic_id', $id)
            ->first();

        if ($link === null) {
            return $this->failNotFound('Tema no encontrado');
        }

        $rules = [
            'title'        => 'permit_empty|max_length[255]',
            'topic_number' => 'permit_empty|integer|greater_than[0]',
            'category'     => 'permit_empty|max_length[100]',
            'category_id'  => 'permit_empty|integer',
            'importance'   => 'permit_empty|in_list[1,2,3]',
            'exam_id'      => 'permit_empty|integer',
        ];

        if (! $this->validateData($payload, $rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $update = array_filter([
            'title'        => isset($payload['title']) ? $this->cleanTitle((string) $payload['title']) : null,
            'topic_number' => isset($payload['topic_number']) ? (int) $payload['topic_number'] : null,
        ], static fn($v) => $v !== null);

        // category_id takes precedence; fall back to resolving from category string
        if (array_key_exists('category_id', $payload) || array_key_exists('category', $payload)) {
            $update['category_id'] = $this->resolveCategoryId($payload);
            $update['category']    = null;
        }

        // Prueba a la que pertenece el tema (temario propio de esa prueba)
        if (! empty($payload['exam_id'])) {
            if (service('process')->findOwnedExam((int) $user['id'], (int) $payload['exam_id']) === null) {
                return $this->failNotFound('Prueba no encontrada');
            }
            $update['exam_id'] = (int) $payload['exam_id'];
        }

        if (! empty($update)) {
            $update['updated_at'] = date('Y-m-d H:i:s');
            (new TopicModel())->update($id, $update);
        }

        // La importancia es del usuario (user_topics); null la quita
        if (array_key_exists('importance', $payload)) {
            $userTopicModel->update((int) $link['id'], [
                'importance' => $this->parseImportance($payload['importance']),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $updated = (new UserTopicModel())->findForUser((int) $user['id']);
        $topic   = current(array_filter($updated, static fn($t) => (int) $t['topic_id'] === $id));

        return $this->respond(['user_topic' => $topic ?: null]);
    }

    // DELETE /api/topics/:id — borrar (soft-delete) un tema del usuario
    public function delete(int $id): ResponseInterface
    {
        $user = $this->request->user;

        $userTopicModel = new UserTopicModel();
        $link = $userTopicModel->where('user_id', (int) $user['id'])
            ->where('topic_id', $id)
            ->first();

        if ($link === null) {
            return $this->failNotFound('Tema no encontrado');
        }

        (new TopicModel())->update($id, ['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);

        // Las preguntas del banco vinculadas al tema pasan a quedar sin tema
        (new QuestionModel())->unlinkTopics((int) $user['id'], [$id]);

        return $this->respondDeleted(['deleted' => true]);
    }

    // DELETE /api/topics — borrar varios temas (ids=[]) o todos (all=true)
    public function deleteBatch(): ResponseInterface
    {
        $user    = $this->request->user;
        $payload = $this->payload();
        $userId  = (int) $user['id'];

        $userTopicModel = new UserTopicModel();
        $topicModel     = new TopicModel();
        $now            = date('Y-m-d H:i:s');

        if (! empty($payload['all'])) {
            $links = $userTopicModel->where('user_id', $userId)->findAll();
            $ids   = array_column($links, 'topic_id');
        } elseif (! empty($payload['ids']) && is_array($payload['ids'])) {
            $requestedIds = array_map('intval', $payload['ids']);
            $links = $userTopicModel->where('user_id', $userId)
                ->whereIn('topic_id', $requestedIds)
                ->findAll();
            $ids = array_column($links, 'topic_id');
        } else {
            return $this->fail('Se requiere "ids" o "all"');
        }

        if (! empty($ids)) {
            $topicModel->set(['is_active' => 0, 'updated_at' => $now])
                ->whereIn('id', $ids)
                ->update();

            (new QuestionModel())->unlinkTopics($userId, $ids);
        }

        return $this->respondDeleted(['deleted' => count($ids)]);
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
