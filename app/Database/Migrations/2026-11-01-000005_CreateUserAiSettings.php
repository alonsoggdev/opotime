<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Clave de API propia (opcional) del usuario para que Oppy hable con IA dentro de la app.
// La clave se guarda cifrada con encryption.key y nunca se devuelve al cliente.
class CreateUserAiSettings extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'provider'          => ['type' => 'ENUM', 'constraint' => ['anthropic', 'openai']],
            'model'             => ['type' => 'VARCHAR', 'constraint' => 100],
            'api_key_encrypted' => ['type' => 'TEXT'],
            // Últimos caracteres de la clave, para reconocerla
            'key_hint'          => ['type' => 'VARCHAR', 'constraint' => 12],
            'created_at'        => ['type' => 'DATETIME'],
            'updated_at'        => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_ai_settings', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('user_ai_settings', true);
    }
}
