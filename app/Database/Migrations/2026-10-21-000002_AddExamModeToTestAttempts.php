<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Modo 'exam': test generado con el reparto por bloques del examen real
class AddExamModeToTestAttempts extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('test_attempts', [
            'mode' => [
                'name'       => 'mode',
                'type'       => 'ENUM',
                'constraint' => ['full', 'topics', 'failed', 'exam'],
                'default'    => 'full',
            ],
        ]);
    }

    public function down(): void
    {
        $this->db->query("UPDATE test_attempts SET mode = 'full' WHERE mode = 'exam'");

        $this->forge->modifyColumn('test_attempts', [
            'mode' => [
                'name'       => 'mode',
                'type'       => 'ENUM',
                'constraint' => ['full', 'topics', 'failed'],
                'default'    => 'full',
            ],
        ]);
    }
}
