<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Resumen del censo de discos de Forja (brutos). Lo calcula y lo manda
 * forja-agente/forja.py; la lista archivo a archivo se queda en el PC.
 * Cada envío es un censo nuevo que sustituye al anterior cuando llega entero.
 */
class CreateForja extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'        => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'datos'     => ['type' => 'MEDIUMTEXT'], // JSON: discos, etiquetas y parejas original/copia
            'completo'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'creado_en' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('forja_censos', true);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'censo_id'      => ['type' => 'INT', 'unsigned' => true],
            'disco_id'      => ['type' => 'INT', 'unsigned' => true], // el del censo en el PC
            'ruta'          => ['type' => 'VARCHAR', 'constraint' => 1000],
            'archivos'      => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'bytes'         => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'material'      => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0], // bytes de foto, vídeo, audio y catálogos
            'solo_archivos' => ['type' => 'INT', 'unsigned' => true, 'default' => 0], // los que no están en otro aparato
            'solo_bytes'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'otros'         => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''], // otros discos donde se ha visto parte
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['censo_id', 'disco_id']);
        $this->forge->createTable('forja_carpetas', true);
    }

    public function down()
    {
        $this->forge->dropTable('forja_carpetas', true);
        $this->forge->dropTable('forja_censos', true);
    }
}
