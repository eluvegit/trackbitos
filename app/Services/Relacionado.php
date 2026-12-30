<?php

namespace App\Services;

use App\Libraries\RedEnlaces;
use CodeIgniter\Database\BaseConnection;

class Relacionado
{
    private const TOPE_RAICES = 12;
    private const TOPE_SECCION = 20;
    private const COBERTURA = 0.34;

    private const VACIAS = 'a al algo algun alguna algunas algunos ahora antes aqui asi aun aunque bien cada casi como con cosa cosas cual cuando de del demas desde donde dos e el ella ellos en entre era es esa ese eso esta estan estar estas este esto estos estoy fue ha hacer hacerle hacia haciendo hago han hasta hay he hecho la las le les lo los mas me menos mi mis mismo mucho muy nada necesito ni no nos nota notas o os otra otras otro otros para pero poco poder por porque puede puedo pues que quien quiero se sea ser si sin sobre solo son su sus tal tambien tan tanto te tener tengo ti tiene toda todas todo todos tu tus un una unas uno unos usar va vamos ver vez voy y ya yo buscar mirar pendiente idea ideas tema the and for with from http https www com';

    private const GENERICAS = 'anadir agregar aparece aprender base cambiar comprar conseguir crear dato datos debe deberia dentro ejercicio ejercicios encontrar editar empezar facil faciles forma guardar integrar intentar jugar mejor mejorar mejores nueva nuevo parte poner preparar revisar rutina rutinas sacar terminar trabajar trabajo truco trucos tutorial verificar video videos';

    /** De un apartado solo se sabe el nombre: en vídeos o ejercicios casaría con cualquier cosa. */
    private const FUENTES_CATEGORIA = ['notas', 'journal', 'tareas', 'libros', 'recordatorios'];

    private const CORTAS = ['ia', '3d', 'ai', 'ps'];

    /** Grupos de enlaces de cada categoría del Journal: anexo de docs/enlazador-contexto.md */
    private const GRUPOS = [
        'Series'       => [218],
        'Películas'    => [219, 111],
        'Videojuegos'  => [220],
        'Lectura'      => [182, 127],
        'Cocina'       => [198, 199, 200, 201, 202, 203, 204, 195],
        'Casa'         => [216, 213, 214],
        'Compras'      => [164, 116, 68],
        'Coche'        => [217],
        'Viajes'       => [205, 206, 207, 208, 209, 210],
        'Manualidades' => [211, 212, 213],
        'Dibujo'       => [53, 51, 52, 49, 50, 54, 55],
        'Diseño 3D'    => [1, 3, 5, 7, 8, 9, 11, 21, 24, 25, 31, 34],
        'Fotografía'   => [58, 59, 60, 61, 62, 63, 64, 65],
        'Stock'        => [72, 73, 74, 75, 76, 112],
        'Vídeo'        => [78, 79, 80, 81, 82, 83, 84, 85, 86, 87, 88, 89, 90, 91, 92],
        'Programación' => [143, 150, 148, 149, 147, 151, 153],
        'Gym'          => [184, 185, 186, 187, 188, 189, 190, 191, 192, 193],
        'Inglés'       => [180],
        'Conocimiento' => [181, 140],
    ];

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /** @return array{texto: string, secciones: list<array>}|null null si el elemento ya no existe */
    public function deNota(int $id): ?array
    {
        $n = $this->db->table('notas')->where('id', $id)->get()->getRowArray();
        if (! $n) {
            return null;
        }
        [$titulo, $resto] = array_pad(explode("\n", trim((string) $n['texto']), 2), 2, '');

        return $this->relacionar($titulo, $resto, ['notas:' . $id, 'journal:' . $n['task_id'], 'tareas:' . ($n['tarea_id'] ?? '')]);
    }

