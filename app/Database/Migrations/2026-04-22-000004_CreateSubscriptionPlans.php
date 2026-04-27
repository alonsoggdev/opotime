<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSubscriptionPlans extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'name' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
            ],
            'price' => [
                'type' => 'DECIMAL',
                'constraint' => '10,2',
                'default' => '0.00',
            ],
            'billing_cycle' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
            ],
            'is_active' => [
                'type' => 'TINYINT',
                'constraint' => 1,
                'default' => 1,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('subscription_plans');

        $this->db->table('subscription_plans')->insertBatch([
            ['name' => 'beta', 'price' => '0.00', 'billing_cycle' => 'lifetime', 'is_active' => 1],
            ['name' => 'monthly', 'price' => '9.99', 'billing_cycle' => 'monthly', 'is_active' => 1],
            ['name' => 'yearly', 'price' => '99.99', 'billing_cycle' => 'yearly', 'is_active' => 1],
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('subscription_plans', true);
    }
}
