<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Lo que cuenta de sí mismo cada enlace (autor, título y texto originales,
 * miniatura). La clave es MD5(url) y no el id: así se puede pedir antes de
 * guardar el enlace y llevar de una copia de la base a otra.
 */
class CreateEnlacesInfo extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'huella'     => ['type' => 'CHAR', 'constraint' => 32],
            'servicio'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'web'],
            'estado'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'ok'], // ok | nada | fallo
            'intentos'   => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 0],
            'autor'      => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'titulo'     => ['type' => 'VARCHAR', 'constraint' => 300, 'null' => true],
            'texto'      => ['type' => 'TEXT', 'null' => true],
            'publicado'  => ['type' => 'DATE', 'null' => true],
            'duracion'   => ['type' => 'INT', 'unsigned' => true, 'null' => true], // segundos
            'imagen'     => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true], // en public/enlaces-img
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('huella', true);
        $this->forge->addKey('estado');
        $this->forge->createTable('enlaces_info', true);
    }

    public function down()
    {
        $this->forge->dropTable('enlaces_info', true);
    }
}