    public function deTarea(int $id): ?array
    {
        $t = $this->db->table('tasks')->where('id', $id)->get()->getRowArray();
        if (! $t) {
            return null;
        }
        $subs   = array_column($this->db->table('subtasks')->select('title')->where('task_id', $id)->where('is_done', 0)->get()->getResultArray(), 'title');
        $libros = array_column($this->db->table('books')->select('id')->where('task_id', $id)->get()->getResultArray(), 'id');

        return $this->relacionar(
            (string) $t['title'],
            implode(' ', [strip_tags((string) $t['description']), strip_tags((string) $t['note']), ...$subs]),
            array_merge(['journal:' . $id], array_map(static fn ($l) => 'libros:' . $l, $libros)),
            (string) $t['category']
        );
    }

    public function deCategoria(int $id): ?array
    {
        $c = $this->db->table('categories')->where('id', $id)->get()->getRowArray();
        if (! $c) {
            return null;
        }
        $nombre = (string) $c['name'];
        $r      = $this->relacionar($nombre, '', [], $nombre, true);
        $r['texto'] = $nombre;

        return $r;
    }

    public function deTexto(string $texto): array
    {
        return $this->relacionar($texto, '', []);
    }

    private function relacionar(string $titulo, string $resto, array $fuera, string $categoria = '', bool $soloCategoria = false): array
    {
        $raices = $genericas = [];
        foreach ([[$titulo, 1.0], [$resto, 0.35]] as [$texto, $peso]) {
            foreach ($this->raices($texto) as $r => $generica) {
                if (count($raices) < self::TOPE_RAICES) {
                    $raices[$r] ??= $peso * ($generica ? 0.35 : 1);
                    if ($generica) {
                        $genericas[$r] = true;
                    }
                }
            }
        }

        if (count($genericas) === count($raices) && count($raices) <= 2) {
            $genericas = [];
        }

        $deCategoria = $this->enlacesDeCategoria($categoria);
        $secciones   = $raices ? $this->buscar($raices, $genericas, $fuera, array_flip(array_column($deCategoria, 'id')), $soloCategoria ? $categoria : '') : [];

        if ($soloCategoria) {
            unset($secciones['enlaces']);
        }
        if ($deCategoria && ($soloCategoria || count($secciones['enlaces']['filas'] ?? []) < 3)) {
            $ya    = array_column($secciones['enlaces']['filas'] ?? [], 'id');
            $filas = array_filter($deCategoria, static fn ($e) => ! in_array($e['id'], $ya, true));
            $extra = ['titulo' => 'Enlaces de ' . $categoria, 'icono' => 'bi-link-45deg', 'filas' => array_slice(array_values($filas), 0, self::TOPE_SECCION)];
            $secciones = $soloCategoria ? ['categoria' => $extra] + $secciones : $secciones + ['categoria' => $extra];
        }

        return ['texto' => mb_substr(trim($titulo), 0, 120), 'secciones' => array_values(array_filter($secciones, static fn ($s) => $s['filas'] !== []))];
    }

