<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Índices para las estadísticas de preguntas y tests (listado del banco y historial)
class AddTestPerformanceIndexes extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE INDEX idx_taa_question_result ON test_attempt_answers (question_id, result)');
        $this->db->query('CREATE INDEX idx_taa_attempt_question ON test_attempt_answers (test_attempt_id, question_id)');
        $this->db->query('CREATE INDEX idx_ta_user_status_created ON test_attempts (user_id, status, created_at)');
    }

    public function down(): void
    {
        $this->db->query('DROP INDEX idx_taa_question_result ON test_attempt_answers');
        $this->db->query('DROP INDEX idx_taa_attempt_question ON test_attempt_answers');
        $this->db->query('DROP INDEX idx_ta_user_status_created ON test_attempts');
    }
}
