<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateUserTopics extends Migration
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
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'topic_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            // Estado del tema para este usuario
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['not_started', 'in_progress', 'mastered'],
                'default'    => 'not_started',
            ],
            // Veces que el usuario ha estudiado este tema
            'study_count' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'last_studied_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            // Calculado por el sistema SM-2 tras cada repaso
            'next_review_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            // Factor de facilidad SM-2 (mín. 1.3, por defecto 2.5)
            'ease_factor' => [
                'type'       => 'DECIMAL',
                'constraint' => '4,2',
                'default'    => '2.50',
            ],
            // Días hasta el próximo repaso calculado por SM-2
            'interval_days' => [
                'type'       => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
                'default'    => 1,
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
            'updated_at' => [
                'type' => 'DATETIME',
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'topic_id']);
        $this->forge->addKey('user_id');
        $this->forge->addKey('topic_id');
        $this->forge->addKey('status');
        $this->forge->addKey('next_review_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'topics', 'id', 'CASCADE', 'CASCADE');

        $this->forge->createTable('user_topics', false, [
            'ENGINE'          => 'InnoDB',
            'DEFAULT CHARSET' => 'utf8mb4',
            'COLLATE'         => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('user_topics', true);
    }
}