    private function fuentes(): array
    {
        return [
            'enlaces' => ['Enlaces', 'bi-link-45deg', 'enlaces_items e LEFT JOIN enlaces_fichas f ON f.item_id = e.id LEFT JOIN enlaces_marcas m ON m.item_id = e.id',
                'e.id, e.titulo, e.url, f.sirve_para, f.ensena, f.conceptos', ['titulo' => 3, 'conceptos' => 2.5, 'sirve_para' => 1.2, 'ensena' => 1.2], "e.archivado_at IS NULL AND (m.marca IS NULL OR m.marca != 'no') AND (f.certeza IS NULL OR f.certeza != 'baja')"],
            'notas' => ['Notas', 'bi-sticky', 'notas', 'id, texto, archivada_at, created_at', ['texto' => 3], '1 = 1'],
            'journal' => ['Journal', 'bi-journal-check', 'tasks', 'id, title, category, description, note, end_time', ['title' => 3, 'category' => 1.5, 'description' => 1, 'note' => 1], '1 = 1'],
            'subtareas' => ['Subtareas del Journal', 'bi-list-check', 'subtasks s JOIN tasks t ON t.id = s.task_id', 's.id, s.task_id, s.title, t.title AS tarea', ['title' => 3], 's.is_done = 0'],
            'tareas' => ['Tareas', 'bi-check2-square', 'tareas', 'id, titulo, notas, hecha_at', ['titulo' => 3, 'notas' => 1.2], 'deleted_at IS NULL'],
            'ejercicios' => ['Ejercicios', 'bi-activity', 'gimnasio_ejercicios', 'id, nombre, grupo_muscular', ['nombre' => 3, 'grupo_muscular' => 2.5], '1 = 1'],
            'youtube' => ['Vídeos', 'bi-play-btn', 'youtube_videos', 'id, titulo, url, visto', ['titulo' => 3], "url LIKE 'http%'"],
            'libros' => ['Libros', 'bi-book', 'books', 'id, title, author', ['title' => 3, 'author' => 2], '1 = 1'],
            'recetas' => ['Recetas', 'bi-egg-fried', 'comidas_recetas', 'id, nombre, descripcion', ['nombre' => 3, 'descripcion' => 1.2], '1 = 1'],
            'recordatorios' => ['Recordatorios', 'bi-calendar-event', 'recordatorios', 'id, titulo, notas, fecha_evento', ['titulo' => 3, 'notas' => 1.2], '1 = 1'],
            'escenas' => ['Escenas de rodaje', 'bi-film', 'rodajes_escenas', 'id, proyecto_id, escena_bloque, escena_descripcion', ['escena_bloque' => 3, 'escena_descripcion' => 1.5], 'deleted_at IS NULL'],
        ];
    }

    private function buscar(array $raices, array $genericas, array $fuera, array $afines, string $sinCategoria): array
    {
        $patrones = [];
        foreach ($raices as $r => $_) {
            $r = (string) $r;
            $patrones[$r] = '/(?<![a-z0-9])' . preg_quote($r, '/') . (mb_strlen($r) <= 3 ? 's?' : '[a-z]{0,5}') . '(?![a-z0-9])/';
        }

        $total = 0;
        $veces = array_fill_keys(array_keys($raices), 0);
        $hallados = [];
        $fuentes = $this->fuentes();
        if ($sinCategoria !== '') {
            $fuentes = array_intersect_key($fuentes, array_flip(self::FUENTES_CATEGORIA));
        }
        foreach ($fuentes as $clave => [, , $tabla, $columnas, $campos, $filtro]) {
            try {
                $total += (int) $this->db->query("SELECT COUNT(*) AS n FROM $tabla WHERE $filtro")->getRow()->n;
                $alias  = [];
                foreach (explode(',', $columnas) as $c) {
                    $c = trim($c);
                    $alias[str_contains($c, ' AS ') ? explode(' AS ', $c)[1] : (explode('.', $c)[1] ?? $c)] = explode(' AS ', $c)[0];
                }
                $likes = [];
                foreach ($raices as $r => $_) {
                    foreach ($campos as $campo => $__) {
                        $likes[] = $alias[$campo] . ' LIKE ' . $this->db->escape('%' . $this->db->escapeLikeString((string) $r) . '%') . " ESCAPE '!'";
                    }
                }
                $filas = $this->db->query("SELECT $columnas FROM $tabla WHERE $filtro AND (" . implode(' OR ', $likes) . ')')->getResultArray();
            } catch (\Throwable $e) {
                log_message('error', 'Relacionado, {f}: {e}', ['f' => $clave, 'e' => $e->getMessage()]);
                continue;
            }
            foreach ($filas as $fila) {
                $pesos = [];
                foreach ($campos as $campo => $peso) {
                    $texto = self::llano((string) $fila[$campo]);
                    foreach ($patrones as $r => $patron) {
                        if (($pesos[$r] ?? 0) < $peso && preg_match($patron, $texto)) {
                            $pesos[$r] = $peso;
                        }
                    }
                }
                if (! $pesos) {
                    continue;
                }
                foreach ($pesos as $r => $_) {
                    $veces[$r]++;
                }
                if (in_array($clave . ':' . $fila['id'], $fuera, true)
                    || ($clave === 'subtareas' && in_array('journal:' . $fila['task_id'], $fuera, true))
                    || ($clave === 'journal' && $sinCategoria !== '' && $fila['category'] === $sinCategoria)) {
                    continue;
                }
                $hallados[$clave][] = [$fila, $pesos];
            }
        }

        $valor = [];
        foreach ($raices as $r => $peso) {
            if ($veces[$r] > 0) {
                $valor[$r] = $peso * log(1 + $total / $veces[$r]);
            }
        }
        if (! $valor) {
            return [];
        }
        arsort($valor);
        $maximo = array_sum(array_slice($valor, 0, 4, true));

        $mejor = 0.0;
        foreach ($hallados as $clave => $lista) {
            foreach ($lista as $i => [$fila, $pesos]) {
                $puntos = 0.0;
                $cubre  = 0.0;
                foreach ($pesos as $r => $peso) {
                    $puntos += $valor[$r] * $peso;
                    $cubre  += $valor[$r];
                }
                if (! array_diff_key($pesos, $genericas) || $cubre < self::COBERTURA * $maximo || max($pesos) < 1.5) {
                    unset($hallados[$clave][$i]);
                    continue;
                }
                if (! empty($fila['archivada_at']) || ! empty($fila['hecha_at']) || ! empty($fila['visto']) || $this->terminada($fila)) {
                    $puntos *= 0.7;
                }
                $mejor = max($mejor, $puntos);
                $hallados[$clave][$i][2] = $puntos * ($clave === 'enlaces' && isset($afines[$fila['id']]) ? 1.25 : 1);
            }
        }

        $secciones = $orden = [];
        foreach ($hallados as $clave => $lista) {
            $lista = array_filter($lista, static fn ($h) => $h[2] >= $mejor * 0.4);
            usort($lista, static fn ($a, $b) => $b[2] <=> $a[2] ?: $b[0]['id'] <=> $a[0]['id']);
            if (! $lista) {
                continue;
            }
            $orden[$clave]     = $lista[0][2];
            [$titulo, $icono]  = $fuentes[$clave];
            $filas             = [];
            foreach ($lista as [$fila]) {
                $filas[$clave === 'youtube' ? self::llano($fila['titulo']) : $fila['id']] ??= $fila;
            }
            $filas             = array_slice(array_values($filas), 0, self::TOPE_SECCION);
            $secciones[$clave] = ['titulo' => $titulo, 'icono' => $icono, 'filas' => $this->vestir($clave, $filas)];
        }
        arsort($orden);

        return array_replace(array_flip(array_keys($orden)), $secciones);
    }

