<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Una fila por llamada a la API de Claude, con su coste ya calculado al precio del día. */
class CreateIaGastos extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'uso'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'modelo'     => ['type' => 'VARCHAR', 'constraint' => 80],
            'entrada'    => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'salida'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'coste'      => ['type' => 'DECIMAL', 'constraint' => '12,8', 'default' => 0],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->createTable('ia_gastos', true, ['DEFAULT CHARSET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('ia_gastos', true);
    }
}
