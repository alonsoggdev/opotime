<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Relación usuario ↔ tema. Una fila por (user_id, topic_id).
// Almacena el estado del tema y los parámetros SM-2 del usuario.
// Se actualiza tras cada repaso registrado en TopicReviewModel.
class UserTopicModel extends Model
{
    protected $table      = 'user_topics';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'topic_id',
        'status',
        'importance',
        'study_count',
        'last_studied_at',
        'next_review_at',
        'ease_factor',
        'interval_days',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'user_id'    => 'required|integer',
        'topic_id'   => 'required|integer',
        'status'     => 'permit_empty|in_list[not_started,in_progress,mastered]',
        'importance' => 'permit_empty|in_list[1,2,3]',
    ];

    // Todos los temas de un usuario con info del tema.
    // today_score/today_source ignoran los repasos de tests: un test actualiza el SM-2
    // pero no cuenta como "tema estudiado hoy" en el plan diario.
    public function findForUser(int $userId): array
    {
        $today = date('Y-m-d');

        $mockCount = '(SELECT COUNT(*) FROM mock_exam_results mer'
            . ' JOIN mock_exams me ON me.id = mer.mock_exam_id'
            . ' WHERE me.user_id = user_topics.user_id'
            . ' AND mer.topic_id = topics.id'
            . ' AND mer.was_developed = 1) AS mock_exam_count';

        $todayScore = "(SELECT tr.performance_score FROM topic_reviews tr"
            . " WHERE tr.user_id = user_topics.user_id"
            . " AND tr.topic_id = topics.id"
            . " AND tr.reviewed_at >= '{$today} 00:00:00'"
            . " AND tr.reviewed_at <= '{$today} 23:59:59'"
            . " AND tr.source IN ('self', 'academia')"
            . " ORDER BY tr.reviewed_at DESC LIMIT 1) AS today_score";

        $todaySource = "(SELECT tr.source FROM topic_reviews tr"
            . " WHERE tr.user_id = user_topics.user_id"
            . " AND tr.topic_id = topics.id"
            . " AND tr.reviewed_at >= '{$today} 00:00:00'"
            . " AND tr.reviewed_at <= '{$today} 23:59:59'"
            . " AND tr.source IN ('self', 'academia')"
            . " ORDER BY tr.reviewed_at DESC LIMIT 1) AS today_source";

        return $this->select("user_topics.*, topics.title, topics.description, topics.topic_number, topics.exam_id, topics.category_id, COALESCE(tc.name, topics.category) AS category, {$mockCount}, {$todayScore}, {$todaySource}")
            ->join('topics', 'topics.id = user_topics.topic_id', 'left')
            ->join('topic_categories tc', 'tc.id = topics.category_id', 'left')
            ->where('user_topics.user_id', $userId)
            ->where('topics.is_active', 1)
            ->orderBy('topics.topic_number', 'ASC')
            ->findAll();
    }

    // Temas pendientes de repaso (next_review_at <= ahora)
    public function findDueForReview(int $userId): array
    {
        return $this->select('user_topics.*, topics.title, topics.topic_number, topics.category_id, COALESCE(tc.name, topics.category) AS category')
            ->join('topics', 'topics.id = user_topics.topic_id', 'left')
            ->join('topic_categories tc', 'tc.id = topics.category_id', 'left')
            ->where('user_topics.user_id', $userId)
            ->where('topics.is_active', 1)
            ->where('user_topics.next_review_at <=', date('Y-m-d H:i:s'))
            ->where('user_topics.next_review_at IS NOT NULL', null, false)
            ->orderBy('user_topics.next_review_at', 'ASC')
            ->orderBy('topics.topic_number', 'ASC')
            ->findAll();
    }

    // Busca la fila o la crea con valores SM-2 por defecto
    public function findOrCreate(int $userId, int $topicId): array
    {
        $row = $this->where('user_id', $userId)
            ->where('topic_id', $topicId)
            ->first();

        if ($row !== null) {
            return $row;
        }

        $now = date('Y-m-d H:i:s');

        $this->insert([
            'user_id'      => $userId,
            'topic_id'     => $topicId,
            'status'       => 'not_started',
            'study_count'  => 0,
            'ease_factor'  => '2.50',
            'interval_days' => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return $this->find($this->getInsertID());
    }

    public function findByUserAndTopic(int $userId, int $topicId): ?array
    {
        $row = $this->where('user_id', $userId)
            ->where('topic_id', $topicId)
            ->first();

        return $row ?: null;
    }
}
