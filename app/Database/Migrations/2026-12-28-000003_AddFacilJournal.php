<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Rayo del Journal: tareas y subtareas de poco esfuerzo, para poder elegirlas primero. */
class AddFacilJournal extends Migration
{
    public function up()
    {
        $campo = ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0];
        $this->forge->addColumn('tasks', ['facil' => $campo + ['after' => 'foco_orden']]);
        $this->forge->addColumn('subtasks', ['facil' => $campo + ['after' => 'is_done']]);
    }

    public function down()
    {
        $this->forge->dropColumn('tasks', 'facil');
        $this->forge->dropColumn('subtasks', 'facil');
    }
}
