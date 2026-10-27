<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// La tabla exams pasa a guardar las pruebas de un proceso. exam_format se sustituye por type:
// desarrollo y test se mantienen, ambos → mixto (la migración de datos siguiente los divide en dos pruebas).
class AddProcessFieldsToExams extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('exams', [
            'process_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id',
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['test', 'desarrollo', 'mixto', 'caso_practico', 'idiomas'],
                'default'    => 'desarrollo',
                'null'       => false,
                'after'      => 'name',
            ],
            'position' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'default'  => 1,
                'after'    => 'type',
            ],
            'is_eliminatory' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'after'      => 'position',
            ],
            // Configuración de los tipos sin columnas propias (caso práctico, idiomas...) en JSON
            'config' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'test_block_distribution',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'done', 'passed', 'failed'],
                'default'    => 'pending',
                'after'      => 'config',
            ],
            // Nota obtenida en la prueba real (escala libre, normalmente sobre 10)
            'result_score' => [
                'type'       => 'DECIMAL',
                'constraint' => '6,2',
                'null'       => true,
                'after'      => 'status',
            ],
        ]);

        $this->db->query("UPDATE exams SET type = CASE exam_format WHEN 'test' THEN 'test' WHEN 'ambos' THEN 'mixto' ELSE 'desarrollo' END");
        $this->db->query('ALTER TABLE exams ADD CONSTRAINT fk_exams_process_id FOREIGN KEY (process_id) REFERENCES processes(id) ON DELETE CASCADE ON UPDATE CASCADE');
        $this->forge->dropColumn('exams', 'exam_format');
    }

    public function down(): void
    {
        $this->forge->addColumn('exams', [
            'exam_format' => [
                'type'       => 'ENUM',
                'constraint' => ['desarrollo', 'test', 'ambos'],
                'default'    => 'desarrollo',
                'null'       => false,
                'after'      => 'exam_date',
            ],
        ]);
        $this->db->query("UPDATE exams SET exam_format = CASE type WHEN 'test' THEN 'test' WHEN 'mixto' THEN 'ambos' ELSE 'desarrollo' END");
        $this->db->query('ALTER TABLE exams DROP FOREIGN KEY fk_exams_process_id');
        $this->forge->dropColumn('exams', ['process_id', 'type', 'position', 'is_eliminatory', 'config', 'status', 'result_score']);
    }
}
