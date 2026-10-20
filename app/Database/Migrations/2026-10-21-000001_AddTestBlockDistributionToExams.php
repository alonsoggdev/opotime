<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Reparto de las preguntas del test por bloques, en JSON:
// [{"category_ids": [1], "count": 30}, {"category_ids": [2, 3, 4], "count": 100}]
// Un grupo con varios bloques reparte su cantidad al azar entre ellos.
class AddTestBlockDistributionToExams extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('exams', [
            'test_block_distribution' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'test_duration_minutes',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('exams', 'test_block_distribution');
    }
}
