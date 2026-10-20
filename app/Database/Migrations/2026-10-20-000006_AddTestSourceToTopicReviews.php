<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddTestSourceToTopicReviews extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        $this->db->query("DELETE FROM topic_reviews WHERE source = 'test'");

        $this->forge->modifyColumn('topic_reviews', [
            'source' => [
                'name'       => 'source',
                'type'       => 'ENUM',
                'constraint' => ['self', 'academia'],
                'default'    => 'self',
                'null'       => false,
            ],
        ]);
    }
}
