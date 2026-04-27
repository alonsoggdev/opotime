<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPomodoroToStudySessions extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('study_sessions', [
            'pomodoro_enabled' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'after'      => 'topic_id',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('study_sessions', 'pomodoro_enabled');
    }
}
