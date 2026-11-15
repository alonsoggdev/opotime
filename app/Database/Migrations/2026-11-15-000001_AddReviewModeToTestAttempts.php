<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Modo 'review': test con las preguntas falladas más las de temas a punto de olvidarse
class AddReviewModeToTestAttempts extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('test_attempts', [
            'mode' => [
                'name'       => 'mode',
                'type'       => 'ENUM',
                'constraint' => ['full', 'topics', 'failed', 'exam', 'review'],
                'default'    => 'full',
            ],
        ]);
    }

    public function down(): void
    {
        $this->db->query("UPDATE test_attempts SET mode = 'full' WHERE mode = 'review'");

        $this->forge->modifyColumn('test_attempts', [
            'mode' => [
                'name'       => 'mode',
                'type'       => 'ENUM',
                'constraint' => ['full', 'topics', 'failed', 'exam'],
                'default'    => 'full',
            ],
        ]);
    }
}
