<?php

namespace App\Libraries;

use App\Services\InspiracionServicio;
use CodeIgniter\Database\BaseConnection;

/** Pantallas del resumen mensual o anual. Una pantalla sin datos suficientes no sale. */
class ResumenServicio
{
    public const MODULOS = [
        'journal'       => ['Journal', 'bi-journal-check'],
        'tareas'        => ['Tareas', 'bi-check2-square'],
        'reading'       => ['Lectura', 'bi-book'],
        'gimnasio'      => ['Gimnasio', 'bi-activity'],
        'salud'         => ['Peso y molestias', 'bi-heart-pulse'],
        'comidas'       => ['Comida', 'bi-egg-fried'],
        'hogar'         => ['Hogar', 'bi-house'],
        'recordatorios' => ['Recordatorios', 'bi-calendar-event'],
        'compras'       => ['Compras', 'bi-cart3'],
        'lentillas'     => ['Lentillas', 'bi-eye'],
        'coche'         => ['Coche', 'bi-car-front'],
        'sesiones'      => ['Sesiones', 'bi-camera'],
        'rodajes'       => ['Rodajes', 'bi-film'],
        'silo'          => ['Silo', 'bi-archive'],
        'inspiracion'   => ['Inspiración', 'bi-images'],
        'enlaces'       => ['Enlaces', 'bi-link-45deg'],
        'youtube'       => ['YouTube', 'bi-play-btn'],
        'braintogram'   => ['Braintogram', 'bi-cpu'],
        'buscapp'       => ['Buscapp', 'bi-broadcast'],
        'notas'         => ['Notas', 'bi-sticky'],
        'piezas'        => ['Piezas', 'bi-box'],
    ];

    public const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const MIN_DIAS_JOURNAL  = 5;
    private const MIN_DIAS_COMIDA   = 10;
    private const MIN_DIAS_LECTURA  = 5;
    private const MIN_PESAJES       = 5;
    private const MIN_MOLESTIAS     = 10;
    private const MIN_TAREAS        = 10;
    private const MIN_INSPIRACION   = 12;

    /** Todo lo que lleva fecha y hora propias, para saber a qué horas haces las cosas. */
    private const CON_HORA = [
        'piezas'      => ['piezas_subidas', 'subida_en'],
        'braintogram' => ['braintogram_mensajes', 'fecha_telegram'],
        'hogar'       => ['hogar_tareas_logs', 'completada_at'],
        'notas'       => ['notas', 'created_at'],
        'tareas'      => ['tareas', 'hecha_at'],
        'enlaces'     => ['enlaces_repasos', 'created_at'],
        'rodajes'     => ['rodajes_escenas', 'toma_estado_at'],
        'inspiracion' => ['inspiracion_imagenes', 'created_at'],
    ];

    private BaseConnection $db;
    private bool $anual;
    private string $desde;
    private string $hasta;
    private array $cifras = [];

    public function __construct(private int $anio, private ?int $mes = null, private array $ocultos = [])
    {
        $this->db    = db_connect();
        $this->anual = $mes === null;
        $this->desde = sprintf('%04d-%02d-01', $anio, $mes ?? 1);
        $this->hasta = date('Y-m-d', strtotime($this->desde . ($this->anual ? ' +1 year' : ' +1 month')));
    }

    public function pantallas(): array
    {
        $orden = $this->anual
            ? ['mesAMes', 'journalHoras', 'journalTareas', 'cultura', 'tareas', 'gimnasio', 'salud', 'comida', 'casa', 'sesiones', 'rodajes', 'silo', 'inspiracion', 'enlaces', 'youtube', 'bot', 'piezas', 'desatascado', 'hora']
            : ['journalTareas', 'cultura', 'journalHoras', 'tareas', 'gimnasio', 'salud', 'casa', 'comida', 'silo', 'otrosAnios', 'sesiones', 'rodajes', 'obsesion', 'enlaces', 'inspiracion', 'piezas', 'bot', 'desatascado', 'hora'];

        $salen = [];
        foreach ($orden as $pantalla) {
            if ($p = $this->intentar($pantalla)) {
                $salen[] = $p;
            }
        }
        if ($this->cifras === []) {
            return [];
        }

        $salen[] = $this->cierre();
        if ($this->anual && $this->enCurso()) {
            foreach (['cerca', 'retos', 'porDesbloquear'] as $pantalla) {
                if ($p = $this->intentar($pantalla)) {
                    $salen[] = $p;
                }
            }
        }

        $colores = ['w', 'k', 'y', 'g', 'r'];
        foreach ($salen as $i => &$p) {
            $p['color'] = $colores[$i % count($colores)];
        }

        return $salen;
    }

    public function titulo(): string
    {
        return $this->anual ? (string) $this->anio : self::MESES[$this->mes] . ' de ' . $this->anio;
    }

    public function enCurso(): bool
    {
        $hoy = date('Y-m-d');

        return $hoy >= $this->desde && $hoy < $this->hasta;
    }

    /** Días con algo apuntado de cada mes: [año => [mes => días]]. */
    public static function actividad(): array
    {
        $db     = db_connect();
        $partes = [];
        foreach ([
            ['journal_task_logs', 'log_date'], ['gimnasio_entrenamientos', 'fecha'], ['comida_pesos', 'fecha'],
            ['enlaces_items', 'fecha'], ['hogar_tareas_logs', 'completada_at'], ['piezas_placas', 'impresa_en'],
            ['piezas_subidas', 'subida_en'], ['braintogram_mensajes', 'fecha_telegram'], ['notas', 'created_at'],
            ['tareas', 'hecha_at'], ['rodajes_escenas', 'toma_estado_at'], ['reading_sessions', 'session_date'],
            ['comidas_dias', 'fecha'],
        ] as [$tabla, $campo]) {
            if ($db->tableExists($tabla)) {
                $partes[] = "SELECT DATE($campo) d FROM $tabla WHERE $campo >= '2000-01-01'";
            }
        }
        $meses = [];
        foreach ($partes ? $db->query('SELECT YEAR(d) a, MONTH(d) m, COUNT(DISTINCT d) n FROM (' . implode(' UNION ALL ', $partes) . ') x WHERE d <= CURDATE() GROUP BY YEAR(d), MONTH(d) ORDER BY a DESC, m')->getResultArray() : [] as $f) {
            $meses[(int) $f['a']][(int) $f['m']] = (int) $f['n'];
        }

        return $meses;
    }

