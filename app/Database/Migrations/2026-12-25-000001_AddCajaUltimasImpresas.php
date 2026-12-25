<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Caja «Últimas impresas»: lo que acaba de salir de una placa y todavía no
 * se ha repartido entre su hueco, la caja de pedido y la de pendientes (esta
 * última es la que se llamaba «de impresas»: en la base sigue siendo
 * 'impresas', solo cambia el nombre que se ve).
 *
 * linea_origen_id: de qué línea de placa salieron las piezas que se sacan de
 * esa caja. Sin él, con dos placas a la vez que llevan la misma pieza, no se
 * sabría cuántas quedan de cada una.
 */
class AddCajaUltimasImpresas extends Migration
{
    public function up()
    {
        $this->db->query("ALTER TABLE piezas_stock_movimientos MODIFY caja ENUM('impresas','pedido','ultimas') NULL");
        $this->db->query("ALTER TABLE piezas_salida_lineas MODIFY origen ENUM('impresas','pedido','hueco','ultimas') NOT NULL DEFAULT 'hueco'");

        $this->forge->addColumn('piezas_stock_movimientos', [
            'linea_origen_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'placa_version_id'],
        ]);
        $this->forge->addKey('linea_origen_id');
        $this->forge->addForeignKey('linea_origen_id', 'piezas_placas_versiones', 'id', 'CASCADE', 'SET NULL');
        $this->forge->processIndexes('piezas_stock_movimientos');
    }

    public function down()
    {
        $this->forge->dropForeignKey('piezas_stock_movimientos', 'piezas_stock_movimientos_linea_origen_id_foreign');
        $this->forge->dropColumn('piezas_stock_movimientos', 'linea_origen_id');

        // Lo que quede en la caja nueva vuelve a la de siempre.
        $this->db->query("UPDATE piezas_stock_movimientos SET caja = 'impresas' WHERE caja = 'ultimas'");
        $this->db->query("ALTER TABLE piezas_stock_movimientos MODIFY caja ENUM('impresas','pedido') NULL");
        $this->db->query("UPDATE piezas_salida_lineas SET origen = 'impresas' WHERE origen = 'ultimas'");
        $this->db->query("ALTER TABLE piezas_salida_lineas MODIFY origen ENUM('impresas','pedido','hueco') NOT NULL DEFAULT 'hueco'");
    }
}
