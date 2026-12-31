<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Temas dados por estudiados en la sesión de un día sin hacer su test suelto (mark_topics_studied del MCP).
// test_attempt_id es el test, normalmente de varios temas, con el que se han trabajado.
class CreateTopicStudyMarks extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true];
        $this->forge->addField([
            'id'              => $id + ['auto_increment' => true],
            'user_id'         => $id,
            'topic_id'        => $id,
            'date'            => ['type' => 'DATE'],
            'test_attempt_id' => $id + ['null' => true],
            'created_at'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'date', 'topic_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'topics', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('test_attempt_id', 'test_attempts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('topic_study_marks', false, [
            'ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('topic_study_marks', true);
    }
}
