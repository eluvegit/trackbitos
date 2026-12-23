<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddIaPiezasVariantes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('piezas_variantes', [
            'ia_descripcion' => ['type' => 'TEXT', 'null' => true],
            'ia_render_id'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('piezas_variantes', ['ia_descripcion', 'ia_render_id']);
    }
}
