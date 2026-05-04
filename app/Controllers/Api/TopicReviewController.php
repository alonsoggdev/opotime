<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\StudySessionModel;
use App\Models\TopicReviewModel;
use App\Models\UserTopicModel;
use App\Services\SM2Service;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class TopicReviewController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // POST /api/topic-reviews — registra un repaso y actualiza SM-2
    public function create(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        if (! $this->validateData($data, [
            'topic_id'          => 'required|integer|greater_than[0]',
            'performance_score' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[5]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $topicId   = (int) $data['topic_id'];
        $score     = (int) $data['performance_score'];
        $sessionId = isset($data['session_id']) ? (int) $data['session_id'] : null;

        $userTopicModel = new UserTopicModel();
        $userTopic      = $userTopicModel->findOrCreate($userId, $topicId);

        $sm2    = new SM2Service();
        $result = $sm2->calculate(
            (float) $userTopic['ease_factor'],
            (int)   $userTopic['interval_days'],
            $score,
            (int)   $userTopic['study_count'],
        );

        $now          = date('Y-m-d H:i:s');
        $nextReviewAt = date('Y-m-d H:i:s', strtotime("+{$result['new_interval_days']} days"));

        $newStatus = match (true) {
            $result['new_interval_days'] >= 21 => 'mastered',
            $result['new_study_count'] > 0     => 'in_progress',
            default                            => 'not_started',
        };

        $reviewModel = new TopicReviewModel();
        $reviewModel->insert([
            'user_id'           => $userId,
            'topic_id'          => $topicId,
            'reviewed_at'       => $now,
            'performance_score' => $score,
            'new_interval_days' => $result['new_interval_days'],
            'new_ease_factor'   => $result['new_ease_factor'],
            'created_at'        => $now,
        ]);

        $userTopicModel->update($userTopic['id'], [
            'status'          => $newStatus,
            'study_count'     => $result['new_study_count'],
            'last_studied_at' => $now,
            'next_review_at'  => $nextReviewAt,
            'ease_factor'     => $result['new_ease_factor'],
            'interval_days'   => $result['new_interval_days'],
            'updated_at'      => $now,
        ]);

        if ($sessionId !== null) {
            (new StudySessionModel())->closeSession($sessionId);
        }

        return $this->respondCreated([
            'review'     => $reviewModel->find((int) $reviewModel->getInsertID()),
            'user_topic' => $userTopicModel->find($userTopic['id']),
        ]);
    }

    // GET /api/topic-reviews/today — repasos realizados hoy (un registro por tema, el más reciente)
    public function today(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $today  = date('Y-m-d');

        $db        = db_connect();
        $todayStart = $today . ' 00:00:00';
        $todayEnd   = $today . ' 23:59:59';

        $rows = $db->table('topic_reviews')
            ->select('topic_id, performance_score')
            ->where('user_id', $userId)
            ->where('reviewed_at >=', $todayStart)
            ->where('reviewed_at <=', $todayEnd)
            ->orderBy('reviewed_at', 'DESC')
            ->get()
            ->getResultArray();

        // Un score por tema: el primero (más reciente gracias al ORDER BY DESC)
        $byTopic = [];
        foreach ($rows as $row) {
            $tid = (int) $row['topic_id'];
            if (! isset($byTopic[$tid])) {
                $byTopic[$tid] = (int) $row['performance_score'];
            }
        }

        return $this->respond(['reviews' => $byTopic]);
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
