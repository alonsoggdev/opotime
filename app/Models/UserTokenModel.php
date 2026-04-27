<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class UserTokenModel extends Model
{
    protected $table = 'user_tokens';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'token',
        'expires_at',
        'created_at',
    ];

    public function findValidToken(string $token): ?array
    {
        $row = $this->where('token', $token)->first();

        return $row ?: null;
    }
}
