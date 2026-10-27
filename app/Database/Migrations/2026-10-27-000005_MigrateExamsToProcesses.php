<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Convierte el examen único de cada usuario (user_exams) en la prueba 1 de un proceso nuevo.
// Los exámenes "ambos" (ahora type = mixto) se dividen: el original queda como prueba de desarrollo
// y se crea una prueba tipo test con la misma fecha que incluye su temario entero.
// Los temas sin prueba se asignan a la primera prueba del proceso.
class MigrateExamsToProcesses extends Migration
{
    public function up(): void
    {
        $db  = $this->db;
        $now = date('Y-m-d H:i:s');

        $rows = $db->query(
            'SELECT ue.user_id, u.oposicion_id, e.*
             FROM user_exams ue
             JOIN exams e ON e.id = ue.exam_id
             JOIN users u ON u.id = ue.user_id
             WHERE e.process_id IS NULL
             ORDER BY ue.user_id, e.exam_date IS NULL, e.exam_date, e.id'
        )->getResultArray();

        $processByUser = [];

        foreach ($rows as $exam) {
            $userId = (int) $exam['user_id'];

            if (! isset($processByUser[$userId])) {
                $db->table('processes')->insert([
                    'user_id'      => $userId,
                    'oposicion_id' => $exam['oposicion_id'],
                    'name'         => $exam['name'],
                    'is_active'    => 1,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                $processByUser[$userId] = ['id' => (int) $db->insertID(), 'position' => 0];
            }

            $process  = &$processByUser[$userId];
            $isMixed  = $exam['type'] === 'mixto';
            $examType = $isMixed ? 'desarrollo' : $exam['type'];

            $db->table('exams')->where('id', $exam['id'])->update([
                'process_id' => $process['id'],
                'name'       => $examType === 'test' ? 'Ejercicio tipo test' : 'Ejercicio de desarrollo',
                'type'       => $examType,
                'position'   => ++$process['position'],
                'updated_at' => $now,
            ]);

            $testExamId = $examType === 'test' ? (int) $exam['id'] : null;

            if ($isMixed) {
                $db->table('exams')->insert([
                    'process_id'              => $process['id'],
                    'name'                    => 'Ejercicio tipo test',
                    'type'                    => 'test',
                    'position'                => ++$process['position'],
                    'is_eliminatory'          => 0,
                    'description'             => null,
                    'exam_date'               => $exam['exam_date'],
                    'test_question_count'     => $exam['test_question_count'],
                    'test_options_count'      => $exam['test_options_count'],
                    'test_penalty'            => $exam['test_penalty'],
                    'test_duration_minutes'   => $exam['test_duration_minutes'],
                    'test_block_distribution' => $exam['test_block_distribution'],
                    'status'                  => 'pending',
                    'is_active'               => 1,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ]);
                $testExamId = (int) $db->insertID();

                $db->table('exam_includes')->insert([
                    'exam_id'          => $testExamId,
                    'included_exam_id' => $exam['id'],
                    'category_id'      => null,
                    'created_at'       => $now,
                ]);

                // La prueba de desarrollo ya no guarda la configuración del test
                $db->table('exams')->where('id', $exam['id'])->update([
                    'test_question_count'     => null,
                    'test_options_count'      => null,
                    'test_penalty'            => null,
                    'test_duration_minutes'   => null,
                    'test_block_distribution' => null,
                ]);
            }

            if ($testExamId !== null) {
                $db->query('UPDATE test_attempts SET exam_id = ? WHERE user_id = ? AND exam_id IS NULL', [$testExamId, $userId]);
            }

            unset($process);
        }

        // Cada prueba guarda solo la configuración de su tipo
        $db->query("UPDATE exams SET test_question_count = NULL, test_options_count = NULL, test_penalty = NULL,
            test_duration_minutes = NULL, test_block_distribution = NULL WHERE type = 'desarrollo'");
        $db->query("UPDATE exams SET topics_per_draw = NULL, topics_to_develop = NULL WHERE type = 'test'");

        // Temas sin prueba → primera prueba del proceso activo de su usuario
        $db->query(
            'UPDATE topics t
             JOIN user_topics ut ON ut.topic_id = t.id
             JOIN processes p ON p.user_id = ut.user_id AND p.is_active = 1
             JOIN exams e ON e.process_id = p.id AND e.position = 1
             SET t.exam_id = e.id
             WHERE t.exam_id IS NULL'
        );
    }

    public function down(): void
    {
        // Migración de datos irreversible: los procesos se eliminan al deshacer CreateProcesses
        // (la FK deja process_id a null) y las pruebas de test creadas al dividir se conservan.
    }
}
