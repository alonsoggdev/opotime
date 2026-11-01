<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Mensajes que Oppy (la mascota) muestra al usuario. Los escribe el asistente de IA del propio
// usuario a través del MCP; pueden sugerir temas para un test de repaso.
class CreateOppyNotes extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            // Quién la ha escrito: nombre del asistente conectado
            'author'          => ['type' => 'VARCHAR', 'constraint' => 150],
            'title'           => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'body'            => ['type' => 'TEXT'],
            // Lista JSON de IDs de temas sugeridos para repasar
            'topic_ids'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'test_attempt_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'read_at'         => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'created_at']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('oppy_notes', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']);
    }

    public function down(): void
    {
        $this->forge->dropTable('oppy_notes', true);
    }
}
