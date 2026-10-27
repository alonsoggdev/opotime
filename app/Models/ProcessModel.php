<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Proceso de oposición del usuario. Agrupa sus pruebas (ExamModel).
class ProcessModel extends Model
{
    protected $table      = 'processes';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'oposicion_id',
        'name',
        'is_active',
        'finished_at',
        'created_at',
        'updated_at',
    ];

    protected $validationRules = [
        'user_id' => 'required|integer',
        'name'    => 'required|max_length[255]',
    ];

    // Proceso con el que trabaja la interfaz: el activo más reciente
    public function findActiveForUser(int $userId): ?array
    {
        $row = $this->where('user_id', $userId)
            ->where('is_active', 1)
            ->orderBy('id', 'DESC')
            ->first();

        return $row ?: null;
    }
}
