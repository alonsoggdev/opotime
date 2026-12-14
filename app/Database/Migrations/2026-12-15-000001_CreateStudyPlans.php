<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Calendario de estudio: plan día a día desde una fecha de inicio hasta la fecha de la prueba del proceso.
// Los días se generan con StudyPlanGenerator y se guardan para poder respetar el pasado y las ediciones a mano.
class CreateStudyPlans extends Migration
{
    private const TABLE = ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci'];

    public const DAY_TYPES = [
        'nuevo', 'repaso', 'simulacro_bloque', 'repaso_bloque', 'simulacro_parcial',
        'repaso_fallos', 'caso_practico', 'descanso', 'festivo', 'examen',
    ];

    public function up(): void
    {
        // Un plan por proceso de oposición
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'process_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            // Prueba de "Mi proceso" de la que sale la fecha objetivo, y la fecha con la que se generó el plan
            'exam_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'start_date'  => ['type' => 'DATE'],
            'exam_date'   => ['type' => 'DATE', 'null' => true],
            // Patrón semanal, fase final, festivos… (ver StudyPlanGenerator::DEFAULT_SETTINGS)
            'settings'    => ['type' => 'TEXT', 'null' => true],
            // Temas que no han cabido antes del examen (JSON de topic_id)
            'unscheduled' => ['type' => 'TEXT', 'null' => true],
            // Ritmo efectivo de cada bloque en la última generación (JSON)
            'paces'       => ['type' => 'TEXT', 'null' => true],
            'last_regenerated_at' => ['type' => 'DATETIME', 'null' => true],
            'last_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'DATETIME'],
            'updated_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('process_id');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('process_id', 'processes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_plans', false, self::TABLE);

        // Ritmo de cada bloque para el usuario (los bloques son globales). comfort 'auto' = lo decide el plan.
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'category_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'comfort'        => ['type' => 'ENUM', 'constraint' => ['auto', 'comodo', 'normal', 'dificil'], 'default' => 'auto'],
            // Temas nuevos por día fijados a mano (null = según comfort)
            'topics_per_day' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'null' => true],
            'created_at'     => ['type' => 'DATETIME'],
            'updated_at'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'category_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'topic_categories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_plan_block_paces', false, self::TABLE);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'plan_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'date'            => ['type' => 'DATE'],
            'type'            => ['type' => 'ENUM', 'constraint' => self::DAY_TYPES],
            'phase'           => ['type' => 'ENUM', 'constraint' => ['temario', 'consolidacion', 'taper'], 'default' => 'temario'],
            // Bloque(s) del día en repasos y simulacros de bloque (JSON de category_id)
            'block_ids'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'question_count'  => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
            // Estado marcado a mano; null = se deduce de la actividad real (repasos, tests, práctica)
            'manual_status'   => ['type' => 'ENUM', 'constraint' => ['done', 'pending', 'skipped'], 'null' => true],
            // Editado a mano: la regeneración lo respeta
            'is_locked'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'checklist_state' => ['type' => 'TEXT', 'null' => true],
            'test_attempt_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'note'            => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_at'      => ['type' => 'DATETIME'],
            'updated_at'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['plan_id', 'date']);
        $this->forge->addForeignKey('plan_id', 'study_plans', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_plan_days', false, self::TABLE);

        $this->forge->addField([
            'id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'day_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'topic_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'role'     => ['type' => 'ENUM', 'constraint' => ['nuevo', 'repaso'], 'default' => 'nuevo'],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('day_id');
        $this->forge->addKey('topic_id');
        $this->forge->addForeignKey('day_id', 'study_plan_days', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'topics', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_plan_day_topics', false, self::TABLE);

        // Festivos personales y descansos forzados (viajes, imprevistos)
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'date'       => ['type' => 'DATE'],
            'type'       => ['type' => 'ENUM', 'constraint' => ['festivo', 'descanso'], 'default' => 'descanso'],
            'reason'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'date']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_plan_exceptions', false, self::TABLE);
    }

    public function down(): void
    {
        $this->forge->dropTable('study_plan_exceptions', true);
        $this->forge->dropTable('study_plan_day_topics', true);
        $this->forge->dropTable('study_plan_days', true);
        $this->forge->dropTable('study_plan_block_paces', true);
        $this->forge->dropTable('study_plans', true);
    }
}
