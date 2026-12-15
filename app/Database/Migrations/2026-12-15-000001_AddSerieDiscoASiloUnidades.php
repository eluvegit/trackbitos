<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * `silo_unidades.serie_disco`: nº de serie del USB/disco (del aparato, no
 * del volumen: no cambia al formatear). Lo registra `silo --alta` y sirve
 * para que un disco que ya es de una unidad no se dé de alta como otra
 * (SiloCopiaService::conflictosVinculo()). NULL = no se conoce.
 * `repetida:<serie>` = dos USB distintos traen el mismo nº de fábrica.
 */
class AddSerieDiscoASiloUnidades extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('serie_disco', 'silo_unidades')) {
            $this->forge->addColumn('silo_unidades', [
                'serie_disco' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'vinculada_en'],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('serie_disco', 'silo_unidades')) {
            $this->forge->dropColumn('silo_unidades', 'serie_disco');
        }
    }
}
