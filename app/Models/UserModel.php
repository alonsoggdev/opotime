<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'email',
        'password',
        'role_id',
        'oposicion_id',
        'provider',
        'provider_id',
        'created_at',
    ];

    public function findByEmail(string $email): ?array
    {
        $user = $this->where('email', $email)->first();

        return $user ?: null;
    }

    public function findWithRole(int $id): ?array
    {
        $user = $this->select('users.*, roles.name AS role_name')
            ->join('roles', 'roles.id = users.role_id', 'left')
            ->where('users.id', $id)
            ->first();

        return $user ?: null;
    }

    public function findByEmailWithRole(string $email): ?array
    {
        $user = $this->select('users.*, roles.name AS role_name')
            ->join('roles', 'roles.id = users.role_id', 'left')
            ->where('users.email', $email)
            ->first();

        return $user ?: null;
    }
}
