<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Formato del examen teórico: desarrollo (sorteo de temas), test o ambos ejercicios
class AddTestFormatToExams extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('exams', [
            'exam_format' => [
                'type'       => 'ENUM',
                'constraint' => ['desarrollo', 'test', 'ambos'],
                'default'    => 'desarrollo',
                'null'       => false,
                'after'      => 'exam_date',
            ],
            'test_question_count' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'null'     => true,
                'after'    => 'topics_to_develop',
            ],
            'test_options_count' => [
                'type'       => 'TINYINT',
                'constraint' => 2,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'test_question_count',
            ],
            // Fracción de acierto que resta cada fallo (0 = sin penalización, 0.3333 = 1/3...)
            'test_penalty' => [
                'type'       => 'DECIMAL',
                'constraint' => '5,4',
                'null'       => true,
                'after'      => 'test_options_count',
            ],
            'test_duration_minutes' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'null'     => true,
                'after'    => 'test_penalty',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('exams', [
            'exam_format',
            'test_question_count',
            'test_options_count',
            'test_penalty',
            'test_duration_minutes',
        ]);
    }
}
