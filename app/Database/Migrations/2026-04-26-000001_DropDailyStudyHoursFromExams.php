<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class DropDailyStudyHoursFromExams extends Migration
{
    public function up(): void
    {
        $this->forge->dropColumn('exams', 'daily_study_hours');
    }

    public function down(): void
    {
        $this->forge->addColumn('exams', [
            'daily_study_hours' => [
                'type'       => 'DECIMAL',
                'constraint' => '4,1',
                'null'       => true,
                'after'      => 'exam_date',
            ],
        ]);
    }
}
