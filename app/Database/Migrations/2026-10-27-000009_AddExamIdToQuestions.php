<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Prueba tipo test a la que pertenece una pregunta. Solo importa en las preguntas sin tema:
// las que tienen tema entran en los tests de las pruebas cuyo temario incluye ese tema.
class AddExamIdToQuestions extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('questions', [
            'exam_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'user_id',
            ],
        ]);
        $this->db->query('ALTER TABLE questions ADD CONSTRAINT fk_questions_exam_id FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE SET NULL ON UPDATE CASCADE');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE questions DROP FOREIGN KEY fk_questions_exam_id');
        $this->forge->dropColumn('questions', 'exam_id');
    }
}
