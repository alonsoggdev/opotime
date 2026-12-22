<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Services\QuestionScheduleService;
use App\Services\SM2HistoryService;
use CodeIgniter\Database\Migration;

// Sesión diaria:
// - Modo de test 'daily': el repaso mixto del día.
// - question_schedules: cuándo vuelve a salir cada pregunta fallada (1, 3, 7 y 21 días).
// Rellena el calendario de preguntas con las respuestas ya dadas y recalcula el SM-2 con la regla nueva
// (si el mismo día hay test y autoevaluación, manda la nota del test).
class AddDailySession extends Migration
{
    private const MODES = ['full', 'topics', 'failed', 'exam', 'review'];

    public function up(): void
    {
        $this->setModes([...self::MODES, 'daily']);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'question_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            // Peldaño: aciertos espaciados seguidos desde el último fallo (ver QuestionScheduleService::INTERVALS)
            'step'        => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            // Próximo día en que toca; null = aprendida, ya no se programa
            'due_date'    => ['type' => 'DATE', 'null' => true],
            // Veces que se ha fallado o dejado en blanco
            'lapses'      => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'updated_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('question_id');
        $this->forge->addKey(['user_id', 'due_date']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('question_id', 'questions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('question_schedules', false, [
            'ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci',
        ]);

        (new QuestionScheduleService())->rebuildAll();
        (new SM2HistoryService())->recalculateAll();
    }

    public function down(): void
    {
        $this->forge->dropTable('question_schedules', true);
        $this->db->query("UPDATE test_attempts SET mode = 'topics' WHERE mode = 'daily'");
        $this->setModes(self::MODES);
    }

    private function setModes(array $modes): void
    {
        $this->forge->modifyColumn('test_attempts', [
            'mode' => ['name' => 'mode', 'type' => 'ENUM', 'constraint' => $modes, 'default' => 'full'],
        ]);
    }
}
