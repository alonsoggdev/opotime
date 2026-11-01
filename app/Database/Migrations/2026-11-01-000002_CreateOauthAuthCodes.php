<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Códigos de autorización OAuth de un solo uso (10 minutos). Solo se guarda el hash del código.
class CreateOauthAuthCodes extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code_hash'      => ['type' => 'CHAR', 'constraint' => 64],
            'client_id'      => ['type' => 'VARCHAR', 'constraint' => 64],
            'user_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'redirect_uri'   => ['type' => 'TEXT'],
            'code_challenge' => ['type' => 'VARCHAR', 'constraint' => 128],
            'scope'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'expires_at'     => ['type' => 'DATETIME'],
            'used_at'        => ['type' => 'DATETIME', 'null' => true],
            'created_at'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code_hash');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('oauth_auth_codes', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('oauth_auth_codes', true);
    }
}
