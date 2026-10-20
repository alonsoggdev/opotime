<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSourceToTopicReviews extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('topic_reviews', [
            'source' => [
                'type'       => 'ENUM',
                'constraint' => ['self', 'academia'],
                'default'    => 'self',
                'null'       => false,
                'after'      => 'performance_score',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('topic_reviews', 'source');
    }
}
