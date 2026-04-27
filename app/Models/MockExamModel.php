<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class MockExamModel extends Model
{
    protected $table      = 'mock_exams';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'exam_id',
        'topics_per_draw',
        'topics_to_develop',
        'duration_minutes',
        'status',
        'started_at',
        'completed_at',
        'created_at',
        'updated_at',
    ];

    public function findForUser(int $userId): array
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    // Temas sorteados para un simulacro (con info del tema)
    public function findDrawnTopics(int $mockExamId): array
    {
        return db_connect()
            ->table('mock_exam_results mer')
            ->select('mer.*, topics.title, topics.topic_number, topics.category')
            ->join('topics', 'topics.id = mer.topic_id', 'left')
            ->where('mer.mock_exam_id', $mockExamId)
            ->orderBy('topics.topic_number', 'ASC')
            ->get()
            ->getResultArray();
    }
}
