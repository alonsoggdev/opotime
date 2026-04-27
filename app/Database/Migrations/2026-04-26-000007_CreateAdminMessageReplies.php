<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAdminMessageReplies extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'message_id' => ['type' => 'INT', 'unsigned' => true],
            'from_admin' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'body'       => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('message_id', 'admin_messages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('admin_message_replies');
    }

    public function down(): void
    {
        $this->forge->dropTable('admin_message_replies');
    }
}
