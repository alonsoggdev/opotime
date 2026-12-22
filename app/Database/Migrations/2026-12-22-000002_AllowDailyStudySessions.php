<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Una sesión de estudio sin tema es la sesión de hoy completa (repaso, tema nuevo y cierre) en modo concentración
class AllowDailyStudySessions extends Migration
{
    public function up(): void
    {
        $this->setNullable(true);
    }

    public function down(): void
    {
        $this->db->table('study_sessions')->where('topic_id IS NULL', null, false)->delete();
        $this->setNullable(false);
    }

    private function setNullable(bool $null): void
    {
        $this->forge->modifyColumn('study_sessions', [
            'topic_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => $null],
        ]);
    }
}
