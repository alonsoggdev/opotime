<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Tests con preguntas concretas (MCP, create_practice_test con question_ids):
// - Modo 'custom': son parciales, así que no dan temas por estudiados ni completan nada del calendario o de la sesión de hoy.
// - title: nombre del test en la app; null = el de su modo.
class AddCustomTestsToTestAttempts extends Migration
{
    private const MODES = ['full', 'topics', 'failed', 'exam', 'review', 'daily'];

    public function up(): void
    {
        $this->setModes([...self::MODES, 'custom']);
        $this->forge->addColumn('test_attempts', [
            'title' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'mode'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('test_attempts', 'title');
        // 'daily' es el único modo anterior que tampoco completa días del calendario
        $this->db->query("UPDATE test_attempts SET mode = 'daily' WHERE mode = 'custom'");
        $this->setModes(self::MODES);
    }

    private function setModes(array $modes): void
    {
        $this->forge->modifyColumn('test_attempts', [
            'mode' => ['name' => 'mode', 'type' => 'ENUM', 'constraint' => $modes, 'default' => 'full'],
        ]);
    }
}
