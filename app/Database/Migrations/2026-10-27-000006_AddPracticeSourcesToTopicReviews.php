<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Repasos generados al registrar práctica de casos prácticos o de idiomas
class AddPracticeSourcesToTopicReviews extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('topic_reviews', [
            'source' => [
                'name'       => 'source',
                'type'       => 'ENUM',
                'constraint' => ['self', 'academia', 'test', 'caso_practico', 'idiomas'],
                'default'    => 'self',
                'null'       => false,
            ],
        ]);
    }

    public function down(): void
    {
        $this->db->query("UPDATE topic_reviews SET source = 'self' WHERE source IN ('caso_practico', 'idiomas')");
        $this->forge->modifyColumn('topic_reviews', [
            'source' => [
                'name'       => 'source',
                'type'       => 'ENUM',
                'constraint' => ['self', 'academia', 'test'],
                'default'    => 'self',
                'null'       => false,
            ],
        ]);
    }
}
