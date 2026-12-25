<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Notas: cosas apuntadas al vuelo desde el bot de Telegram o la web, sin clasificar. */
class CreateNotas extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'texto'        => ['type' => 'TEXT'],
            'chat_id'      => ['type' => 'BIGINT', 'null' => true],
            'message_id'   => ['type' => 'BIGINT', 'null' => true],
            'task_id'      => ['type' => 'INT', 'null' => true],
            'archivada_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['chat_id', 'message_id']);
        $this->forge->createTable('notas', true, ['DEFAULT CHARSET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('notas', true);
    }
}
