<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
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

    private function insertTopic(int $userId, array $data): int
    {
        $topicModel  = new TopicModel();
        $userTopics  = (new UserTopicModel())->findForUser($userId);
        $nextNumber  = (int) ($data['topic_number'] ?? count($userTopics) + 1);
        $now         = date('Y-m-d H:i:s');

        $topicModel->insert([
            'title'        => trim((string) $data['title']),
            'description'  => $data['description'] ?? null,
            'topic_number' => $nextNumber,
            'category'     => $data['category'] ?? null,
            'is_active'    => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return (int) $topicModel->getInsertID();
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
