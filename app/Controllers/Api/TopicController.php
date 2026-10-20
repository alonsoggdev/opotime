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
            return $this->storeBatch((int) $user['id'], $payload['topics']);
        }

        return $this->storeSingle((int) $user['id'], $payload);
    }

    private function storeSingle(int $userId, array $data): ResponseInterface
    {
        if (! $this->validateData($data, [
            'title' => 'required|max_length[255]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $topicId   = $this->insertTopic($userId, $data);
        $userTopic = (new UserTopicModel())->findOrCreate($userId, $topicId);

        return $this->respondCreated(['user_topic' => $userTopic]);
    }

    private function storeBatch(int $userId, array $items): ResponseInterface
    {
        $items = array_filter($items, static fn($i) => ! empty($i['title']));

        if (empty($items)) {
            return $this->fail('No se recibieron temas válidos');
        }

        $userTopicModel = new UserTopicModel();
        $existing       = $userTopicModel->findForUser($userId);
        $nextNumber     = count($existing) + 1;
        $created        = [];

        foreach (array_values($items) as $i => $item) {
            $topicNumber = isset($item['topic_number']) && is_numeric($item['topic_number'])
                ? (int) $item['topic_number']
                : $nextNumber + $i;

            $topicId   = $this->insertTopic($userId, array_merge($item, ['topic_number' => $topicNumber]));
            $created[] = $userTopicModel->findOrCreate($userId, $topicId);
        }

        return $this->respondCreated([
            'user_topics' => $created,
            'total'       => count($created),
        ]);
    }

    // Elimina prefijos tipo "Tema 1: ", "1. ", "1) " del título
    private function cleanTitle(string $title): string
    {
        $clean = preg_replace('/^(?:tema\s+)?\d+[\s.):—–\-]+\s*/iu', '', trim($title));
        return ($clean !== null && $clean !== '') ? $clean : trim($title);
    }

    private function insertTopic(int $userId, array $data): int
    {
        $topicModel = new TopicModel();
        $userTopics = (new UserTopicModel())->findForUser($userId);
        $nextNumber = (int) ($data['topic_number'] ?? count($userTopics) + 1);
        $now        = date('Y-m-d H:i:s');

        $categoryId = $this->resolveCategoryId($data);

        $topicModel->insert([
            'title'        => $this->cleanTitle((string) $data['title']),
            'description'  => $data['description'] ?? null,
            'topic_number' => $nextNumber,
            'category'     => null,
            'category_id'  => $categoryId,
            'is_active'    => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return (int) $topicModel->getInsertID();
    }

    private function resolveCategoryId(array $data): ?int
    {
        if (isset($data['category_id']) && is_numeric($data['category_id'])) {
            return (int) $data['category_id'] ?: null;
        }

        if (! empty($data['category']) && is_string($data['category'])) {
            $cat = (new TopicCategoryModel())->findOrCreateByName($data['category']);
            return (int) $cat['id'];
        }

        return null;
    }

    // PUT /api/topics/:id — actualizar título, número y categoría de un tema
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

        if (! empty($update)) {
            $update['updated_at'] = date('Y-m-d H:i:s');
            (new TopicModel())->update($id, $update);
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
