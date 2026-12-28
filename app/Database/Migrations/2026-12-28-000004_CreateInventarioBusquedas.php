<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Lo que se busca en el TPV de inventario: una fila por búsqueda, sin datos de quién la hace. */
class CreateInventarioBusquedas extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'texto'      => ['type' => 'VARCHAR', 'constraint' => 200],
            // Texto sin tildes ni mayúsculas, para juntar las repetidas
            'clave'      => ['type' => 'VARCHAR', 'constraint' => 200],
            'con_ia'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'resultados' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->createTable('inventario_busquedas', true, ['DEFAULT CHARSET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('inventario_busquedas', true);
    }
}
