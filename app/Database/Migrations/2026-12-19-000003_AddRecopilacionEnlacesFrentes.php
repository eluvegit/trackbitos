<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Frentes de Descubre: además del informe corto (3-5 enlaces), «Todo lo que
 * tienes sobre esto» (recopilación exhaustiva agrupada por subtemas) y un
 * documento escrito por la IA con todo ello. Ambos en JSON, ver
 * App\Services\EnlacesRecopilacion.
 */
class AddRecopilacionEnlacesFrentes extends Migration
{
    public function up()
    {
        $campos = [];
        if (! $this->db->fieldExists('todo', 'enlaces_frentes')) {
            $campos['todo'] = ['type' => 'MEDIUMTEXT', 'null' => true];
        }
        if (! $this->db->fieldExists('documento', 'enlaces_frentes')) {
            $campos['documento'] = ['type' => 'MEDIUMTEXT', 'null' => true];
        }
        if (! $this->db->fieldExists('documento_at', 'enlaces_frentes')) {
            $campos['documento_at'] = ['type' => 'DATETIME', 'null' => true];
        }
        if ($campos) {
            $this->forge->addColumn('enlaces_frentes', $campos);
        }
    }

    public function down()
    {
        foreach (['todo', 'documento', 'documento_at'] as $c) {
            if ($this->db->fieldExists($c, 'enlaces_frentes')) {
                $this->forge->dropColumn('enlaces_frentes', $c);
            }
        }
    }
}
