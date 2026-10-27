<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Prueba tipo test (o mixta) a la que pertenece cada simulacro de test
class AddExamIdToTestAttempts extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('test_attempts', [
            'exam_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'user_id',
            ],
        ]);
        $this->db->query('ALTER TABLE test_attempts ADD CONSTRAINT fk_test_attempts_exam_id FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE SET NULL ON UPDATE CASCADE');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE test_attempts DROP FOREIGN KEY fk_test_attempts_exam_id');
        $this->forge->dropColumn('test_attempts', 'exam_id');
    }
}
