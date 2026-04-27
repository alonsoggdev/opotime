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
        'topics_per_draw',
        'topics_to_develop',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'name'              => 'required|max_length[255]',
        'exam_date'         => 'permit_empty|valid_date[Y-m-d]',
        'topics_per_draw'   => 'permit_empty|integer|greater_than[0]',
        'topics_to_develop' => 'permit_empty|integer|greater_than[0]',
        'is_active'         => 'permit_empty|in_list[0,1]',
    ];

    public function findActive(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('exam_date', 'ASC')
            ->findAll();
    }
}
