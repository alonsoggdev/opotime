<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class TopicCategoryModel extends Model
{
    protected $table      = 'topic_categories';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'name',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'name' => 'required|max_length[100]',
    ];

    public function findAllOrdered(): array
    {
        return $this->orderBy('name', 'ASC')->findAll();
    }

    public function findOrCreateByName(string $name): array
    {
        $name = trim($name);

        $existing = $this->where('name', $name)->first();
        if ($existing !== null) {
            return $existing;
        }

        $now = date('Y-m-d H:i:s');
        $this->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);

        return $this->find((int) $this->getInsertID());
    }
}
