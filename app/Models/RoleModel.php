<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table = 'roles';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['name'];

    public function findByName(string $name): ?array
    {
        $role = $this->where('name', $name)->first();

        return $role ?: null;
    }
}
