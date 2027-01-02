<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Por qué no se pudo leer un enlace, para separar los rotos de los que solo bloquean. */
class AddMotivoEnlacesInfo extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('motivo', 'enlaces_info')) {
            $this->forge->addColumn('enlaces_info', [
                'motivo' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'after' => 'intentos'],
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('enlaces_info', 'motivo');
    }
}
