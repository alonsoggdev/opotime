<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddExamIdToTopics extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('topics', [
            'exam_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id',
            ],
        ]);

        $this->db->query('ALTER TABLE topics ADD CONSTRAINT fk_topics_exam_id FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE CASCADE');
        $this->db->query('ALTER TABLE topics ADD INDEX idx_topics_exam_id (exam_id)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE topics DROP FOREIGN KEY fk_topics_exam_id');
        $this->forge->dropColumn('topics', 'exam_id');
    }
}
