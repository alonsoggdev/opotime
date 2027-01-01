<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Simulacros tipo test. Las preguntas y respuestas viven en test_attempt_answers.
class TestAttemptModel extends Model
{
    protected $table      = 'test_attempts';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'exam_id',
        'mode',
        'title',
        'question_count',
        'duration_minutes',
        'penalty',
        'status',
        'correct_count',
        'wrong_count',
        'blank_count',
        'score',
        'started_at',
        'completed_at',
        'created_at',
        'updated_at',
    ];

    public function findForUser(int $userId, ?int $limit = null, int $offset = 0): array
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($limit ?? 0, $offset);
    }

    public function findOwned(int $userId, int $id): ?array
    {
        $row = $this->where('user_id', $userId)->where('id', $id)->first();

        return $row ?: null;
    }

    // Filas de respuesta del simulacro con los datos actuales de cada pregunta
    public function findAnswers(int $attemptId): array
    {
        return $this->db->table('test_attempt_answers taa')
            ->select('taa.*, q.statement, q.explanation, q.topic_id, q.category_id, topics.title AS topic_title, topics.topic_number')
            ->join('questions q', 'q.id = taa.question_id', 'left')
            ->join('topics', 'topics.id = q.topic_id', 'left')
            ->where('taa.test_attempt_id', $attemptId)
            ->orderBy('taa.position', 'ASC')
            ->get()
            ->getResultArray();
    }

    // Borra el simulacro y sus respuestas
    public function deleteWithAnswers(int $id): void
    {
        $this->db->table('test_attempt_answers')->where('test_attempt_id', $id)->delete();
        $this->delete($id);
    }
}
