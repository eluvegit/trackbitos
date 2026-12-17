<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Una fila por importación real de Telegram en Enlaces. `hasta` es la fecha del
 * último mensaje leído (tuviera enlace o no): dice desde qué día exportar la
 * próxima vez y permite saltarse lo ya importado, aunque luego se borrara.
 */
class CreateEnlacesImportaciones extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'desde'      => ['type' => 'DATETIME', 'null' => true],
            'hasta'      => ['type' => 'DATETIME', 'null' => true],
            'insertados' => ['type' => 'INT', 'default' => 0],
            'duplicados' => ['type' => 'INT', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('hasta');
        $this->forge->createTable('enlaces_importaciones', true);
    }

    public function down()
    {
        $this->forge->dropTable('enlaces_importaciones', true);
    }
}
