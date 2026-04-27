<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class UserPreferenceModel extends Model
{
    protected $table      = 'user_preferences';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'key',
        'value',
        'created_at',
        'updated_at',
    ];

    // Devuelve todas las preferencias del usuario como map key→value
    public function getForUser(int $userId): array
    {
        $rows = $this->where('user_id', $userId)->findAll();

        $result = [];
        foreach ($rows as $row) {
            $result[$row['key']] = $row['value'];
        }

        return $result;
    }

    // Crea o actualiza una preferencia (upsert)
    public function upsert(int $userId, string $key, string $value): void
    {
        $existing = $this->where('user_id', $userId)->where('key', $key)->first();
        $now      = date('Y-m-d H:i:s');

        if ($existing !== null) {
            $this->update($existing['id'], ['value' => $value, 'updated_at' => $now]);
        } else {
            $this->insert([
                'user_id'    => $userId,
                'key'        => $key,
                'value'      => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