    private function vestir(string $clave, array $filas): array
    {
        $ultima = [];
        if ($clave === 'ejercicios') {
            $ultima = array_column($this->db->table('gimnasio_entrenamiento_ejercicios x')->select('x.ejercicio_id, MAX(g.fecha) AS fecha')
                ->join('gimnasio_entrenamientos g', 'g.id = x.entrenamiento_id')->whereIn('x.ejercicio_id', array_column($filas, 'id'))
                ->groupBy('x.ejercicio_id')->get()->getResultArray(), 'fecha', 'ejercicio_id');
        }
        $dia = static fn (?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '';

        return array_map(function (array $f) use ($clave, $ultima, $dia): array {
            [$titulo, $sub, $url] = match ($clave) {
                'enlaces'       => $this->enlace($f),
                'notas'         => [strtok(trim($f['texto']), "\n"), $dia($f['created_at']) . ($f['archivada_at'] ? ' · Archivada' : ''), site_url('notas/' . $f['id'])],
                'journal'       => [$f['title'], $f['category'] . ($this->terminada($f) ? ' · Terminada' : ''), site_url('journal/edit/' . $f['id'])],
                'subtareas'     => [$f['title'], 'En «' . $f['tarea'] . '»', site_url('journal/edit/' . $f['task_id'])],
                'tareas'        => [$f['titulo'], $f['hecha_at'] ? 'Hecha' : '', site_url('tareas/' . $f['id'])],
                'ejercicios'    => [$f['nombre'], ucfirst($f['grupo_muscular']) . (isset($ultima[$f['id']]) ? ' · última vez ' . $dia($ultima[$f['id']]) : ' · sin registrar'), site_url('gimnasio/ejercicios/estadisticas/' . $f['id'])],
                'youtube'       => [$f['titulo'], $f['visto'] ? 'Visto' : '', $f['url']],
                'libros'        => [$f['title'], (string) $f['author'], site_url('reading/libro/' . $f['id'])],
                'recetas'       => [$f['nombre'], '', site_url('comidas/recetas/edit/' . $f['id'])],
                'recordatorios' => [$f['titulo'], $dia($f['fecha_evento']), site_url('recordatorios/editar/' . $f['id'])],
                'escenas'       => [$f['escena_bloque'] ?: mb_strimwidth((string) $f['escena_descripcion'], 0, 90, '…'), '', site_url('rodajes/' . $f['proyecto_id'] . '/escenas/edit/' . $f['id'])],
            };

            return ['id' => $f['id'], 'titulo' => $titulo, 'sub' => $sub, 'url' => $url, 'externo' => in_array($clave, ['enlaces', 'youtube'], true)];
        }, $filas);
    }

    private function enlace(array $f): array
    {
        helper('enlaces_red');

        return [$f['titulo'], (string) ($f['sirve_para'] ?: $f['ensena']), red_url($f)];
    }

    private function enlacesDeCategoria(string $categoria): array
    {
        $ids = self::GRUPOS[$categoria] ?? [];
        if (! $ids || ! (new RedEnlaces())->lista()) {
            return [];
        }
        $porGrupo = [];
        foreach ($this->db->table('enlaces_grupo_items gi')->select('gi.grupo_id, e.id, e.titulo, e.url, f.sirve_para, f.ensena')
            ->join('enlaces_items e', 'e.id = gi.item_id')->join('enlaces_fichas f', 'f.item_id = e.id', 'left')->join('enlaces_marcas m', 'm.item_id = e.id', 'left')
            ->whereIn('gi.grupo_id', $ids)->where('e.archivado_at', null)->where('e.visto', 0)->like('e.url', 'http', 'after')
            ->where("(m.marca IS NULL OR m.marca != 'no')", null, false)->where("(f.certeza IS NULL OR f.certeza != 'baja')", null, false)
            ->orderBy('e.relevancia', 'DESC')->orderBy('e.id', 'DESC')->get()->getResultArray() as $e) {
            $porGrupo[$e['grupo_id']][] = $e;
        }
        $sal = [];
        for ($i = 0; $porGrupo; $i++) {
            foreach ($porGrupo as $g => $lista) {
                if (! isset($lista[$i])) {
                    unset($porGrupo[$g]);
                    continue;
                }
                [$titulo, $sub, $url] = $this->enlace($lista[$i]);
                $sal[$lista[$i]['id']] ??= ['id' => $lista[$i]['id'], 'titulo' => $titulo, 'sub' => $sub, 'url' => $url, 'externo' => true];
            }
        }

        return array_values($sal);
    }

    private function terminada(array $f): bool
    {
        return ! empty($f['end_time']) && ! str_starts_with($f['end_time'], '0000');
    }

    private static function llano(string $s): string
    {
        return strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ç' => 'c']);
    }

    /** @return array<string, bool> raíz => si es una palabra genérica */
    private function raices(string $texto): array
    {
        static $vacias = null;
        $vacias ??= array_flip(explode(' ', self::VACIAS));
        static $genericas = null;
        $genericas ??= array_flip(explode(' ', self::GENERICAS));
        $texto = preg_replace('~https?://\S+~i', ' ', self::llano($texto)) ?? '';
        $sal   = [];
        foreach (preg_split('/[^a-z0-9]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $largo = strlen($p);
            if (isset($vacias[$p]) || ctype_digit($p) || ($largo < 3 && ! in_array($p, self::CORTAS, true))) {
                continue;
            }
            $raiz = $largo > 6 ? substr($p, 0, $largo - ($largo > 8 ? 3 : 2)) : ($largo > 4 ? preg_replace('/s$/', '', $p) : $p);
            $sal[$raiz] ??= isset($genericas[$p]);
        }

        return $sal;
    }
}
