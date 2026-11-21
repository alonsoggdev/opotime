<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Registro de cada repaso con su resultado.
// Tras guardar un repaso, el llamador debe actualizar la fila correspondiente
// en user_topics con los nuevos valores SM-2 (ease_factor, interval_days, next_review_at).
class TopicReviewModel extends Model
{
    protected $table      = 'topic_reviews';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'topic_id',
        'reviewed_at',
        'performance_score',
        'source',
        'new_interval_days',
        'new_ease_factor',
        'created_at',
    ];

    protected $validationRules = [
        'user_id'           => 'required|integer',
        'topic_id'          => 'required|integer',
        'performance_score' => 'required|numeric|greater_than_equal_to[0]|less_than_equal_to[10]',
        'source'            => 'permit_empty|in_list[self,academia,test,caso_practico,idiomas]',
        'new_interval_days' => 'required|integer|greater_than[0]',
        'new_ease_factor'   => 'required|decimal',
    ];

    // Historial completo de repasos de un usuario para un tema
    public function findForUserTopic(int $userId, int $topicId): array
    {
        return $this->where('user_id', $userId)
            ->where('topic_id', $topicId)
            ->orderBy('reviewed_at', 'DESC')
            ->findAll();
    }

    // Último repaso registrado para un par (usuario, tema)
    public function latestForUserTopic(int $userId, int $topicId): ?array
    {
        $row = $this->where('user_id', $userId)
            ->where('topic_id', $topicId)
            ->orderBy('reviewed_at', 'DESC')
            ->first();

        return $row ?: null;
    }

    // ¿El último repaso del tema es de hoy y de test o autoevaluación? Con otro así el mismo día,
    // los dos se fusionan en uno (ver SM2HistoryService::replay).
    public function hasMergeableToday(int $userId, int $topicId, string $today): bool
    {
        $latest = $this->latestForUserTopic($userId, $topicId);

        return $latest !== null
            && substr((string) $latest['reviewed_at'], 0, 10) === $today
            && in_array($latest['source'], ['test', 'self'], true);
    }

    // Todos los repasos de un usuario ordenados por fecha descendente
    public function findForUser(int $userId, int $limit = 50): array
    {
        return $this->select('topic_reviews.*, topics.title, topics.topic_number')
            ->join('topics', 'topics.id = topic_reviews.topic_id', 'left')
            ->where('topic_reviews.user_id', $userId)
            ->orderBy('topic_reviews.reviewed_at', 'DESC')
            ->findAll($limit);
    }
}
