<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Conexiones de asistentes de IA al MCP de OpoTime. Cada fila es una conexión:
// - OAuth (client_id): token de acceso de 1 h + token de refresco que rota en cada uso.
// - Token personal (client_id null): sin caducidad, para clientes que solo admiten una cabecera.
// Solo se guardan hashes SHA-256 de los tokens.
class CreateMcpTokens extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'client_id'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 150],
            'access_hash'        => ['type' => 'CHAR', 'constraint' => 64],
            'refresh_hash'       => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'access_expires_at'  => ['type' => 'DATETIME', 'null' => true],
            'refresh_expires_at' => ['type' => 'DATETIME', 'null' => true],
            'last_used_at'       => ['type' => 'DATETIME', 'null' => true],
            'revoked_at'         => ['type' => 'DATETIME', 'null' => true],
            'created_at'         => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('access_hash');
        $this->forge->addUniqueKey('refresh_hash');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('mcp_tokens', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('mcp_tokens', true);
    }
}
