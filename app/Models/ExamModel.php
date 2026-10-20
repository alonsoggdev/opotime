<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ExamModel extends Model
{
    protected $table      = 'exams';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'name',
        'description',
        'exam_date',
        'exam_format',
        'topics_per_draw',
        'topics_to_develop',
        'test_question_count',
        'test_options_count',
        'test_penalty',
        'test_duration_minutes',
        'test_block_distribution',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'name'              => 'required|max_length[255]',
        'exam_date'         => 'permit_empty|valid_date[Y-m-d]',
        'topics_per_draw'   => 'permit_empty|integer|greater_than[0]',
        'topics_to_develop' => 'permit_empty|integer|greater_than[0]',
        'exam_format'       => 'permit_empty|in_list[desarrollo,test,ambos]',
        'is_active'         => 'permit_empty|in_list[0,1]',
    ];

    public function findActive(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('exam_date', 'ASC')
            ->findAll();
    }
}