    /** Pantallas que aún no salen por falta de datos en los últimos 30 días. */
    public function bloqueadas(): array
    {
        $mes  = date('Y-m-d', strtotime('-30 days'));
        $lista = [
            ['journal', 'En qué se te va el tiempo', 'Usa el botón de empezar y parar del Journal', 'días', self::MIN_DIAS_JOURNAL, 'SELECT COUNT(DISTINCT log_date) FROM journal_task_logs WHERE minutes > 0 AND log_date >= ?'],
            ['salud', 'Tu mapa de molestias', 'Apunta en cada entreno si hubo molestias o no', 'entrenos', self::MIN_MOLESTIAS, "SELECT COUNT(*) FROM gimnasio_entrenamientos WHERE (sin_molestias = 1 OR lesiones <> '') AND fecha >= ?"],
            ['comidas', 'Tu alimento del mes', 'Apunta lo que comes', 'días', self::MIN_DIAS_COMIDA, 'SELECT COUNT(DISTINCT d.id) FROM comidas_dias d JOIN comidas_ingestas i ON i.dia_id = d.id WHERE d.fecha >= ?'],
            ['salud', 'Lo que te vio la báscula', 'Pésate de vez en cuando', 'pesajes', self::MIN_PESAJES, 'SELECT COUNT(*) FROM comida_pesos WHERE fecha >= ?'],
            ['reading', 'Tus días de lectura', 'Apunta cada rato de lectura', 'días', self::MIN_DIAS_LECTURA, 'SELECT COUNT(DISTINCT session_date) FROM reading_sessions WHERE skipped = 0 AND session_date >= ?'],
            ['tareas', 'Todo lo que tachaste', 'Marca las tareas al hacerlas', 'tareas', self::MIN_TAREAS, 'SELECT COUNT(*) FROM tareas WHERE deleted_at IS NULL AND hecha_at >= ?'],
            ['inspiracion', 'El mural del mes', 'Manda imágenes a Inspiración', 'imágenes', self::MIN_INSPIRACION, 'SELECT COUNT(*) FROM inspiracion_imagenes WHERE borrada_at IS NULL AND created_at >= ?'],
        ];
        $faltan = [];
        foreach ($lista as [$mod, $titulo, $como, $unidad, $meta, $sql]) {
            if (! $this->ver($mod)) {
                continue;
            }
            try {
                $n = (int) $this->valor($sql, [$mes]);
            } catch (\Throwable $e) {
                continue;
            }
            if ($n < $meta) {
                $faltan[] = compact('titulo', 'como', 'unidad', 'meta', 'n');
            }
        }
        usort($faltan, static fn ($a, $b) => $b['n'] / $b['meta'] <=> $a['n'] / $a['meta']);

        return $faltan;
    }

    // ---- Pantallas ----

    private function mesAMes(): ?array
    {
        $porMes = [];
        if ($this->ver('journal')) {
            foreach ($this->terminadas() as $t) {
                $m = (int) date('n', strtotime($t['end_time']));
                if (! isset($porMes[$m]) || $t['minutos'] > $porMes[$m][0]) {
                    $porMes[$m] = [$t['minutos'], $t['title']];
                }
            }
        }
        $dias = self::actividad()[$this->anio] ?? [];
        $filas = [];
        foreach ($dias as $m => $n) {
            $filas[] = [ucfirst(mb_substr(self::MESES[$m], 0, 3)), $porMes[$m][1] ?? $this->n($n, 'día', 'días') . ' con algo apuntado'];
        }

        return count($filas) < 2 ? null : ['h' => 'Tu año, mes a mes', 'b' => [['lista', $filas]], 'fin' => 'De cada mes, la tarea terminada que más horas te llevó.'];
    }

    private function journalHoras(): ?array
    {
        if (! $this->ver('journal')) {
            return null;
        }
        $t = $this->fila('SELECT SUM(minutes) m, COUNT(DISTINCT log_date) d FROM journal_task_logs WHERE minutes > 0 AND log_date >= ? AND log_date < ?');
        if ((int) $t['d'] < self::MIN_DIAS_JOURNAL) {
            return null;
        }
        $this->cifra(90, $this->num(round($t['m'] / 60)), 'horas apuntadas');
        $cat = $this->filas('SELECT t.category e, SUM(l.minutes) v FROM journal_task_logs l JOIN tasks t ON t.id = l.task_id WHERE l.minutes > 0 AND l.log_date >= ? AND l.log_date < ? GROUP BY t.category ORDER BY v DESC LIMIT 7');
        $fin = 'Repartidas en ' . $this->n((int) $t['d'], 'día', 'días') . '.';
        if ($this->anual) {
            $m = $this->fila('SELECT MONTH(log_date) mes, SUM(minutes) v FROM journal_task_logs WHERE log_date >= ? AND log_date < ? GROUP BY MONTH(log_date) ORDER BY v DESC LIMIT 1');
            $fin .= ' ' . ucfirst(self::MESES[(int) $m['mes']]) . ' fue el mes más cargado, con ' . $this->horas((int) $m['v']) . '.';
        }

        return ['h' => $this->num(round($t['m'] / 60)) . ' horas apuntadas en el Journal', 'b' => [['barras', array_map(fn ($c) => [$c['e'], (int) $c['v'], $this->horas((int) $c['v'])], $cat)]], 'fin' => $fin];
    }

    private function journalTareas(): ?array
    {
        if (! $this->ver('journal')) {
            return null;
        }
        $hechas = array_values(array_filter($this->terminadas(), static fn ($t) => ! in_array($t['category'], ['Películas', 'Series', 'Videojuegos', 'Lectura'], true)));
        $b      = [];
        if ($hechas) {
            $this->cifra(80, $this->num(count($hechas)), count($hechas) === 1 ? 'tarea terminada' : 'tareas terminadas');
            $top = $hechas;
            usort($top, static fn ($x, $y) => $y['minutos'] <=> $x['minutos']);
            $top = array_slice($top, 0, $this->anual ? 8 : 6);
            $con = array_filter($top, static fn ($t) => $t['minutos'] > 0);
            $b[] = count($con) > 1
                ? ['barras', array_map(fn ($t) => [$t['title'], $t['minutos'], $this->horas($t['minutos'])], $con)]
                : ['lista', array_map(fn ($t) => [(string) (int) date('j', strtotime($t['end_time'])), $t['title'] . ($t['minutos'] ? ' · ' . $this->horas($t['minutos']) : '')], $top)];
        }
        if (! $this->anual) {
            $van = $this->filas("SELECT title, completed, amplitude FROM tasks WHERE updated_at >= ? AND updated_at < ? AND completed > 1 AND completed < amplitude AND (end_time IS NULL OR end_time < '1000-01-01') ORDER BY completed / amplitude DESC LIMIT 4");
            if ($van) {
                $b[] = ['texto', 'Y seguiste avanzando en:'];
                $b[] = ['progreso', array_map(static fn ($t) => [$t['title'], (int) $t['completed'], (int) $t['amplitude'], $t['completed'] . ' de ' . $t['amplitude']], $van)];
            }
        }
        if (! $b) {
            return null;
        }
        $h = match (true) {
            count($hechas) === 0 => 'Lo que has movido en el Journal',
            count($hechas) === 1 => 'Terminaste «' . $hechas[0]['title'] . '»',
            default              => 'Terminaste ' . $this->num(count($hechas)) . ' tareas',
        };

        return ['h' => $h, 'b' => $b, 'fin' => $this->anual ? 'Son las que más horas te llevaron.' : null];
    }

    private function cultura(): ?array
    {
        $b = [];
        $titulares = [];
        if ($this->ver('journal')) {
            foreach (['Películas' => ['película', 'películas'], 'Series' => ['serie', 'series'], 'Videojuegos' => ['juego', 'juegos']] as $cat => [$uno, $varios]) {
                $t = array_column(array_filter($this->terminadas(), static fn ($t) => $t['category'] === $cat), 'title');
                if ($t) {
                    $titulares[] = $this->n(count($t), $uno, $varios);
                    $b[] = ['grupo', $cat, $t];
                }
            }
        }
        if ($this->ver('reading')) {
            $l = array_column($this->filas("SELECT title FROM books WHERE status = 'terminado' AND finished_at >= ? AND finished_at < ? ORDER BY finished_at"), 'title');
            if ($l) {
                $titulares[] = $this->n(count($l), 'libro', 'libros');
                $b[] = ['grupo', 'Libros', $l];
            }
            $d = $this->fila('SELECT COUNT(DISTINCT session_date) d, SUM(minutes) m FROM reading_sessions WHERE skipped = 0 AND session_date >= ? AND session_date < ?');
            if ((int) $d['d'] >= self::MIN_DIAS_LECTURA) {
                $this->cifra(45, $this->num($d['d']), 'días de lectura');
                $b[] = ['texto', 'Apuntaste lectura **' . $d['d'] . ' días**' . ($d['m'] ? ', ' . $this->horas((int) $d['m']) . ' en total.' : '.')];
            }
        }
        if (! $b) {
            return null;
        }
        $total = array_sum(array_map('intval', $titulares));
        if ($total) {
            $this->cifra(60, $this->num($total), $total === 1 ? 'historia terminada' : 'historias terminadas');
        }

        return ['h' => $titulares ? 'Terminaste ' . $this->y($titulares) : 'Tus ratos de lectura', 'b' => $b];
    }

