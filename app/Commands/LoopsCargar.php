<?php

namespace App\Commands;

use App\Libraries\LoopsServicio;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Los cinco primeros loops con su objetivo. Repetirlo no duplica: el que ya existe
 * con ese nombre se deja como esté. Las tareas y el libro se buscan por título,
 * porque los id pueden no ser los mismos en producción.
 */
class LoopsCargar extends BaseCommand
{
    protected $group       = 'Loops';
    protected $name        = 'loops:cargar';
    protected $description = 'Carga los cinco loops iniciales con su objetivo (no duplica).';

    public function run(array $params)
    {
        $s  = new LoopsServicio();
        $db = db_connect();

        $loops = [
            ['Agrupar enlaces', ['tipo' => 'pozo', 'fuente' => 'enlaces', 'vuelta_minima' => '15 enlaces'], [], ['titulo' => 'Bajar a 300 sin grupo', 'valor_meta' => 300]],
            ['Subir material atrasado', ['tipo' => 'pozo', 'fuente' => 'sesiones', 'vuelta_minima' => 'Un lote'],
                ['Subir videos 2023 a gettyimages', 'Subir año 2024', 'Subir año 2025', 'Subir sesiones 2025'], ['titulo' => 'Ninguna sesión en «subiendo»', 'valor_meta' => 0]],
            ['Mejorar piezas', ['tipo' => 'pozo', 'fuente' => 'piezas', 'vuelta_minima' => 'Una pieza'], [], ['titulo' => 'Bajar a 10 con arreglo pendiente', 'valor_meta' => 10]],
            ['Dibujar en tablet', ['tipo' => 'practica', 'fuente' => 'journal', 'vuelta_minima' => '30 minutos'],
                ['Dibujar en tablet (50h)'], ['titulo' => 'Llegar a 50 horas', 'valor_inicial' => 0, 'valor_meta' => 50]],
            ['Leer', ['tipo' => 'practica', 'fuente' => 'lectura', 'vuelta_minima' => '20 páginas'], [], ['libro' => 'Las reglas de la fotografía', 'valor_inicial' => 0]],
        ];

        foreach ($loops as [$nombre, $datos, $tareas, $objetivo]) {
            if ($db->table('loops')->where('nombre', $nombre)->countAllResults()) {
                CLI::write("$nombre: ya estaba, no lo toco.", 'yellow');
                continue;
            }
            $ids = [];
            foreach ($tareas as $t) {
                $id = $db->table('tasks')->select('id')->where('TRIM(title)', $t)->get(1)->getRow('id');
                $id ? $ids[] = $id : CLI::write("  No encuentro la tarea de Journal «{$t}».", 'red');
            }
            if (isset($objetivo['libro'])) {
                $objetivo['fuente_id'] = $db->table('books')->select('id')->where('title', $objetivo['libro'])->get(1)->getRow('id');
                if (! $objetivo['fuente_id']) {
                    CLI::write("  No encuentro el libro «{$objetivo['libro']}»: va sin objetivo.", 'red');
                    $objetivo = null;
                }
            }
            $id = $s->crear($nombre, $datos + ['tareas_journal' => $ids]);
            if ($objetivo) {
                $s->crearObjetivo($id, $objetivo);
            }
            CLI::write("$nombre: creado" . ($s->uno($id)['estado'] === 'activo' ? '.' : ' en pausa (ya tienes ' . LoopsServicio::MAX_ACTIVOS . ' activos).'), 'green');
        }
    }
}
