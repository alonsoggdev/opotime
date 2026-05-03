<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddVipRole extends Migration
{
    public function up(): void
    {
        $exists = $this->db->table('roles')->where('name', 'vip')->countAllResults() > 0;
        if (! $exists) {
            $this->db->table('roles')->insert(['name' => 'vip']);
        }
    }

    public function down(): void
    {
        $this->db->table('roles')->where('name', 'vip')->delete();
    }
}
