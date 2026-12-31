<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Alta de USB = acto físico (2026-12-12): `silo --alta` con el disco
 * conectado crea la unidad (o vincula una ya existente), mide su capacidad
 * real y le escribe su `.silo_unit.json`.
 *   · silo_unidades.vinculada_en — cuándo se vinculó y midió su disco
 *     físico; `capacidad_bytes` es entonces su capacidad útil (total menos
 *     una reserva), no la cifra de la caja (un «64 GB» deja ~62). NULL =
 *     unidad sin disco: no entra en el reparto de Nivel 2/3 ni en
 *     `silo --copiar`.
 */
class AddCapacidadMedidaASiloUnidades extends Migration
{
    public function up()
    {
        $this->forge->addColumn('silo_unidades', [
            'vinculada_en' => ['type' => 'DATETIME', 'null' => true, 'after' => 'capacidad_bytes'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('silo_unidades', 'vinculada_en');
    }
}