    private function tareas(): ?array
    {
        if (! $this->ver('tareas')) {
            return null;
        }
        $t = $this->filas('SELECT titulo, hecha_at FROM tareas WHERE deleted_at IS NULL AND hecha_at >= ? AND hecha_at < ? ORDER BY hecha_at DESC');
        if ($t) {
            $this->cifra(50, $this->num(count($t)), count($t) === 1 ? 'tarea tachada' : 'tareas tachadas');
        }
        if (count($t) < self::MIN_TAREAS) {
            return null;
        }

        return ['h' => 'Tareas que tachaste de la lista', 'b' => [['numero', $this->num(count($t))], ['lista', array_map(fn ($x) => [$this->dia($x['hecha_at'], true), $x['titulo']], array_slice($t, 0, 6))]], 'fin' => 'Estas son las últimas.'];
    }

    private function gimnasio(): ?array
    {
        if (! $this->ver('gimnasio')) {
            return null;
        }
        $e = $this->filas("SELECT fecha, MAX(tipo_sesion = 'Escalada') pared, MAX(COALESCE(tipo_sesion, '') <> 'Escalada') otro FROM gimnasio_entrenamientos WHERE fecha >= ? AND fecha < ? GROUP BY fecha ORDER BY fecha");
        if (! $e) {
            return null;
        }
        $pared = count(array_filter($e, static fn ($x) => $x['pared']));
        $otro  = count(array_filter($e, static fn ($x) => $x['otro']));
        $this->cifra(85, $this->num(count($e)), count($e) === 1 ? 'día de deporte' : 'días de deporte');

        $partes = [];
        if ($pared) {
            $partes[] = $this->n($pared, 'día', 'días') . ' en la pared';
        }
        if ($otro) {
            $partes[] = ($pared ? $otro : $this->n($otro, 'día', 'días')) . ' en el gimnasio';
        }
        if ($this->anual) {
            $porMes = array_fill(1, 12, 0);
            foreach ($e as $x) {
                $porMes[(int) substr($x['fecha'], 5, 2)]++;
            }
            $b = [['columnas', array_map(null, str_split('EFMAMJJASOND'), array_values($porMes))]];
        } else {
            $marcas = [];
            foreach ($e as $x) {
                $marcas[(int) substr($x['fecha'], 8, 2)] = $x['pared'] ? 'a' : 'b';
            }
            $b = [['calendario', $marcas, (int) date('N', strtotime($this->desde)), (int) date('t', strtotime($this->desde))]];
            if ($pared && $otro) {
                $b[] = ['leyenda', ['Escalada', 'Gimnasio']];
            }
        }
        $s = $this->fila('SELECT SUM(s.series * s.repeticiones * s.peso) kg FROM gimnasio_series s JOIN gimnasio_entrenamiento_ejercicios x ON x.id = s.entrenamiento_ejercicio_id JOIN gimnasio_entrenamientos e ON e.id = x.entrenamiento_id WHERE e.fecha >= ? AND e.fecha < ?');
        $m = $this->fila('SELECT g.nombre, s.peso, e.fecha FROM gimnasio_series s JOIN gimnasio_entrenamiento_ejercicios x ON x.id = s.entrenamiento_ejercicio_id JOIN gimnasio_ejercicios g ON g.id = x.ejercicio_id JOIN gimnasio_entrenamientos e ON e.id = x.entrenamiento_id WHERE e.fecha >= ? AND e.fecha < ? AND s.peso > 0 ORDER BY s.peso DESC LIMIT 1');
        $fin = null;
        if ($m) {
            $kg  = (float) $s['kg'];
            $fin = 'Tu serie más pesada: **' . $this->num($m['peso'], fmod((float) $m['peso'], 1) ? 1 : 0) . ' kg** en ' . mb_strtolower($m['nombre']) . ', el ' . $this->dia($m['fecha']) . '.'
                . ($kg > 0 ? ' Entre todas las series levantaste **' . ($kg >= 1000 ? $this->num($kg / 1000, 1) . ' toneladas' : $this->num($kg) . ' kg') . '**.' : '');
        }

        return ['h' => ucfirst($this->y($partes)), 'b' => $b, 'fin' => $fin];
    }

    private function salud(): ?array
    {
        if (! $this->ver('salud')) {
            return null;
        }
        $p = $this->filas('SELECT fecha, MAX(peso) peso, MAX(masa_muscular_kg) musculo FROM comida_pesos WHERE fecha >= ? AND fecha < ? GROUP BY fecha ORDER BY fecha');
        $b = [];
        $h = null;
        if (count($p) >= self::MIN_PESAJES) {
            [$racha, $inicio] = $this->racha(array_column($p, 'fecha'));
            $h = 'Tu báscula te vio ' . count($p) . ' días';
            $this->cifra(30, $this->num(count($p)), 'días de báscula');
            $b[] = ['puntos', count($p)];
            if ($racha > 2) {
                $b[] = ['texto', 'La racha más larga fue de **' . $racha . ' días seguidos**, desde el ' . $this->dia($inicio) . '.'];
            }
            $pesos = array_filter(array_map('floatval', array_column($p, 'peso')));
            if ($pesos) {
                $b[] = ['texto', 'Tu peso estuvo entre **' . $this->num(min($pesos), 1) . ' y ' . $this->num(max($pesos), 1) . ' kg**.'];
            }
            if ($this->anual) {
                $mm = $this->filas('SELECT MONTH(fecha) m, AVG(masa_muscular_kg) v FROM comida_pesos WHERE masa_muscular_kg > 0 AND fecha >= ? AND fecha < ? GROUP BY MONTH(fecha) ORDER BY m');
                if (count($mm) > 1) {
                    $b[] = ['texto', 'Músculo de media, según la báscula: ' . $this->num($mm[0]['v'], 1) . ' kg en ' . self::MESES[(int) $mm[0]['m']] . ' y **' . $this->num(end($mm)['v'], 1) . ' kg** en ' . self::MESES[(int) end($mm)['m']] . '.'];
                }
            }
        }
        $m = $this->fila("SELECT SUM(sin_molestias = 1) bien, SUM(COALESCE(sin_molestias, 0) = 0 AND lesiones <> '') mal FROM gimnasio_entrenamientos WHERE fecha >= ? AND fecha < ?");
        if ((int) $m['bien'] + (int) $m['mal'] >= self::MIN_MOLESTIAS) {
            $h ??= 'Cómo respondió tu cuerpo';
            $b[] = ['texto', 'En los entrenos dejaste **' . $this->n((int) $m['mal'], 'nota', 'notas') . '** sobre molestias' . ((int) $m['bien'] ? ' y marcaste **' . (int) $m['bien'] . '** sin ninguna.' : '.')];
        }

        return $h ? ['h' => $h, 'b' => $b] : null;
    }

