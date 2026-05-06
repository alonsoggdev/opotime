<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOposicionIdToUsers extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'oposicion_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id',
            ],
        ]);

        $this->db->query('ALTER TABLE users ADD CONSTRAINT fk_users_oposicion_id FOREIGN KEY (oposicion_id) REFERENCES oposiciones(id) ON DELETE SET NULL ON UPDATE CASCADE');
        $this->db->query('ALTER TABLE users ADD INDEX idx_users_oposicion_id (oposicion_id)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE users DROP FOREIGN KEY fk_users_oposicion_id');
        $this->forge->dropColumn('users', 'oposicion_id');
    }
}
