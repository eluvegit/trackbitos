<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Loops: «me he puesto» aparte de lo sumado (una tirada de cantidad 0) y loops que leen lo que
 * ya se apunta en otros módulos. «quedan» pasa a ser una meta: lo que queda se calcula.
 */
class ConectarLoops extends Migration
{
    /** Los cinco primeros, por nombre: con qué módulo se conectan. */
    private const FUENTES = [
        'Agrupar enlaces'         => 'agrupados',
        'Subir material atrasado' => 'sesiones',
        'Mejorar piezas'          => 'piezas',
        'Leer'                    => 'lectura',
    ];

    public function up()
    {
        $this->forge->addColumn('loops', [
            'meta'   => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'unidad'],
            'fuente' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true, 'after' => 'meta'],
            // Último valor visto en las fuentes que solo dan un total, sin fechas.
            'medida' => ['type' => 'INT', 'null' => true, 'after' => 'fuente'],
        ]);
        $this->forge->addColumn('loop_tiradas', [
            'origen' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true, 'after' => 'cantidad'], // la fuente, si no la apuntó la persona
        ]);

        $this->db->query('UPDATE loops l SET meta = quedan + (SELECT COALESCE(SUM(t.cantidad), 0) FROM loop_tiradas t WHERE t.loop_id = l.id) WHERE quedan IS NOT NULL');
        foreach (self::FUENTES as $nombre => $fuente) {
            $this->db->table('loops')->where('nombre', $nombre)->update(['fuente' => $fuente]);
        }

        // Dibujar llevaba copiados los días de Journal (los únicos sin hora): ahora se leen de allí.
        $tarea = $this->db->query("SELECT MAX(id) id FROM tasks WHERE title = 'Dibujar en tablet (50h)'")->getRow('id');
        $loop  = $this->db->table('loops')->where(['nombre' => 'Dibujar en tablet', 'unidad' => 'horas'])->get(1)->getRow('id');
        if ($tarea && $loop) {
            $this->db->query("DELETE FROM loop_tiradas WHERE loop_id = ? AND TIME(fecha) = '00:00:00'", [$loop]);
            $this->db->table('loops')->where('id', $loop)->update(['fuente' => 'journal:' . $tarea]);
        }

        $this->forge->dropColumn('loops', 'quedan');
        $this->forge->dropColumn('loop_tiradas', 'restado');
    }

    public function down()
    {
        $this->forge->addColumn('loops', ['quedan' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'unidad']]);
        $this->forge->addColumn('loop_tiradas', ['restado' => ['type' => 'INT', 'unsigned' => true, 'default' => 0]]);
        $this->forge->dropColumn('loops', ['meta', 'fuente', 'medida']);
        $this->forge->dropColumn('loop_tiradas', 'origen');
    }
}