    private function comida(): ?array
    {
        if (! $this->ver('comidas')) {
            return null;
        }
        $dias = (int) $this->valor('SELECT COUNT(DISTINCT d.id) FROM comidas_dias d JOIN comidas_ingestas i ON i.dia_id = d.id WHERE d.fecha >= ? AND d.fecha < ?');
        if ($dias < self::MIN_DIAS_COMIDA) {
            return null;
        }
        $a = $this->filas("SELECT a.nombre, COUNT(*) n, SUM(i.cantidad_gramos) g FROM comidas_ingestas i JOIN comidas_dias d ON d.id = i.dia_id JOIN comidas_alimentos a ON a.id = i.item_id AND i.item_tipo = 'alimento' WHERE d.fecha >= ? AND d.fecha < ? GROUP BY a.id, a.nombre ORDER BY n DESC LIMIT 5");
        if (! $a) {
            return null;
        }
        $this->cifra(35, $this->num($a[0]['n']), 'veces ' . mb_strtolower($a[0]['nombre']));
        $g = (float) $a[0]['g'];

        return [
            'h'   => 'Tu alimento ' . ($this->anual ? 'del año' : 'del mes') . ': ' . mb_strtolower($a[0]['nombre']),
            'b'   => [
                ['numero', $this->num($a[0]['n'])],
                ['texto', 'veces apuntado' . ($g > 0 ? ', **' . ($g >= 1000 ? $this->num($g / 1000, 1) . ' kg' : $this->num($g) . ' g') . '** en total' : '') . '. Le siguen:'],
                ['barras', array_map(fn ($x) => [$x['nombre'], (int) $x['n'], $this->num($x['n'])], array_slice($a, 1))],
            ],
            'fin' => 'Cuenta los ' . $dias . ' días en los que apuntaste lo que comías.',
        ];
    }

    private function casa(): ?array
    {
        $hechos = [];
        $cifras = [];
        if ($this->ver('hogar')) {
            foreach ($this->filas('SELECT DATE(completada_at) f, COUNT(*) n FROM hogar_tareas_logs WHERE completada_at >= ? AND completada_at < ? GROUP BY DATE(completada_at)') as $x) {
                $hechos[] = [$x['f'], 'La casa', $this->n((int) $x['n'], 'tarea marcada', 'tareas marcadas')];
                $cifras['tareas de casa'] = ($cifras['tareas de casa'] ?? 0) + (int) $x['n'];
            }
        }
        if ($this->ver('lentillas')) {
            foreach ($this->filas("SELECT fecha f, GROUP_CONCAT(DISTINCT elemento) e FROM lentillas_sustituciones WHERE elemento LIKE 'lentilla%' AND fecha >= ? AND fecha < ? GROUP BY fecha") as $x) {
                $hechos[] = [$x['f'], 'Lentillas nuevas', 'Cambio hecho'];
                $cifras['cambios de lentillas'] = ($cifras['cambios de lentillas'] ?? 0) + 1;
            }
        }
        if ($this->ver('coche')) {
            foreach ($this->filas('SELECT date f, title FROM car_actions WHERE date >= ? AND date < ?') as $x) {
                $hechos[] = [$x['f'], ucfirst(mb_strtolower($x['title'])), 'Coche'];
                $cifras['cuidados al coche'] = ($cifras['cuidados al coche'] ?? 0) + 1;
            }
        }
        if ($this->ver('compras')) {
            foreach ($this->filas('SELECT DATE(created_at) f, COUNT(*) n FROM compra_comprados WHERE created_at >= ? AND created_at < ? GROUP BY DATE(created_at)') as $x) {
                $hechos[] = [$x['f'], 'Compra hecha', $this->n((int) $x['n'], 'producto', 'productos')];
                $cifras['productos comprados'] = ($cifras['productos comprados'] ?? 0) + (int) $x['n'];
            }
        }
        if ($this->ver('recordatorios')) {
            foreach ($this->filas("SELECT ultima_vez f, titulo FROM recordatorios WHERE COALESCE(categoria, '') <> 'vehiculo' AND COALESCE(elemento, '') NOT LIKE 'lentilla%' AND ultima_vez >= ? AND ultima_vez < ?") as $x) {
                $hechos[] = [$x['f'], $x['titulo'], 'Recordatorio cumplido'];
                $cifras['recordatorios cumplidos'] = ($cifras['recordatorios cumplidos'] ?? 0) + 1;
            }
        }
        if (! $hechos) {
            return null;
        }
        arsort($cifras);
        $cuidados = array_sum(array_diff_key($cifras, ['productos comprados' => 0]));
        if ($cuidados) {
            $this->cifra(55, $this->num($cuidados), $cuidados === 1 ? 'cuidado de casa o rutina' : 'cuidados de casa y rutina');
        }

        if ($this->anual) {
            $top = $this->ver('hogar') ? $this->fila('SELECT t.nombre, COUNT(*) n FROM hogar_tareas_logs l JOIN hogar_tareas t ON t.id = l.tarea_id WHERE l.completada_at >= ? AND l.completada_at < ? GROUP BY t.id, t.nombre ORDER BY n DESC LIMIT 1') : null;

            return ['h' => 'Lo que nadie ve, pero alguien hace', 'b' => [['cifras', array_map(fn ($k, $v) => [$this->num($v), $k], array_keys($cifras), $cifras)]], 'fin' => $top ? 'La tarea de casa que más repetiste: ' . mb_strtolower($top['nombre']) . ', ' . $this->n((int) $top['n'], 'vez', 'veces') . '.' : null];
        }
        usort($hechos, static fn ($a, $b) => $a[0] <=> $b[0]);
        $resto = count($hechos) - 7;

        return ['h' => 'Lo que nadie ve, pero alguien hace', 'b' => [['hojas', array_map(static fn ($x) => [(int) substr($x[0], 8, 2), $x[1], $x[2]], array_slice($hechos, 0, 7))]], 'fin' => $resto > 0 ? 'Y ' . $this->n($resto, 'cosa', 'cosas') . ' más.' : null];
    }

    private function sesiones(): ?array
    {
        if (! $this->ver('sesiones')) {
            return null;
        }
        $s = $this->filas("SELECT titulo, fecha_sesion FROM sesiones WHERE (estado_foto NOT IN ('idea', 'planificacion') OR estado_video NOT IN ('idea', 'planificacion')) AND fecha_sesion >= ? AND fecha_sesion < ? ORDER BY fecha_sesion");
        $e = $this->filas("SELECT s.titulo, h.estado FROM sesion_historial_estados h JOIN sesiones s ON s.id = h.sesion_id JOIN (SELECT MAX(id) id FROM sesion_historial_estados WHERE cambiado_at >= ? AND cambiado_at < ? GROUP BY sesion_id) u ON u.id = h.id WHERE h.estado <> 'idea' ORDER BY h.id");
        $m = (int) $this->valor('SELECT COUNT(*) FROM moodboard_items WHERE creado_at >= ? AND creado_at < ?');
        if (! $s && ! $e) {
            return null;
        }
        $b = [];
        if ($s) {
            $this->cifra(65, $this->num(count($s)), count($s) === 1 ? 'sesión de foto o vídeo' : 'sesiones de foto y vídeo');
            $b[] = ['lista', array_map(fn ($x) => [$this->dia($x['fecha_sesion'], true), $x['titulo']], $s)];
        }
        if ($e) {
            $nombres = ['edicion' => 'en edición', 'subiendo' => 'ya subiendo'];
            $b[] = ['grupo', 'Las que hiciste avanzar', array_map(static fn ($x) => trim($x['titulo']) . ', ' . ($nombres[$x['estado']] ?? $x['estado']), $e)];
        }

        return ['h' => $s ? $this->n(count($s), 'sesión', 'sesiones') . ' con la cámara' : 'Tus sesiones siguieron adelante', 'b' => $b, 'fin' => $m ? 'Guardaste ' . $this->n($m, 'referencia', 'referencias') . ' en tus moodboards.' : null];
    }

