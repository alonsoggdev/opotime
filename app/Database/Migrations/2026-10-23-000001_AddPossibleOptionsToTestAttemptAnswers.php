<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Opciones que el usuario marcó como "posibles" (dudas) además de la que contestó
class AddPossibleOptionsToTestAttemptAnswers extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('test_attempt_answers', [
            // IDs en JSON (null = respondida sin dudas o en blanco)
            'possible_option_ids' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'selected_option_ids',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('test_attempt_answers', 'possible_option_ids');
    }
}
