<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDrawFieldsToExams extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('exams', [
            'topics_per_draw' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'exam_date',
            ],
            'topics_to_develop' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'topics_per_draw',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('exams', ['topics_per_draw', 'topics_to_develop']);
    }
}