    private function rodajes(): ?array
    {
        if (! $this->ver('rodajes')) {
            return null;
        }
        $r = $this->filas("SELECT p.id, p.titulo, SUM(e.toma_estado = 'hecha' AND e.toma_estado_at >= ? AND e.toma_estado_at < ?) hechas, COUNT(*) total FROM rodajes_escenas e JOIN rodajes_proyectos p ON p.id = e.proyecto_id WHERE e.deleted_at IS NULL AND p.deleted_at IS NULL GROUP BY p.id, p.titulo HAVING hechas > 0 ORDER BY hechas DESC");
        $v = (int) $this->valor("SELECT COUNT(*) FROM rodajes_variantes WHERE toma_estado = 'hecha' AND toma_estado_at >= ? AND toma_estado_at < ?");
        $n = array_sum(array_column($r, 'hechas'));
        if (! $n) {
            return null;
        }
        $this->cifra(70, $this->num($n), $n === 1 ? 'escena grabada' : 'escenas grabadas');

        return [
            'h'   => 'Grabaste ' . $this->n($n, 'escena', 'escenas') . ($v ? ' y ' . $this->n($v, 'variante', 'variantes') : ''),
            'b'   => [['texto', 'De «' . $r[0]['titulo'] . '»:'], ['fotogramas', (int) $r[0]['hechas'], (int) $r[0]['total']]],
            'fin' => 'Cada recuadro es una escena del proyecto; los encendidos ya están grabados.',
        ];
    }

    private function silo(): ?array
    {
        if (! $this->ver('silo')) {
            return null;
        }
        $n = $this->fila("SELECT COUNT(DISTINCT p.id) carpetas, COUNT(*) ficheros FROM silo_piezas p JOIN silo_ficheros f ON f.pieza_id = p.id AND f.tipo IN ('foto', 'video') WHERE p.creado_en >= ? AND p.creado_en < ?");
        $c = $this->fila('SELECT COUNT(DISTINCT u.pieza_id) carpetas, SUM(p.tamano_bytes) bytes FROM silo_ubicaciones u JOIN silo_piezas p ON p.id = u.pieza_id WHERE u.copiado_en >= ? AND u.copiado_en < ?');
        $ficheros = (int) $n['ficheros'];
        $copiados = (int) $c['carpetas'] ? (int) $this->valor("SELECT COUNT(*) FROM silo_ficheros f WHERE f.tipo IN ('foto', 'video') AND EXISTS (SELECT 1 FROM silo_ubicaciones u WHERE u.pieza_id = f.pieza_id AND u.copiado_en >= ? AND u.copiado_en < ?)") : 0;
        if (! $ficheros && ! $copiados) {
            return null;
        }
        $b = [];
        if ($ficheros) {
            $this->cifra(95, $this->num($ficheros), 'recuerdos ordenados');
            $b[] = ['numero', $this->num($ficheros)];
            $b[] = ['texto', 'fotos y vídeos entraron en el Silo, en ' . $this->n((int) $n['carpetas'], 'carpeta', 'carpetas') . '.'];
        } else {
            $this->cifra(95, $this->num($copiados), 'recuerdos a salvo');
            $b[] = ['numero', $this->num($copiados)];
            $b[] = ['texto', 'fotos y vídeos con copia nueva.'];
        }
        if ($copiados) {
            $copias = (int) $this->valor('SELECT MAX(copia) FROM silo_ubicaciones WHERE copiado_en >= ? AND copiado_en < ?');
            $b[] = ['discos', $copias];
            $b[] = ['texto', 'Copiaste **' . $this->tamano((float) $c['bytes']) . '** y ahora tienes ' . $copias . ' copias.'];
        }
        $fin = null;
        if ($this->anual) {
            $a   = $this->db->query('SELECT YEAR(fecha) a, COUNT(*) n FROM silo_piezas WHERE fecha IS NOT NULL GROUP BY YEAR(fecha) ORDER BY n DESC LIMIT 1')->getRowArray();
            $fin = $a ? 'Tu año más retratado es ' . $a['a'] . ', con ' . $a['n'] . ' carpetas.' : null;
        }

        return ['h' => $copiados ? 'Pusiste a salvo tus recuerdos' : 'Ordenaste tus recuerdos', 'b' => $b, 'fin' => $fin];
    }

    private function otrosAnios(): ?array
    {
        if (! $this->ver('silo')) {
            return null;
        }
        $filas = $this->db->query("SELECT p.id, YEAR(p.fecha) a, p.nombre_carpeta, (SELECT x.url FROM silo_proxies x WHERE x.pieza_id = p.id ORDER BY x.tipo = 'foto' DESC, x.orden LIMIT 1) url FROM silo_piezas p WHERE MONTH(p.fecha) = ? AND YEAR(p.fecha) < ? ORDER BY p.fecha, p.id", [$this->mes, $this->anio])->getResultArray();
        $anios = [];
        foreach ($filas as $f) {
            $anios[$f['a']][] = $f;
        }
        if (count($anios) < 2) {
            return null;
        }
        $claves = array_keys($anios);
        $quiero = min(6, count($claves));
        $salen  = [];
        for ($i = 0; $i < $quiero; $i++) {
            $a       = $claves[(int) round($i * (count($claves) - 1) / ($quiero - 1))];
            $opcion  = $anios[$a][$this->anio % count($anios[$a])];
            $salen[] = [(string) $a, $this->nombreSilo($opcion['nombre_carpeta']), $opcion['url']];
        }

        return ['h' => 'Otros meses de ' . self::MESES[$this->mes] . ' tuyos', 'b' => [['fotos', $salen]], 'fin' => 'Los tienes todos en el Silo, por si te apetece volver a verlos.'];
    }

    private function inspiracion(): ?array
    {
        if (! $this->ver('inspiracion')) {
            return null;
        }
        $i = $this->filas('SELECT mini FROM inspiracion_imagenes WHERE borrada_at IS NULL AND created_at >= ? AND created_at < ? ORDER BY favorita DESC, id DESC');
        if ($i) {
            $this->cifra(25, $this->num(count($i)), count($i) === 1 ? 'imagen guardada' : 'imágenes guardadas');
        }
        if (count($i) < self::MIN_INSPIRACION) {
            return null;
        }

        return ['h' => count($i) . ' imágenes que te inspiraron', 'b' => [['mural', array_map(static fn ($x) => InspiracionServicio::url($x['mini']), array_slice(array_filter($i, static fn ($x) => $x['mini']), 0, 12))]]];
    }

    private function obsesion(): ?array
    {
        if (! $this->ver('enlaces')) {
            return null;
        }
        $t = $this->fila('SELECT t.nombre, COUNT(DISTINCT i.id) n, (SELECT COUNT(*) FROM enlaces_item_etiquetas y WHERE y.etiqueta_id = t.id) total FROM enlaces_item_etiquetas x JOIN enlaces_items i ON i.id = x.item_id JOIN enlaces_etiquetas t ON t.id = x.etiqueta_id WHERE i.fecha >= ? AND i.fecha < ? GROUP BY t.id, t.nombre HAVING n >= 8 AND n >= total * 0.6 ORDER BY n DESC LIMIT 1');
        if (! $t) {
            return null;
        }
        $e = $this->filas('SELECT i.titulo FROM enlaces_items i JOIN enlaces_item_etiquetas x ON x.item_id = i.id JOIN enlaces_etiquetas t ON t.id = x.etiqueta_id WHERE i.fecha >= ? AND i.fecha < ? AND t.nombre = ' . $this->db->escape($t['nombre']) . ' ORDER BY i.relevancia DESC, i.id DESC LIMIT 4');

        return ['h' => 'Tu obsesión del mes: ' . $t['nombre'], 'b' => [['numero', $this->num($t['n'])], ['texto', 'enlaces guardados sobre lo mismo. Entre ellos:'], ['grupo', null, array_map(static fn ($x) => mb_strimwidth($x['titulo'], 0, 80, '…'), $e)]]];
    }

