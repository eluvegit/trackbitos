<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Lo que hay que saber de un ID de Silo cuando NO tiene carpeta en el
 * catálogo: reservado desde /silo/nueva (todavía no copiado al Maestro) o
 * de baja (la sesión se borró), con el motivo que apunte el usuario. Los
 * huecos no se guardan: se calculan (SiloIdService::huecos()).
 */
class CreateSiloIds extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'id_negocio'     => ['type' => 'VARCHAR', 'constraint' => 20],
            'estado'         => ['type' => 'VARCHAR', 'constraint' => 20], // reservado | baja
            'nombre'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'datos'          => ['type' => 'TEXT', 'null' => true], // JSON del formulario, para corregir la reserva
            'copias'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true], // USB donde estaba al borrarla
            'motivo'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'baja_en'        => ['type' => 'DATETIME', 'null' => true],
            'creado_en'      => ['type' => 'DATETIME', 'null' => true],
            'actualizado_en' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('id_negocio');
        $this->forge->createTable('silo_ids', true);
    }

    public function down()
    {
        $this->forge->dropTable('silo_ids', true);
    }
}
