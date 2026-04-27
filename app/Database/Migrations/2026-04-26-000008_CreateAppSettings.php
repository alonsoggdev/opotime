<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAppSettings extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'key'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'value'      => ['type' => 'TEXT', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('key', true);
        $this->forge->createTable('app_settings');

        // Seed initial settings
        $this->db->table('app_settings')->insertBatch([
            ['key' => 'beta_end_date',    'value' => '2026-07-01', 'updated_at' => date('Y-m-d H:i:s')],
            ['key' => 'beta_alumni_price','value' => '3.99',       'updated_at' => date('Y-m-d H:i:s')],
        ]);

        // Add beta_alumni plan if it doesn't exist
        $exists = $this->db->table('subscription_plans')->where('name', 'beta_alumni')->countAllResults();
        if (!$exists) {
            $this->db->table('subscription_plans')->insert([
                'name'          => 'beta_alumni',
                'price'         => '3.99',
                'billing_cycle' => 'monthly',
                'is_active'     => 1,
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('app_settings');
        $this->db->table('subscription_plans')->where('name', 'beta_alumni')->delete();
    }
}