    private function enlaces(): ?array
    {
        if (! $this->ver('enlaces')) {
            return null;
        }
        $n = (int) $this->valor('SELECT COUNT(*) FROM enlaces_items WHERE fecha >= ? AND fecha < ?');
        $r = (int) $this->valor("SELECT COUNT(DISTINCT item_id) FROM enlaces_repasos WHERE accion IN ('visto', 'fuera') AND created_at >= ? AND created_at < ?");
        if (! $n) {
            return null;
        }
        $this->cifra(75, $this->num($n), $n === 1 ? 'enlace guardado' : 'enlaces guardados');
        $c   = $this->filas('SELECT c.nombre, COUNT(DISTINCT i.id) n FROM enlaces_items i JOIN enlaces_item_categorias x ON x.item_id = i.id JOIN enlaces_categorias c ON c.id = x.categoria_id WHERE i.fecha >= ? AND i.fecha < ? GROUP BY c.id, c.nombre ORDER BY n DESC LIMIT 7');
        $d   = $this->fila('SELECT fecha, COUNT(*) n FROM enlaces_items WHERE fecha >= ? AND fecha < ? GROUP BY fecha ORDER BY n DESC LIMIT 1');
        $fin = (int) $d['n'] > 2 ? 'El ' . $this->dia($d['fecha']) . ' guardaste ' . $d['n'] . ' en un solo día.' : '';
        $fin .= $r ? ' Y repasaste ' . $this->n($r, 'pendiente', 'pendientes') . '.' : '';

        return ['h' => $this->n($n, 'enlace guardado', 'enlaces guardados'), 'b' => [['barras', array_map(fn ($x) => [$x['nombre'], (int) $x['n'], $this->num($x['n'])], $c)]], 'fin' => trim($fin) ?: null];
    }

    private function youtube(): ?array
    {
        if (! $this->ver('youtube') || ! $this->enCurso()) {
            return null;
        }
        $l = $this->db->query('SELECT l.nombre, SUM(v.visto = 1) v, COUNT(*) t FROM youtube_videos v JOIN youtube_listas l ON l.id = v.lista_id GROUP BY l.id, l.nombre HAVING v > 0 ORDER BY v / COUNT(*) DESC, v DESC')->getResultArray();
        $n = array_sum(array_column($l, 'v'));

        return $n ? ['h' => $this->n($n, 'vídeo visto', 'vídeos vistos') . ' de tus listas', 'b' => [['progreso', array_map(static fn ($x) => [$x['nombre'], (int) $x['v'], (int) $x['t'], $x['v'] . ' de ' . $x['t']], $l)]], 'fin' => 'Es el total de siempre: YouTube no guarda qué día ves cada uno.'] : null;
    }

    private function bot(): ?array
    {
        $b      = [];
        $n      = 0;
        $fin    = null;
        $extras = [];
        if ($this->ver('braintogram')) {
            $n = (int) $this->valor("SELECT COUNT(*) FROM braintogram_mensajes WHERE tipo = 'message' AND chat_autorizado = 1 AND fecha_telegram >= ? AND fecha_telegram < ?");
            if ($n) {
                $this->cifra(40, $this->num($n), $n === 1 ? 'mensaje al bot' : 'mensajes al bot');
                $d   = $this->fila("SELECT DATE(fecha_telegram) f, COUNT(*) n FROM braintogram_mensajes WHERE tipo = 'message' AND chat_autorizado = 1 AND fecha_telegram >= ? AND fecha_telegram < ? GROUP BY DATE(fecha_telegram) ORDER BY n DESC LIMIT 1");
                $b[] = ['numero', $this->num($n)];
                $b[] = ['texto', ($n === 1 ? 'mensaje' : 'mensajes') . ' al bot.' . ((int) $d['n'] > 2 ? ' El ' . $this->dia($d['f']) . ' fueron ' . $d['n'] . ', tu récord.' : '')];
            }
        }
        if ($this->ver('notas') && $x = (int) $this->valor('SELECT COUNT(*) FROM notas WHERE created_at >= ? AND created_at < ?')) {
            $this->cifra(38, $this->num($x), $x === 1 ? 'nota al vuelo' : 'notas al vuelo');
            $extras[] = [$this->num($x), $x === 1 ? 'idea en Notas' : 'ideas en Notas'];
        }
        if ($this->ver('inspiracion') && $x = (int) $this->valor('SELECT COUNT(*) FROM inspiracion_imagenes WHERE borrada_at IS NULL AND created_at >= ? AND created_at < ?')) {
            $extras[] = [$this->num($x), $x === 1 ? 'imagen en Inspiración' : 'imágenes en Inspiración'];
        }
        if ($this->ver('buscapp')) {
            $x = $this->fila('SELECT COUNT(*) n, COUNT(DISTINCT DATE(enviado_en)) d FROM buscapp_telegramas WHERE enviado_en >= ? AND enviado_en < ?');
            if ((int) $x['d'] >= 3) {
                $extras[] = [$this->num($x['n']), 'avisos por Buscapp'];
            }
        }
        if ($extras) {
            $b[] = ['cifras', $extras];
        }
        if (! $b) {
            return null;
        }
        $x = (int) $this->valor('SELECT COUNT(*) FROM migrations WHERE time >= UNIX_TIMESTAMP(?) AND time < UNIX_TIMESTAMP(?)');
        if ($x) {
            $fin = 'Y mientras, Trackbitos creció contigo: ' . $this->n($x, 'cambio', 'cambios') . ' en su base de datos.';
        }

        return ['h' => 'Lo que le contaste a Trackbitos', 'b' => $b, 'fin' => $fin];
    }

    private function piezas(): ?array
    {
        if (! $this->ver('piezas')) {
            return null;
        }
        $i = $this->fila('SELECT COUNT(DISTINCT p.id) placas, SUM(v.cantidad) total, SUM(COALESCE(v.fallidas, 0)) mal FROM piezas_placas p LEFT JOIN piezas_placas_versiones v ON v.placa_id = p.id WHERE p.impresa_en >= ? AND p.impresa_en < ?');
        $buenas  = max(0, (int) $i['total'] - (int) $i['mal']);
        $minutos = (int) $this->valor('SELECT SUM(minutos_reales) FROM piezas_placas WHERE impresa_en >= ? AND impresa_en < ?');
        $datos   = [
            [(int) $i['placas'], 'placa impresa', 'placas impresas'],
            [(int) round($minutos / 60), 'hora de máquina', 'horas de máquina'],
            [(int) $this->valor('SELECT COUNT(*) FROM piezas_variantes WHERE borrado_en IS NULL AND creado_en >= ? AND creado_en < ?'), 'pieza nueva', 'piezas nuevas'],
            [$p = (int) $this->valor("SELECT COUNT(*) FROM piezas_pedidos WHERE estado <> 'idea' AND creado_en >= ? AND creado_en < ?"), 'pedido recibido', 'pedidos recibidos'],
            [(int) $this->valor("SELECT COUNT(*) FROM piezas_pedidos WHERE estado = 'completado' AND actualizado_en >= ? AND actualizado_en < ?"), 'pedido terminado', 'pedidos terminados'],
            [(int) $this->valor("SELECT COUNT(*) FROM piezas_salidas WHERE estado = 'confirmada' AND fecha >= ? AND fecha < ?"), 'salida', 'salidas'],
        ];
        $datos = array_values(array_filter($datos, static fn ($d) => $d[0] > 0));
        if (! $datos) {
            return null;
        }
        $b = [];
        if ($buenas) {
            $this->cifra(88, $this->num($buenas), $buenas === 1 ? 'pieza impresa' : 'piezas impresas');
            $b[] = ['numero', $this->num($buenas)];
            if ((int) $i['total'] <= 400) {
                $b[] = ['cuadros', (int) $i['total'], (int) $i['mal']];
            }
        }
        if ($p) {
            $this->cifra(72, $this->num($p), $p === 1 ? 'pedido recibido' : 'pedidos recibidos');
        }
        $b[] = ['cifras', array_map(fn ($d) => [$this->num($d[0]), $d[0] === 1 ? $d[1] : $d[2]], $datos)];

        return ['h' => $buenas ? 'Piezas buenas en el taller' : 'Tu taller 3D', 'b' => $b, 'fin' => $buenas && $i['mal'] > 0 && $i['mal'] <= $i['total'] * 0.05 ? 'De ' . $this->num($i['total']) . ' solo ' . ((int) $i['mal'] === 1 ? 'falló 1' : 'fallaron ' . $this->num($i['mal'])) . '.' : null];
    }

