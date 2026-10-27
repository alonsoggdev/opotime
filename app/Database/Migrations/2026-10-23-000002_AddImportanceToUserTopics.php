<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Importancia opcional que el usuario asigna a cada tema (1 = baja, 2 = media, 3 = alta).
// Ajusta los intervalos del SM-2 y el orden del plan diario. null = sin indicar (se trata como media).
class AddImportanceToUserTopics extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('user_topics', [
            'importance' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'status',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('user_topics', 'importance');
    }
}
