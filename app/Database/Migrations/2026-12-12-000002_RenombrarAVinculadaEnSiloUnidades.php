<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Alta de USB = acto físico (2026-12-12): `silo --alta`, con el disco
 * conectado, crea la unidad (o vincula una ya existente), mide su capacidad
 * real y le escribe su `.silo_unit.json`.
 *   · silo_unidades.vinculada_en — cuándo se vinculó y midió su disco
 *     físico; `capacidad_bytes` es entonces su capacidad útil. NULL =
 *     unidad sin disco: no entra en el reparto ni en `silo --copiar`.
 * Renombra `capacidad_medida_en` (000001, ya ejecutada en producción) y
 * conserva sus fechas: un disco medido ya estaba vinculado. Si no existe,
 * la crea.
 */
class RenombrarAVinculadaEnSiloUnidades extends Migration
{
    public function up()
    {
        if ($this->db->fieldExists('vinculada_en', 'silo_unidades')) {
            return;
        }

        if ($this->db->fieldExists('capacidad_medida_en', 'silo_unidades')) {
            $this->forge->modifyColumn('silo_unidades', [
                'capacidad_medida_en' => ['name' => 'vinculada_en', 'type' => 'DATETIME', 'null' => true],
            ]);

            return;
        }

        $this->forge->addColumn('silo_unidades', [
            'vinculada_en' => ['type' => 'DATETIME', 'null' => true, 'after' => 'capacidad_bytes'],
        ]);
    }

    public function down()
    {
        if ($this->db->fieldExists('vinculada_en', 'silo_unidades')) {
            $this->forge->modifyColumn('silo_unidades', [
                'vinculada_en' => ['name' => 'capacidad_medida_en', 'type' => 'DATETIME', 'null' => true],
            ]);
        }
    }
}
