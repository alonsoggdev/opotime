<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $role = $this->db->table('roles')
            ->where('name', 'admin')
            ->get()
            ->getRowArray();

        if ($role === null) {
            $this->db->table('roles')->insert([
                'name' => 'admin',
            ]);

            $roleId = (int) $this->db->insertID();
        } else {
            $roleId = (int) $role['id'];
        }

        $email = 'alonsogg@hotmail.es';

        $existingUser = $this->db->table('users')
            ->where('email', $email)
            ->get()
            ->getRowArray();

        $payload = [
            'email' => $email,
            'password' => password_hash('admin2025!', PASSWORD_DEFAULT),
            'role_id' => $roleId,
            'provider' => 'local',
            'provider_id' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        if ($existingUser === null) {
            $this->db->table('users')->insert($payload);
            return;
        }

        $this->db->table('users')
            ->where('email', $email)
            ->update([
                'password' => $payload['password'],
                'role_id' => $roleId,
                'provider' => 'local',
                'provider_id' => null,
            ]);
    }
}
