<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Preguntas de cada simulacro test y la respuesta del usuario
class CreateTestAttemptAnswers extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'test_attempt_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'question_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'position' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
            ],
            // IDs de las opciones marcadas, en JSON (null = en blanco)
            'selected_option_ids' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'result' => [
                'type'       => 'ENUM',
                'constraint' => ['correct', 'wrong', 'blank'],
                'null'       => true,
            ],
            'created_at' => ['type' => 'DATETIME'],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('test_attempt_id');
        $this->forge->addKey('question_id');

        $this->forge->createTable('test_attempt_answers', false, [
            'ENGINE'          => 'InnoDB',
            'DEFAULT CHARSET' => 'utf8mb4',
            'COLLATE'         => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('test_attempt_answers', true);
    }
}
