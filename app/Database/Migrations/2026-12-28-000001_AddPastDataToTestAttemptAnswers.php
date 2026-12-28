<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Cómo era la pregunta cuando se corrigió el test, si después se le ha cambiado la respuesta correcta o el tema.
// null = no ha cambiado desde entonces: vale lo que diga la pregunta. Ver QuestionService::updateQuestions.
class AddPastDataToTestAttemptAnswers extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('test_attempt_answers', [
            // IDs de las opciones correctas entonces, en JSON
            'past_correct_option_ids' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            // Tema que tenía entonces (0 = ninguno)
            'past_topic_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('test_attempt_answers', ['past_correct_option_ids', 'past_topic_id']);
    }
}
