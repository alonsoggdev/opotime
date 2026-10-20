<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Relación usuario ↔ examen. Una fila por (user_id, exam_id).
class UserExamModel extends Model
{
    protected $table      = 'user_exams';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'exam_id',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'user_id' => 'required|integer',
        'exam_id' => 'required|integer',
    ];

    // Todos los exámenes de un usuario con info del examen
    public function findForUser(int $userId): array
    {
        return $this->select('user_exams.*, exams.name, exams.description, exams.exam_date, exams.exam_format, exams.topics_per_draw, exams.topics_to_develop, exams.test_question_count, exams.test_options_count, exams.test_penalty, exams.test_duration_minutes, exams.test_block_distribution')
            ->join('exams', 'exams.id = user_exams.exam_id', 'left')
            ->where('user_exams.user_id', $userId)
            ->where('exams.is_active', 1)
            ->orderBy('exams.exam_date', 'ASC')
            ->findAll();
    }

    public function findByUserAndExam(int $userId, int $examId): ?array
    {
        $row = $this->where('user_id', $userId)
            ->where('exam_id', $examId)
            ->first();

        return $row ?: null;
    }
}
