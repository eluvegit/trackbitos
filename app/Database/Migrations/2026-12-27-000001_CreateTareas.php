<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tareas por niveles. «Hoy» no es un nivel sino una marca (hoy_desde): la tarea
 * conserva su nivel y vuelve a él al quitarla. Cada lista tiene su propio orden.
 */
class CreateTareas extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'titulo'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'notas'      => ['type' => 'TEXT', 'null' => true],
            'nivel'      => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 1],
            'hoy_desde'  => ['type' => 'DATE', 'null' => true],
            'estrella'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'orden'      => ['type' => 'INT', 'default' => 0],
            'orden_hoy'  => ['type' => 'INT', 'default' => 0],
            'hecha_at'   => ['type' => 'DATETIME', 'null' => true],
            'avisar_at'  => ['type' => 'DATETIME', 'null' => true],
            'avisada_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['nivel', 'orden']);
        $this->forge->addKey('avisar_at');
        $this->forge->createTable('tareas', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'tarea_id'   => ['type' => 'INT', 'unsigned' => true],
            'texto'      => ['type' => 'VARCHAR', 'constraint' => 500],
            'orden'      => ['type' => 'INT', 'default' => 0],
            'hecho_at'   => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tarea_id', 'orden']);
        $this->forge->createTable('tareas_pasos', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        $this->forge->addField([
            'nivel'  => ['type' => 'TINYINT', 'unsigned' => true],
            'nombre' => ['type' => 'VARCHAR', 'constraint' => 30],
        ]);
        $this->forge->addKey('nivel', true);
        $this->forge->createTable('tareas_niveles', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        // Móviles y navegadores que han activado las notificaciones
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'endpoint'      => ['type' => 'TEXT'],
            'endpoint_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'p256dh'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'auth'          => ['type' => 'VARCHAR', 'constraint' => 60],
            'dispositivo'   => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('endpoint_hash');
        $this->forge->createTable('push_suscripciones', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        $this->forge->addColumn('notas', ['tarea_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'task_id']]);
    }

    public function down()
    {
        $this->forge->dropColumn('notas', 'tarea_id');
        foreach (['push_suscripciones', 'tareas_niveles', 'tareas_pasos', 'tareas'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
