<?php

namespace App\Commands;

use App\Libraries\LoopsServicio;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Los cinco primeros loops. Repetirlo no duplica: el que ya existe con ese nombre se deja
 * como esté. La tarea se busca por título, porque los id pueden cambiar en producción.
 */
class LoopsCargar extends BaseCommand
{
    protected $group       = 'Loops';
    protected $name        = 'loops:cargar';
    protected $description = 'Carga los cinco loops iniciales (no duplica).';

    public function run(array $params)
    {
        $s     = new LoopsServicio();
        $db    = db_connect();
        $tarea = (int) $db->query("SELECT MAX(id) n FROM tasks WHERE title = 'Dibujar en tablet (50h)'")->getRow('n');
        if (! $tarea) {
            CLI::write('No encuentro la tarea de Journal «Dibujar en tablet (50h)»: Dibujar va sin conectar.', 'red');
        }
        $hechos = (int) $db->query('SELECT SUM(minutes) n FROM journal_task_logs WHERE task_id = ?', [$tarea])->getRow('n');
        $loops  = [
            ['Dibujar en tablet', $tarea ? 'journal:' . $tarea : '', (string) max(0, 50 - $hechos / 60)],
            ['Leer', 'lectura', ''],
            ['Agrupar enlaces', 'agrupados', ''],
            ['Mejorar piezas', 'piezas', ''],
            ['Subir material atrasado', 'sesiones', ''],
        ];

        foreach ($loops as [$nombre, $fuente, $quedan]) {
            if ($db->table('loops')->where('nombre', $nombre)->countAllResults()) {
                CLI::write("$nombre: ya estaba, no lo toco.", 'yellow');
                continue;
            }
            $s->crear($nombre, LoopsServicio::HORAS, $quedan, $fuente);
            CLI::write("$nombre: creado.", 'green');
        }
    }
}
