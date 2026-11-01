<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Clientes OAuth registrados por los asistentes de IA (Claude, ChatGPT…) que se conectan al MCP de OpoTime.
// Se dan de alta solos con el registro dinámico (RFC 7591); son clientes públicos con PKCE, sin secreto.
class CreateOauthClients extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'client_id'     => ['type' => 'VARCHAR', 'constraint' => 64],
            'client_name'   => ['type' => 'VARCHAR', 'constraint' => 150],
            // Lista JSON de redirect_uri permitidas
            'redirect_uris' => ['type' => 'TEXT'],
            'created_at'    => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('client_id');
        $this->forge->createTable('oauth_clients', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('oauth_clients', true);
    }
}
