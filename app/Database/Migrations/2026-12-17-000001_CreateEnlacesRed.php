<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Descubre (`enlaces/descubre`): la red de conocimiento sobre Enlaces. Es un
 * añadido: no toca `enlaces_items` ni el listado, solo cuelga tablas propias.
 *
 * - enlaces_fichas        qué enseña / para qué sirve cada enlace (IA)
 * - enlaces_temas         primer nivel (~20)
 * - enlaces_grupos        grupos por propósito dentro de un tema
 * - enlaces_grupo_items   enlaces de cada grupo (N:M; `empieza` = por dónde empezar)
 * - enlaces_cruces        ideas que juntan dos grupos de temas distintos
 * - enlaces_frentes       lo que se lleva entre manos, propuestas y consultas,
 *                         con su informe (JSON)
 * - enlaces_marcas        me sirvió / ya lo sé / no me vale
 * - enlaces_red_ajustes   clave/valor (el perfil que lee la IA)
 *
 * Los datos iniciales se cargan con `php spark enlaces:red-importar`.
 */
class CreateEnlacesRed extends Migration
{
    private const TABLAS = [
        'enlaces_fichas', 'enlaces_temas', 'enlaces_grupos', 'enlaces_grupo_items',
        'enlaces_cruces', 'enlaces_frentes', 'enlaces_marcas', 'enlaces_red_ajustes',
    ];

    public function up()
    {
        $id     = ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true];
        $fk     = ['type' => 'INT', 'unsigned' => true];
        $fecha  = ['type' => 'DATETIME', 'null' => true];
        $texto  = ['type' => 'TEXT', 'null' => true];
        $motor  = ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci'];

        $this->forge->addField([
            'item_id'    => $fk,
            'ensena'     => $texto,
            'sirve_para' => $texto,
            'conceptos'  => $texto, // separados por coma
            'tipo'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => ''],
            'nivel'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => ''],
            'certeza'    => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => ''],
            'created_at' => $fecha,
        ]);
        $this->forge->addKey('item_id', true);
        $this->forge->addKey('tipo');
        $this->forge->createTable('enlaces_fichas', true, $motor);

        $this->forge->addField([
            'id'       => $id,
            'clave'    => ['type' => 'VARCHAR', 'constraint' => 60],
            'nombre'   => ['type' => 'VARCHAR', 'constraint' => 120],
            'que_entra' => $texto,
            'orden'    => ['type' => 'INT', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('clave');
        $this->forge->createTable('enlaces_temas', true, $motor);

        $this->forge->addField([
            'id'         => $id,
            'tema_id'    => $fk,
            'nombre'     => ['type' => 'VARCHAR', 'constraint' => 160],
            'para_que'   => $texto,
            'abierto_at' => $fecha, // última vez que se entró: «¿sabías que tienes esto?» saca los no vistos
            'orden'      => ['type' => 'INT', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('tema_id');
        $this->forge->createTable('enlaces_grupos', true, $motor);

        $this->forge->addField([
            'grupo_id' => $fk,
            'item_id'  => $fk,
            'empieza'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'orden'    => ['type' => 'INT', 'default' => 0],
        ]);
        $this->forge->addKey(['grupo_id', 'item_id'], true);
        $this->forge->addKey('item_id');
        $this->forge->createTable('enlaces_grupo_items', true, $motor);

        $this->forge->addField([
            'id'       => $id,
            'grupo_a'  => $fk,
            'grupo_b'  => $fk,
            'idea'     => $texto,
            'sorpresa' => ['type' => 'TINYINT', 'default' => 1],
            // '' | guardado | descartado
            'estado'   => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => ''],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('grupo_a');
        $this->forge->addKey('grupo_b');
        $this->forge->createTable('enlaces_cruces', true, $motor);

        $this->forge->addField([
            'id'          => $id,
            'titulo'      => ['type' => 'VARCHAR', 'constraint' => 200],
            'descripcion' => $texto,
            // activo | pausado | propuesto | consulta | descartado
            'estado'      => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'consulta'],
            'propuesta'   => $texto, // JSON: gancho, experimento, enlaces, buscar, origen
            'informe'     => ['type' => 'MEDIUMTEXT', 'null' => true], // JSON, ver RedEnlaces::informe()
            'informe_at'  => $fecha,
            'orden'       => ['type' => 'INT', 'default' => 0],
            'created_at'  => $fecha,
            'updated_at'  => $fecha,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('estado');
        $this->forge->createTable('enlaces_frentes', true, $motor);

        $this->forge->addField([
            'item_id'    => $fk,
            // sirvio | sabido | no
            'marca'      => ['type' => 'VARCHAR', 'constraint' => 10],
            'updated_at' => $fecha,
        ]);
        $this->forge->addKey('item_id', true);
        $this->forge->createTable('enlaces_marcas', true, $motor);

        $this->forge->addField([
            'clave' => ['type' => 'VARCHAR', 'constraint' => 40],
            'valor' => $texto,
        ]);
        $this->forge->addKey('clave', true);
        $this->forge->createTable('enlaces_red_ajustes', true, $motor);
    }

    public function down()
    {
        foreach (self::TABLAS as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
