<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Apuntes del usuario: un documento (JSON del editor) por tema, más un índice de las preguntas
// falladas que el usuario ha enviado a sus apuntes.
class CreateTopicNotes extends Migration
{
    private const TABLE_OPTIONS = ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci'];

    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'topic_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            // Documento del editor (ProseMirror/TipTap) en JSON
            'content'      => ['type' => 'LONGTEXT', 'null' => true],
            // Texto plano del documento: sirve para buscar y para el resumen de la lista
            'content_text' => ['type' => 'MEDIUMTEXT', 'null' => true],
            'word_count'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            // Sube con cada guardado: evita que una pestaña antigua pise los cambios de otra
            'revision'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'created_at'   => ['type' => 'DATETIME'],
            'updated_at'   => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'topic_id']);
        $this->forge->addKey('topic_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'topics', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('topic_notes', false, self::TABLE_OPTIONS);

        // Preguntas falladas que ya están en los apuntes de un tema (se mantiene al guardar la nota)
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'topic_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'question_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'test_attempt_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'question_id']);
        $this->forge->addKey(['user_id', 'topic_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'topics', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('question_id', 'questions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('topic_note_questions', false, self::TABLE_OPTIONS);
    }

    public function down(): void
    {
        $this->forge->dropTable('topic_note_questions', true);
        $this->forge->dropTable('topic_notes', true);
    }
}