    private function desatascado(): ?array
    {
        $r = "'" . $this->desde . "'";
        $h = "'" . $this->hasta . "'";
        $l = [];
        if ($this->ver('gimnasio')) {
            foreach ($this->db->query("SELECT nombre t, MAX(dias) d FROM (SELECT g.nombre, e.fecha, DATEDIFF(e.fecha, LAG(e.fecha) OVER (PARTITION BY g.id ORDER BY e.fecha)) dias FROM gimnasio_entrenamiento_ejercicios x JOIN gimnasio_ejercicios g ON g.id = x.ejercicio_id JOIN gimnasio_entrenamientos e ON e.id = x.entrenamiento_id) z WHERE fecha >= $r AND fecha < $h AND dias >= 60 GROUP BY nombre ORDER BY d DESC LIMIT 2")->getResultArray() as $x) {
                $l[] = [(int) $x['d'], $x['t'], 'sin hacerlo hasta que volviste'];
            }
        }
        if ($this->ver('piezas')) {
            foreach ($this->db->query("SELECT t, MAX(dias) d FROM (SELECT CONCAT(f.nombre, ' ', v.nombre) t, u.subida_en, DATEDIFF(u.subida_en, LAG(u.subida_en) OVER (PARTITION BY v.id ORDER BY u.subida_en)) dias FROM piezas_subidas u JOIN piezas_sesiones s ON s.id = u.sesion_id JOIN piezas_ramas r ON r.id = s.rama_id JOIN piezas_variantes v ON v.id = r.variante_id JOIN piezas_familias f ON f.id = v.familia_id) z WHERE subida_en >= $r AND subida_en < $h AND dias >= 45 GROUP BY t ORDER BY d DESC LIMIT 2")->getResultArray() as $x) {
                $l[] = [(int) $x['d'], $x['t'], 'la pieza esperaba en Blender'];
            }
        }
        if ($this->ver('journal')) {
            foreach ($this->filas('SELECT title, DATEDIFF(end_time, created_at) d FROM tasks WHERE end_time >= ? AND end_time < ? AND DATEDIFF(end_time, created_at) >= 90 ORDER BY d DESC LIMIT 2') as $x) {
                $l[] = [(int) $x['d'], $x['title'], 'abierta hasta que la terminaste'];
            }
        }
        if ($this->ver('sesiones')) {
            foreach ($this->db->query("SELECT t, MAX(dias) d FROM (SELECT s.titulo t, h.cambiado_at, DATEDIFF(h.cambiado_at, LAG(h.cambiado_at) OVER (PARTITION BY s.id ORDER BY h.cambiado_at)) dias FROM sesion_historial_estados h JOIN sesiones s ON s.id = h.sesion_id) z WHERE cambiado_at >= $r AND cambiado_at < $h AND dias >= 25 GROUP BY t ORDER BY d DESC LIMIT 2")->getResultArray() as $x) {
                $l[] = [(int) $x['d'], $x['t'], 'la sesión volvió a moverse'];
            }
        }
        if (! $l) {
            return null;
        }
        usort($l, static fn ($a, $b) => $b[0] <=> $a[0]);

        return ['h' => 'Lo que desatascaste', 'b' => [['esperas', array_slice($l, 0, 5)]], 'fin' => 'Son los días que llevaban paradas. Ya no.'];
    }

    private function hora(): ?array
    {
        $horas = array_fill(0, 24, 0);
        foreach (self::CON_HORA as $mod => [$tabla, $campo]) {
            if (! $this->ver($mod) || ! $this->db->tableExists($tabla)) {
                continue;
            }
            foreach ($this->filas("SELECT HOUR($campo) h, COUNT(*) n FROM $tabla WHERE $campo >= ? AND $campo < ? GROUP BY HOUR($campo)") as $x) {
                $horas[(int) $x['h']] += (int) $x['n'];
            }
        }
        $total = array_sum($horas);
        if ($total < 30) {
            return null;
        }
        $pico  = array_search(max($horas), $horas, true);
        $noche = array_sum(array_slice($horas, 0, 7));

        return ['h' => 'Tu mejor hora: ' . $this->enHora($pico), 'b' => [['reloj', $horas]], 'fin' => 'De **' . $this->num($total) . '** cosas que guardaste con su hora, **' . $this->num($noche) . '** ' . ($noche === 1 ? 'fue' : 'fueron') . ' entre medianoche y las 7.'];
    }

    private function cierre(): array
    {
        usort($this->cifras, static fn ($a, $b) => $b[0] <=> $a[0]);
        $varias = array_filter($this->cifras, static fn ($x) => $x[1] !== '1');
        $c      = array_map(static fn ($x) => [$x[1], $x[2]], array_slice(count($varias) >= 4 ? $varias : $this->cifras, 0, 8));

        return ['h' => $this->anual ? 'Este ha sido tu ' . $this->anio : ucfirst($this->titulo()), 'b' => [['cifras', $c]], 'imagen' => $c, 'fin' => $this->enCurso() ? 'Y todavía no ha terminado.' : null];
    }

    private function cerca(): ?array
    {
        $l = [];
        if ($this->ver('journal')) {
            foreach ($this->db->query("SELECT title t, completed a, amplitude b FROM tasks WHERE (end_time IS NULL OR end_time < '1000-01-01') AND category <> 'Lectura' AND completed > 1 AND completed < amplitude AND completed >= amplitude * 0.5 ORDER BY completed / amplitude DESC LIMIT 3")->getResultArray() as $x) {
                $l[] = [$x['t'], (int) $x['a'], (int) $x['b']];
            }
        }
        if ($this->ver('gimnasio')) {
            foreach ($this->db->query("SELECT p.nombre t, SUM(b.estado = 'hecho') a, COUNT(*) b FROM gimnasio_plan_bloques b JOIN gimnasio_planes p ON p.id = b.plan_id GROUP BY p.id, p.nombre HAVING a < b AND a >= b * 0.5 ORDER BY a / b DESC LIMIT 2")->getResultArray() as $x) {
                $l[] = [$x['t'], (int) $x['a'], (int) $x['b'], 'bloque', 'bloques'];
            }
        }
        if ($this->ver('reading')) {
            foreach ($this->db->query("SELECT title t, current_page a, total_pages b FROM books WHERE status = 'leyendo' AND current_page < total_pages AND current_page >= total_pages * 0.3 ORDER BY current_page / total_pages DESC LIMIT 2")->getResultArray() as $x) {
                $l[] = [$x['t'], (int) $x['a'], (int) $x['b'], 'página', 'páginas'];
            }
        }
        if (! $l) {
            return null;
        }
        usort($l, static fn ($a, $b) => $b[1] / $b[2] <=> $a[1] / $a[2]);

        return ['h' => 'Lo tienes más cerca de lo que crees', 'b' => [['progreso', array_map(fn ($x) => [$x[0], $x[1], $x[2], ($x[2] - $x[1] === 1 ? 'falta ' : 'faltan ') . $this->n($x[2] - $x[1], $x[3] ?? 'paso', $x[4] ?? 'pasos')], $l)]], 'fin' => 'Ya está todo empezado.'];
    }

