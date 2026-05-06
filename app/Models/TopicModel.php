<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Catálogo global de temas. No pertenece a ningún usuario concreto.
// La relación usuario ↔ tema se gestiona en UserTopicModel.
class TopicModel extends Model
{
    protected $table      = 'topics';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'exam_id',
        'title',
        'description',
        'topic_number',
        'category',
        'category_id',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'exam_id'      => 'permit_empty|integer',
        'title'        => 'required|max_length[255]',
        'topic_number' => 'required|integer|greater_than[0]',
        'category'     => 'permit_empty|max_length[100]',
        'is_active'    => 'permit_empty|in_list[0,1]',
    ];

    public function findActive(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('topic_number', 'ASC')
            ->findAll();
    }

    public function findByExam(int $examId): array
    {
        return $this->where('exam_id', $examId)
            ->where('is_active', 1)
            ->orderBy('topic_number', 'ASC')
            ->findAll();
    }

    public function findByCategory(string $category): array
    {
        return $this->where('is_active', 1)
            ->where('category', $category)
            ->orderBy('topic_number', 'ASC')
            ->findAll();
    }

    public function categories(): array
    {
        $rows = $this->select('DISTINCT category')
            ->where('is_active', 1)
            ->where('category IS NOT NULL', null, false)
            ->orderBy('category', 'ASC')
            ->findAll();

        return array_column($rows, 'category');
    }
}
