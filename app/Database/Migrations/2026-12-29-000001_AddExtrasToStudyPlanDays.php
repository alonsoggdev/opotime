<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Un día del calendario puede juntar varios tipos (temas nuevos + simulacro de bloque + caso práctico…). El principal
// sigue en type y los demás van aquí, cada uno con lo suyo (JSON: ver StudyPlanService::splitDay):
// [{ type, block_ids, topic_ids, question_count, test_attempt_id }]
class AddExtrasToStudyPlanDays extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('study_plan_days', [
            'extras' => ['type' => 'TEXT', 'null' => true, 'after' => 'question_count'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('study_plan_days', 'extras');
    }
}