    private function retos(): ?array
    {
        $r = [];
        if ($this->ver('gimnasio')) {
            $m = (int) $this->valor("SELECT COUNT(DISTINCT MONTH(fecha)) FROM gimnasio_entrenamientos WHERE tipo_sesion = 'Escalada' AND fecha >= ? AND fecha < ?");
            if ($m) {
                $r[] = ['12', 'Meses escalando', 'En ' . $this->anio . ' van ' . $m];
            }
        }
        if ($this->ver('journal')) {
            $h = (int) $this->valor("SELECT SUM(l.minutes) FROM journal_task_logs l JOIN tasks t ON t.id = l.task_id WHERE t.category = 'Dibujo' AND l.log_date >= ? AND l.log_date < ?") / 60;
            if ($h >= 1) {
                $r[] = [(string) ((int) (floor($h / 50) + 1) * 50) . ' h', 'De dibujo', 'En ' . $this->anio . ' van ' . $this->num($h, 1)];
            }
        }
        if ($this->ver('reading')) {
            $n = (int) $this->db->query("SELECT COUNT(*) n FROM books WHERE status = 'leyendo'")->getRow('n');
            if ($n) {
                $r[] = [(string) min(2, $n), 'Libros acabados', 'De los ' . $n . ' que tienes a medias'];
            }
        }
        if ($this->ver('sesiones')) {
            $n = (int) $this->db->query("SELECT COUNT(*) n FROM sesiones WHERE estado_foto = 'subiendo' OR estado_video = 'subiendo'")->getRow('n');
            if ($n) {
                $r[] = [(string) $n, 'Sesiones subidas', 'Las que siguen en «subiendo»'];
            }
        }
        if ($this->ver('rodajes')) {
            $x = $this->db->query("SELECT p.titulo, COUNT(*) n FROM rodajes_escenas e JOIN rodajes_proyectos p ON p.id = e.proyecto_id WHERE e.deleted_at IS NULL AND p.deleted_at IS NULL AND COALESCE(e.toma_estado, '') <> 'hecha' GROUP BY p.id, p.titulo ORDER BY n DESC LIMIT 1")->getRowArray();
            if ($x) {
                $r[] = [$x['n'], 'Escenas de «' . $x['titulo'] . '»', 'Listas para grabar'];
            }
        }
        if ($this->ver('enlaces')) {
            $n = (int) $this->db->query('SELECT COUNT(*) n FROM enlaces_items i WHERE i.archivado_at IS NULL AND NOT EXISTS (SELECT 1 FROM enlaces_grupo_items g WHERE g.item_id = i.id)')->getRow('n');
            if ($n >= 100) {
                $r[] = [$this->num(round($n / 200) * 100), 'Enlaces agrupados', 'Hoy hay ' . $this->num($n) . ' sin grupo'];
            }
        }

        return $r ? ['h' => 'Retos para ' . ($this->anio + 1), 'b' => [['retos', $r]], 'fin' => count($r) > 3 ? 'Elige tres. Con todos a la vez no cuenta.' : null] : null;
    }

    private function porDesbloquear(): ?array
    {
        $l = $this->bloqueadas();

        return $l ? ['h' => 'Pantallas por desbloquear', 'b' => [['candados', $l]], 'fin' => 'Cuenta lo apuntado en los últimos 30 días.'] : null;
    }

    // ---- Ayudas ----

    private function intentar(string $pantalla): ?array
    {
        try {
            return $this->{$pantalla}();
        } catch (\Throwable $e) {
            log_message('error', 'Resumen, pantalla {p}: {e}', ['p' => $pantalla, 'e' => $e->getMessage()]);

            return null;
        }
    }

    private function ver(string $modulo): bool
    {
        return ! in_array($modulo, $this->ocultos, true);
    }

    private function cifra(int $peso, string $valor, string $texto): void
    {
        $this->cifras[] = [$peso, $valor, $texto];
    }

    private function terminadas(): array
    {
        static $cache = [];

        return $cache[$this->desde . $this->hasta] ??= array_map(
            static fn ($t) => ['minutos' => (int) $t['time_spent']] + $t,
            $this->filas('SELECT id, title, category, end_time, time_spent FROM tasks WHERE end_time >= ? AND end_time < ? ORDER BY end_time')
        );
    }

    private function filas(string $sql, ?array $v = null): array
    {
        return $this->db->query($sql, $v ?? [$this->desde, $this->hasta])->getResultArray();
    }

    private function fila(string $sql, ?array $v = null): ?array
    {
        return $this->db->query($sql, $v ?? [$this->desde, $this->hasta])->getRowArray();
    }

    private function valor(string $sql, ?array $v = null)
    {
        $f = $this->fila($sql, $v);

        return $f ? reset($f) : null;
    }

    /** @return array{int, string} días seguidos y primer día */
    private function racha(array $fechas): array
    {
        $mejor = [0, ''];
        $n     = 0;
        $antes = null;
        foreach ($fechas as $f) {
            if ($antes !== null && date('Y-m-d', strtotime($antes . ' +1 day')) === $f) {
                $n++;
            } else {
                $n      = 1;
                $inicio = $f;
            }
            if ($n > $mejor[0]) {
                $mejor = [$n, $inicio];
            }
            $antes = $f;
        }

        return $mejor;
    }

    private function num($n, int $dec = 0): string
    {
        return number_format((float) $n, $dec, ',', '.');
    }

    private function n(int $n, string $uno, string $varios): string
    {
        return $this->num($n) . ' ' . ($n === 1 ? $uno : $varios);
    }

    private function y(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes ? implode(', ', $partes) . ' y ' . $ultima : (string) $ultima;
    }

    private function horas(int $min): string
    {
        return $min < 60 ? $min . ' min' : $this->num($min / 60, $min < 600 && $min % 60 ? 1 : 0) . ' h';
    }

    private function dia(string $fecha, bool $corto = false): string
    {
        $t   = strtotime($fecha);
        $mes = self::MESES[(int) date('n', $t)];

        return date('j', $t) . ($corto ? ' ' . mb_substr($mes, 0, 3) : ' de ' . $mes);
    }

    private function enHora(int $h): string
    {
        $franja = match (true) {
            $h < 7  => 'de la madrugada',
            $h < 13 => 'de la mañana',
            $h < 21 => 'de la tarde',
            default => 'de la noche',
        };
        if ($h === 0) {
            return 'medianoche';
        }
        $doce = $h > 12 ? $h - 12 : $h;

        return ($doce === 1 ? 'la ' : 'las ') . $doce . ' ' . $franja;
    }

    private function tamano(float $bytes): string
    {
        return $bytes >= 1e12 ? $this->num($bytes / 1e12, 2) . ' TB' : $this->num($bytes / 1e9, $bytes < 1e10 ? 1 : 0) . ' GB';
    }

    /** «260017 20031209 Recuerdos, Mi Primer Coche (Fotos), Multiples, Yo» → «Mi Primer Coche» */
    private function nombreSilo(string $carpeta): string
    {
        $sin    = preg_replace('/^\d+\s+\d{8}\s+/', '', $carpeta);
        $partes = explode(', ', $sin, 3);

        return trim(preg_replace('/\s*\(.*$/', '', $partes[1] ?? $partes[0]));
    }
}
