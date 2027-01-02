<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Lo que está en un solo disco pero ya se ha mirado y no preocupa (`forja --asumir`): se pinta en azul, no en rojo. */
class ForjaAsumido extends Migration
{
    public function up()
    {
        $this->forge->addColumn('forja_carpetas', [
            'asumido_archivos' => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'after' => 'solo_bytes'],
            'asumido_bytes'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'asumido_archivos'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('forja_carpetas', ['asumido_archivos', 'asumido_bytes']);
    }
}
