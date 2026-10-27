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
        'process_id',
        'name',
        'type',
        'position',
        'is_eliminatory',
        'description',
        'exam_date',
        'topics_per_draw',
        'topics_to_develop',
        'test_question_count',
        'test_options_count',
        'test_penalty',
        'test_duration_minutes',
        'test_block_distribution',
        'config',
        'status',
        'result_score',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'name'              => 'required|max_length[255]',
        'exam_date'         => 'permit_empty|valid_date[Y-m-d]',
        'topics_per_draw'   => 'permit_empty|integer|greater_than[0]',
        'topics_to_develop' => 'permit_empty|integer|greater_than[0]',
        'type'              => 'permit_empty|in_list[test,desarrollo,mixto,caso_practico,idiomas]',
        'status'            => 'permit_empty|in_list[pending,done,passed,failed]',
        'is_active'         => 'permit_empty|in_list[0,1]',
    ];

    // Pruebas de un proceso en su orden
    public function findForProcess(int $processId): array
    {
        return $this->where('process_id', $processId)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
