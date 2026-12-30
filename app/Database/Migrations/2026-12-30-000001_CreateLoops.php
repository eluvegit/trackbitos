<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Loops: lo que no se acaba, pero se le dan vueltas. Ni el calor ni el progreso
 * se guardan: salen de la última vuelta (o de la fuente) y del objetivo.
 */
class CreateLoops extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'nombre'         => ['type' => 'VARCHAR', 'constraint' => 150],
            'tipo'           => ['type' => 'ENUM', 'constraint' => ['ciclo', 'pozo', 'practica'], 'default' => 'practica'],
            'modulo'         => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'ritmo_dias'     => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 7],
            'vuelta_minima'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'marcapaginas'   => ['type' => 'TEXT', 'null' => true],
            'fuente'         => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'tareas_journal' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'estado'         => ['type' => 'ENUM', 'constraint' => ['activo', 'pausa', 'retirado'], 'default' => 'activo'],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('estado');
        $this->forge->createTable('loops', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        $this->forge->addField([
            'id'                => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'loop_id'           => ['type' => 'INT', 'unsigned' => true],
            'titulo'            => ['type' => 'VARCHAR', 'constraint' => 200],
            'forma'             => ['type' => 'ENUM', 'constraint' => ['nivel', 'hito'], 'default' => 'hito'],
            'valor_inicial'     => ['type' => 'INT', 'null' => true],
            'valor_meta'        => ['type' => 'INT', 'null' => true],
            // Qué se mide dentro de la fuente: en Lectura, el libro.
            'fuente_id'         => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'fecha_orientativa' => ['type' => 'DATE', 'null' => true],
            'estado'            => ['type' => 'ENUM', 'constraint' => ['cola', 'activo', 'cumplido', 'soltado'], 'default' => 'cola'],
            'orden'             => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'cerrado_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['loop_id', 'estado']);
        $this->forge->addForeignKey('loop_id', 'loops', 'id', '', 'CASCADE');
        $this->forge->createTable('loop_objetivos', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'loop_id'     => ['type' => 'INT', 'unsigned' => true],
            'objetivo_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'fecha'       => ['type' => 'DATETIME'],
            'minutos'     => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
            'avance'      => ['type' => 'INT', 'null' => true],
            'medida'      => ['type' => 'INT', 'null' => true], // nivel de la fuente en ese momento
            'nota'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['loop_id', 'fecha']);
        $this->forge->addForeignKey('loop_id', 'loops', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('objetivo_id', 'loop_objetivos', 'id', '', 'SET NULL');
        $this->forge->createTable('loop_vueltas', true, ['DEFAULT CHARSET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('loop_vueltas', true);
        $this->forge->dropTable('loop_objetivos', true);
        $this->forge->dropTable('loops', true);
    }
}
