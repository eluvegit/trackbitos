<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Loops se queda en el núcleo: nombre, unidad, lo que queda (opcional) y tiradas que suman.
 * Convierte lo que haya antes de quitar objetivos y vueltas. Las horas se guardan en minutos.
 */
class SimplificarLoops extends Migration
{
    private const UNIDADES = ['enlaces' => 'enlaces', 'sesiones' => 'sesiones', 'piezas' => 'piezas', 'journal' => 'horas', 'lectura' => 'páginas'];

    public function up()
    {
        $this->forge->addColumn('loops', [
            'unidad'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'veces', 'after' => 'nombre'],
            'quedan'       => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'unidad'],
            'archivado_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'quedan'],
        ]);
        $this->forge->addField([
            'id'       => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'loop_id'  => ['type' => 'INT', 'unsigned' => true],
            'cantidad' => ['type' => 'INT', 'unsigned' => true],
            // Lo que esta tirada bajó de «quedan», para devolverlo al deshacerla.
            'restado'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'fecha'    => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['loop_id', 'fecha']);
        $this->forge->addForeignKey('loop_id', 'loops', 'id', '', 'CASCADE');
        $this->forge->createTable('loop_tiradas', true, ['DEFAULT CHARSET' => 'utf8mb4']);

        foreach ($this->db->table('loops')->get()->getResultArray() as $l) {
            $this->convertir($l);
        }

        $this->forge->dropTable('loop_vueltas', true);
        $this->forge->dropTable('loop_objetivos', true);
        $this->db->query('ALTER TABLE loops DROP INDEX estado');
        $this->forge->dropColumn('loops', ['tipo', 'modulo', 'ritmo_dias', 'vuelta_minima', 'marcapaginas', 'fuente', 'tareas_journal', 'estado']);
    }

    private function convertir(array $l): void
    {
        $id     = (int) $l['id'];
        $fuente = (string) $l['fuente'];
        $n      = fn (string $sql, array $v = []) => (int) $this->db->query($sql, $v)->getRow('n');
        $o      = $this->db->table('loop_objetivos')->where(['loop_id' => $id, 'estado' => 'activo', 'forma' => 'nivel'])->get(1)->getRowArray();
        $tarea  = array_filter(array_map('intval', explode(',', (string) $l['tareas_journal'])));

        if ($fuente === 'journal') {
            // Cada día apuntado en Journal es una tirada; las vueltas se medían de ahí y contarían doble.
            if ($tarea) {
                $this->db->query('INSERT INTO loop_tiradas (loop_id, cantidad, fecha) SELECT ?, minutes, log_date FROM journal_task_logs WHERE task_id IN ? AND minutes > 0 ORDER BY log_date, id', [$id, $tarea]);
            }
        } else {
            foreach ($this->db->table('loop_vueltas')->where('loop_id', $id)->orderBy('fecha')->get()->getResultArray() as $v) {
                $a = (int) $v['avance'];
                // Con fuente, una vuelta sin avance no hizo nada contable; sin ella, fue una vez.
                $cantidad = match (true) {
                    $fuente === ''        => 1,
                    $fuente === 'lectura' => max(0, $a),
                    default               => max(0, -$a),
                };
                if ($cantidad) {
                    $this->db->table('loop_tiradas')->insert(['loop_id' => $id, 'cantidad' => $cantidad, 'fecha' => $v['fecha']]);
                }
            }
        }

        $quedan = match ($fuente) {
            'enlaces'  => $n('SELECT COUNT(*) n FROM enlaces_items i WHERE i.archivado_at IS NULL AND NOT EXISTS (SELECT 1 FROM enlaces_grupo_items g WHERE g.item_id = i.id)'),
            'sesiones' => $n("SELECT COUNT(*) n FROM sesiones WHERE COALESCE(pausada, 0) = 0 AND (estado_foto = 'subiendo' OR estado_video = 'subiendo')"),
            'piezas'   => $n("SELECT COUNT(*) n FROM piezas_variantes WHERE borrado_en IS NULL AND congelado_en IS NULL AND TRIM(COALESCE(tareas, '')) <> ''"),
            'journal'  => $o ? max(0, (int) $o['valor_meta'] - $n('SELECT COALESCE(SUM(cantidad), 0) n FROM loop_tiradas WHERE loop_id = ?', [$id])) : null,
            'lectura'  => $o && $o['fuente_id'] ? max(0, (int) $o['valor_meta'] - $n('SELECT COALESCE(MAX(current_page), 0) n FROM books WHERE id = ?', [$o['fuente_id']])) : null,
            default    => null,
        };

        $this->db->table('loops')->where('id', $id)->update([
            'unidad'       => self::UNIDADES[$fuente] ?? 'veces',
            'quedan'       => $quedan,
            'archivado_at' => $l['estado'] === 'retirado' ? date('Y-m-d H:i:s') : null,
        ]);
    }

    /** Lo quitado no se puede reconstruir: se borra todo y hay que volver también la migración anterior. */
    public function down()
    {
        $this->forge->dropTable('loop_tiradas', true);
        $this->forge->dropTable('loops', true);
    }
}
