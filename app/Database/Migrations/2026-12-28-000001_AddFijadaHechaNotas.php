<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Chincheta (salen arriba mientras no estén archivadas) y hecha (se archiva, pero con su propia pestaña). */
class AddFijadaHechaNotas extends Migration
{
    public function up()
    {
        $this->forge->addColumn('notas', [
            'fijada_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'archivada_at'],
            'hecha_at'  => ['type' => 'DATETIME', 'null' => true, 'after' => 'fijada_at'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('notas', ['fijada_at', 'hecha_at']);
    }
}
