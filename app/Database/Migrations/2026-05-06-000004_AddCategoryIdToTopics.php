<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCategoryIdToTopics extends Migration
{
    public function up(): void
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');

        // Populate topic_categories from distinct existing category strings
        $rows = $db->query(
            "SELECT DISTINCT category FROM topics WHERE category IS NOT NULL AND category != ''"
        )->getResultArray();

        foreach ($rows as $row) {
            $name = $row['category'];
            $exists = $db->query(
                'SELECT id FROM topic_categories WHERE name = ?',
                [$name]
            )->getRowArray();

            if ($exists === null) {
                $db->query(
                    'INSERT INTO topic_categories (name, created_at, updated_at) VALUES (?, ?, ?)',
                    [$name, $now, $now]
                );
            }
        }

        // Add category_id column (nullable FK)
        $this->forge->addColumn('topics', [
            'category_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'category',
            ],
        ]);

        // Populate category_id from the migrated category strings
        $db->query(
            'UPDATE topics t
             JOIN topic_categories tc ON tc.name = t.category
             SET t.category_id = tc.id
             WHERE t.category IS NOT NULL AND t.category != \'\''
        );

        // Add FK constraint
        $db->query(
            'ALTER TABLE topics
             ADD CONSTRAINT fk_topics_category_id
             FOREIGN KEY (category_id) REFERENCES topic_categories(id)
             ON DELETE SET NULL ON UPDATE CASCADE'
        );
    }

    public function down(): void
    {
        $db = db_connect();
        $db->query('ALTER TABLE topics DROP FOREIGN KEY fk_topics_category_id');
        $this->forge->dropColumn('topics', 'category_id');
    }
}
