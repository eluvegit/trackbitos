<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Capacidad REAL de cada USB, medida por el agente, 2026-12-12: un
 * «64 GB» de caja deja ~61,9 GB útiles, y el reparto de Nivel 2/3 llenaba
 * hasta la cifra tecleada a mano → no cabía al copiar.
 *   · silo_unidades.capacidad_medida_en — primera versión; el mismo día
 *     pasó a llamarse `vinculada_en` (2026-12-12-000002), cuando el alta de
 *     un USB pasó a ser vincular su disco (`silo --alta`). Este fichero se
 *     queda como se ejecutó en producción.
 */
class AddCapacidadMedidaASiloUnidades extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('capacidad_medida_en', 'silo_unidades') && !$this->db->fieldExists('vinculada_en', 'silo_unidades')) {
            $this->forge->addColumn('silo_unidades', [
                'capacidad_medida_en' => ['type' => 'DATETIME', 'null' => true, 'after' => 'capacidad_bytes'],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('capacidad_medida_en', 'silo_unidades')) {
            $this->forge->dropColumn('silo_unidades', 'capacidad_medida_en');
        }
    }
}
