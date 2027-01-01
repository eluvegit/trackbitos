<?php

namespace App\Libraries;

use InvalidArgumentException;

/**
 * Loops: engranajes que avanzan a tiradas. Dos cosas distintas: «me he puesto» (una tirada
 * de cantidad 0) y lo que se ha sumado. Lo hecho solo sube y los hitos salen de lo sumado.
 *
 * Un loop puede leer lo que ya se apunta en otro módulo ($fuente). Hay dos clases:
 *  - con fecha (Journal, repaso, sesiones): sus tiradas se leen de allí, no se copian;
 *  - solo con un total (el resto): al abrir Loops se apunta la diferencia desde la última vez.
 *
 * Las horas se guardan y se apuntan en minutos; lo que queda se escribe en horas (25, 25,5 o 25:10).
 */
class LoopsServicio
{
    public const HORAS    = 'horas';
    public const UNIDADES = ['horas', 'veces', 'páginas', 'piezas'];

    /** Journal va aparte: 'journal:ID de la tarea'. */
    public const FUENTES = [
        'repaso'    => ['nombre' => 'Enlaces repasados', 'unidad' => 'enlaces', 'ruta' => 'enlaces/repaso', 'ir' => 'Ir al repaso'],
        'agrupados' => ['nombre' => 'Enlaces agrupados', 'unidad' => 'enlaces', 'ruta' => 'enlaces/descubre/sueltos', 'ir' => 'Ir a Enlaces'],
        'sesiones'  => ['nombre' => 'Sesiones subidas', 'unidad' => 'sesiones', 'ruta' => 'sesiones', 'ir' => 'Ir a Sesiones'],
        'piezas'    => ['nombre' => 'Piezas arregladas', 'unidad' => 'piezas', 'ruta' => 'piezas', 'ir' => 'Ir a Piezas'],
        'lectura'   => ['nombre' => 'Páginas leídas', 'unidad' => 'páginas', 'ruta' => 'reading', 'ir' => 'Ir a Lectura'],
        'youtube'   => ['nombre' => 'Vídeos de YouTube vistos', 'unidad' => 'vídeos', 'ruta' => 'youtube', 'ir' => 'Ir a YouTube'],
    ];

    private $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    // ---------------------------------------------------------------- lectura

    /**
     * Los que llevan más tiempo parados, primero; los que no se han empezado, al final.
     * 'nuevas' = tiradas que se acaban de apuntar solas al mirar las fuentes.
     */
    public function estado(): array
    {
        $r = ['vivos' => [], 'archivados' => [], 'nuevas' => []];
        $loops = $this->db->table('loops')->orderBy('id')->get()->getResultArray();
        foreach ($loops as $l) {
            if (! $l['archivado_at'] && ($id = $this->sincronizar($l))) {
                $r['nuevas'][] = $id;
            }
        }
        foreach ($loops as $l) {
            $r[$l['archivado_at'] ? 'archivados' : 'vivos'][] = $this->vestir($l);
        }
        usort($r['vivos'], static fn ($a, $b) => ($a['ultima'] ?? '9999') <=> ($b['ultima'] ?? '9999'));

        return $r;
    }

    private function vestir(array $l): array
    {
        $horas   = $l['unidad'] === self::HORAS;
        $tiradas = $this->tiradas($l);
        $h       = self::hitos($tiradas, $horas);
        $dias    = array_values(array_unique(array_map(static fn ($t) => self::dia($t['fecha']), $tiradas)));
        sort($dias);
        $sumas   = array_values(array_filter($tiradas, static fn ($t) => (int) $t['cantidad'] > 0));
        $suma    = $sumas ? $sumas[count($sumas) - 1] : null;

        return $l + [
            'horas'   => $horas,
            'total'   => $h['total'],
            'quedan'  => $this->quedanDeFuente($l) ?? ($l['meta'] === null ? null : max(0, (int) $l['meta'] - $h['total'])),
            // Ponerse: días en los que hubo algo, se sumara o no.
            'puestas' => count($dias),
            'ultima'  => $dias ? end($dias) : null,
            'dias'    => $dias ? self::dias(end($dias)) : null,
            'suma'    => $suma,
            'propone' => $suma ? (int) $suma['cantidad'] : ($horas ? 30 : 1),
            'hitos'   => $h['hechos'],
            'hito'    => $h['siguiente'],
            'pct'     => $h['pct'],
            'tiradas' => array_reverse($tiradas),
            'ir'      => $this->ir($l['fuente']),
        ];
    }

    /** Las apuntadas aquí y las que se leen de la fuente, de la más antigua a la última. */
    private function tiradas(array $l): array
    {
        $t = array_merge(
            $this->db->table('loop_tiradas')->select('id, cantidad, fecha, origen')->where('loop_id', $l['id'])->orderBy('fecha')->orderBy('id')->get()->getResultArray(),
            $this->leer($l['fuente'])
        );
        usort($t, static fn ($a, $b) => $a['fecha'] <=> $b['fecha']);

        return $t;
    }

    // ---------------------------------------------------------------- fuentes

    /** Tiradas con fecha de otro módulo. Sin id: se corrigen allí, no aquí. */
    private function leer(?string $fuente): array
    {
        $q = fn (string $sql, array $v = []) => $this->db->query($sql, $v)->getResultArray();
        [$f, $id] = array_pad(explode(':', (string) $fuente), 2, 0);

        return match ($f) {
            'journal'  => $q('SELECT NULL id, minutes cantidad, log_date fecha, ? origen FROM journal_task_logs WHERE task_id = ? AND minutes > 0', [$fuente, (int) $id]),
            'repaso'   => $q("SELECT NULL id, COUNT(DISTINCT item_id) cantidad, MAX(created_at) fecha, 'repaso' origen FROM enlaces_repasos WHERE accion <> 'luego' GROUP BY DATE(created_at - INTERVAL 12 HOUR)"),
            // Subida del todo: ninguna de sus partes sigue en otro estado.
            'sesiones' => $q("SELECT NULL id, 1 cantidad, MAX(h.cambiado_at) fecha, 'sesiones' origen FROM sesiones s JOIN sesion_historial_estados h ON h.sesion_id = s.id AND h.estado = 'completado'
                WHERE COALESCE(s.estado_foto, 'completado') = 'completado' AND COALESCE(s.estado_video, 'completado') = 'completado' GROUP BY s.id"),
            // Las páginas no llevan fecha, pero los ratos de lectura sí: cuentan como ponerse.
            'lectura'  => $q("SELECT NULL id, 0 cantidad, session_date fecha, 'lectura' origen FROM reading_sessions WHERE skipped = 0"),
            default    => [],
        };
    }

    /** Total de las fuentes que no guardan fecha; sube al avanzar. Null = no es de estas. */
    private function medir(?string $fuente): ?int
    {
        $sql = match ($fuente) {
            'agrupados' => 'SELECT COUNT(DISTINCT g.item_id) n FROM enlaces_grupo_items g JOIN enlaces_items i ON i.id = g.item_id AND i.archivado_at IS NULL',
            'piezas'    => 'SELECT -COUNT(*) n FROM piezas_variantes WHERE ' . self::CON_ARREGLO,
            'lectura'   => 'SELECT COALESCE(SUM(current_page), 0) n FROM books',
            'youtube'   => 'SELECT COUNT(*) n FROM youtube_videos WHERE visto = 1',
            default     => null,
        };

        return $sql === null ? null : (int) $this->db->query($sql)->getRow('n');
    }

    private const CON_ARREGLO = "borrado_en IS NULL AND congelado_en IS NULL AND TRIM(COALESCE(tareas, '')) <> ''";

    /** Lo pendiente que ya sabe el módulo; null si lo pone la persona. */
    private function quedanDeFuente(array $l): ?int
    {
        $sql = match ($l['fuente']) {
            'repaso'    => "SELECT COUNT(*) n FROM enlaces_items e WHERE e.visto = 0 AND e.archivado_at IS NULL AND NOT EXISTS (SELECT 1 FROM enlaces_repasos r WHERE r.item_id = e.id AND r.accion <> 'luego')",
            'agrupados' => 'SELECT COUNT(*) n FROM enlaces_items i WHERE i.archivado_at IS NULL AND NOT EXISTS (SELECT 1 FROM enlaces_grupo_items g WHERE g.item_id = i.id)',
            'sesiones'  => "SELECT COUNT(*) n FROM sesiones WHERE COALESCE(pausada, 0) = 0 AND (estado_foto = 'subiendo' OR estado_video = 'subiendo')",
            'piezas'    => 'SELECT COUNT(*) n FROM piezas_variantes WHERE ' . self::CON_ARREGLO,
            'lectura'   => "SELECT COALESCE(SUM(GREATEST(0, CAST(total_pages AS SIGNED) - CAST(current_page AS SIGNED))), 0) n FROM books WHERE status = 'leyendo' AND total_pages > 0",
            'youtube'   => 'SELECT COUNT(*) n FROM youtube_videos WHERE visto = 0',
            default     => null,
        };

        return $sql === null ? null : (int) $this->db->query($sql)->getRow('n');
    }

    /** Apunta lo avanzado desde la última mirada. La primera solo toma nota de por dónde va. */
    private function sincronizar(array $l): ?int
    {
        $ahora = $this->medir($l['fuente']);
        if ($ahora === null || ($l['medida'] !== null && (int) $l['medida'] === $ahora)) {
            return null;
        }
        // Con el valor viejo en el WHERE, dos pestañas a la vez no apuntan lo mismo dos veces.
        $this->db->table('loops')->where(['id' => $l['id'], 'fuente' => $l['fuente'], 'medida' => $l['medida']])->update(['medida' => $ahora]);
        if ($this->db->affectedRows() !== 1 || $l['medida'] === null || $ahora < (int) $l['medida']) {
            return null;
        }
        $this->db->table('loop_tiradas')->insert(['loop_id' => $l['id'], 'cantidad' => $ahora - (int) $l['medida'], 'origen' => $l['fuente'], 'fecha' => date('Y-m-d H:i:s')]);

        return (int) $this->db->insertID();
    }

    /** @return array{ruta: string, texto: string}|null */
    private function ir(?string $fuente): ?array
    {
        if (str_starts_with((string) $fuente, 'journal:')) {
            return ['ruta' => 'journal/edit/' . (int) substr($fuente, 8), 'texto' => 'Ir a Journal'];
        }
        $f = self::FUENTES[$fuente ?? ''] ?? null;

        return $f ? ['ruta' => $f['ruta'], 'texto' => $f['ir']] : null;
    }

    /**
     * Hitos en cifras redondas (1, 5, 10, 25, 50, 100, 250, 500, 1.000…), con la fecha en que se pasaron.
     *
     * @return array{total: int, hechos: array<int, array{valor: int, fecha: string}>, siguiente: int, pct: int}
     */
    public static function hitos(array $tiradas, bool $horas): array
    {
        $por   = $horas ? 60 : 1;
        $n     = 0;
        $valor = static function (int $i) use ($por): int {
            $fijos = [1, 5, 10, 25, 50];

            return $por * ($fijos[$i] ?? [100, 250, 500][($i - 5) % 3] * 10 ** intdiv($i - 5, 3));
        };
        $total = 0;
        $hechos = [];
        foreach ($tiradas as $t) {
            $total += (int) $t['cantidad'];
            while ($total >= $valor($n)) {
                $hechos[] = ['valor' => $valor($n++), 'fecha' => $t['fecha']];
            }
        }
        $antes = $n ? $valor($n - 1) : 0;

        return ['total' => $total, 'hechos' => $hechos, 'siguiente' => $valor($n), 'pct' => (int) floor(($total - $antes) / ($valor($n) - $antes) * 100)];
    }

    /** Lo que se dice al apuntar una tirada, o null si ya no está. */
    public function resultado(int $tiradaId): ?array
    {
        $t = $this->db->table('loop_tiradas')->where('id', $tiradaId)->get()->getRowArray();
        if (! $t) {
            return null;
        }
        $l      = $this->vestir($this->uno((int) $t['loop_id']));
        $antes  = self::hitos(array_filter(array_reverse($l['tiradas']), static fn ($x) => $x['id'] !== $t['id']), $l['horas']);
        $nuevos = array_slice($l['hitos'], count($antes['hechos']));
        $n      = (int) $t['cantidad'];

        return [
            'id'      => (int) $t['id'],
            'nombre'  => $l['nombre'],
            'sumado'  => $n ? self::cuanto($n, $l['unidad']) : null,
            'puestas' => $l['puestas'],
            'llevas'  => self::cuanto($l['total'], $l['unidad']),
            'hito'    => $nuevos ? self::cuanto(end($nuevos)['valor'], $l['unidad']) : null,
            'acabado' => $n > 0 && $l['quedan'] === 0,
        ];
    }

    // ---------------------------------------------------------------- loops

    /**
     * $quedan llega como se escribe: en horas si el loop va por horas; vacío = no se lleva la cuenta.
     * Con fuente, la unidad la pone ella.
     */
    public function crear(string $nombre, string $unidad = 'veces', string $quedan = '', string $fuente = ''): int
    {
        $ahora = date('Y-m-d H:i:s');
        [$fuente, $unidad] = $this->fuente($fuente, $unidad);
        $quedan = self::quedan($quedan, $unidad);
        $this->db->table('loops')->insert([
            'nombre' => self::nombre($nombre), 'unidad' => $unidad, 'fuente' => $fuente, 'medida' => $this->medir($fuente),
            'meta'   => $quedan === null ? null : $quedan + array_sum(array_column($this->leer($fuente), 'cantidad')),
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        return (int) $this->db->insertID();
    }

    public function guardar(int $id, string $nombre, string $unidad, string $quedan, string $fuente = ''): void
    {
        $l = $this->uno($id);
        [$fuente, $unidad] = $this->fuente($fuente, $unidad);
        $nombre = self::nombre($nombre);
        $quedan = self::quedan($quedan, $unidad);
        $antes  = $this->vestir($l);
        // Los minutos no se convierten en páginas: con algo sumado, horas es para siempre.
        if (($unidad === self::HORAS) !== $antes['horas'] && $antes['total']) {
            throw new InvalidArgumentException('Ya llevas ' . self::cuanto($antes['total'], $l['unidad']) . ': no se puede pasar de horas a otra unidad ni al revés.');
        }

        $f = ['nombre' => $nombre, 'unidad' => $unidad, 'updated_at' => date('Y-m-d H:i:s')];
        $this->db->transStart();
        if ($fuente !== $l['fuente']) {
            // Lo que se leía de la fuente anterior se queda aquí: lo hecho no baja al desconectar.
            foreach ($this->leer($l['fuente']) as $t) {
                $this->db->table('loop_tiradas')->insert(['loop_id' => $id, 'cantidad' => $t['cantidad'], 'origen' => $l['fuente'], 'fecha' => $t['fecha']]);
            }
            // Y si se vuelve a una que se lee en vivo, su copia sobra.
            if ($this->leer($fuente)) {
                $this->db->table('loop_tiradas')->where(['loop_id' => $id, 'origen' => $fuente])
                    ->where($this->medir($fuente) === null ? 'cantidad >' : 'cantidad', 0)->delete();
            }
            $f += ['fuente' => $fuente, 'medida' => $this->medir($fuente)];
            $this->db->table('loops')->where('id', $id)->update($f);
        }
        $total = $this->vestir($this->uno($id))['total'];
        $this->db->table('loops')->where('id', $id)->update($f + ['meta' => $quedan === null ? null : $quedan + $total]);
        $this->db->transComplete();
    }

    /** Al recuperarlo se mira la fuente desde cero: lo avanzado mientras tanto no es una tirada de hoy. */
    public function archivar(int $id, bool $si): void
    {
        $l = $this->uno($id);
        $this->db->table('loops')->where('id', $id)->update(['archivado_at' => $si ? date('Y-m-d H:i:s') : null] + ($si ? [] : ['medida' => $this->medir($l['fuente'])]));
    }

    /** Tareas de Journal que son un loop sin archivar. @return array<int, true> por id de tarea */
    public function tareasJournal(): array
    {
        $ids = [];
        foreach ($this->db->table('loops')->select('fuente')->like('fuente', 'journal:', 'after')->where('archivado_at', null)->get()->getResultArray() as $l) {
            $ids[(int) substr($l['fuente'], 8)] = true;
        }

        return $ids;
    }

    /**
     * El ∞ de Journal: archiva el loop de la tarea, lo recupera o, si nunca lo tuvo, lo crea.
     * Devuelve si la tarea queda como loop.
     */
    public function alternarTarea(int $tareaId, string $titulo): bool
    {
        $fuente = 'journal:' . $tareaId;
        $loops  = $this->db->table('loops')->where('fuente', $fuente)->orderBy('archivado_at', 'DESC')->get()->getResultArray();
        $vivos  = array_filter($loops, static fn ($l) => ! $l['archivado_at']);
        foreach ($vivos as $l) {
            $this->archivar((int) $l['id'], true);
        }
        if (! $vivos) {
            $loops ? $this->archivar((int) $loops[0]['id'], false) : $this->crear($titulo, self::HORAS, '', $fuente);
        }

        return ! $vivos;
    }

    /** Se lleva sus tiradas, así que solo desde archivados. */
    public function borrar(int $id): void
    {
        if (! $this->uno($id)['archivado_at']) {
            throw new InvalidArgumentException('Archívalo antes de borrarlo.');
        }
        $this->db->table('loops')->where('id', $id)->delete();
    }

    public function uno(int $id): array
    {
        return $this->db->table('loops')->where('id', $id)->get()->getRowArray()
            ?? throw new InvalidArgumentException('Ese loop ya no existe.');
    }

    // ---------------------------------------------------------------- tiradas

    /** Me he puesto: cuenta el día aunque no haya nada que sumar. */
    public function ponerse(int $loopId): int
    {
        $this->uno($loopId);

        return $this->apuntar($loopId, 0);
    }

    /** En los de horas, la cantidad son minutos. */
    public function sumar(int $loopId, int $cantidad): int
    {
        if ($cantidad < 1 || $cantidad > 1000000) {
            throw new InvalidArgumentException('Pon cuánto has hecho.');
        }
        if ($this->uno($loopId)['fuente']) {
            throw new InvalidArgumentException('Este se cuenta solo desde su módulo: aquí basta con «Me he puesto».');
        }

        return $this->apuntar($loopId, $cantidad);
    }

    private function apuntar(int $loopId, int $cantidad): int
    {
        $this->db->table('loop_tiradas')->insert(['loop_id' => $loopId, 'cantidad' => $cantidad, 'fecha' => date('Y-m-d H:i:s')]);

        return (int) $this->db->insertID();
    }

    public function quitarTirada(int $id): int
    {
        $t = $this->db->table('loop_tiradas')->where('id', $id)->get()->getRowArray()
            ?? throw new InvalidArgumentException('Esa tirada ya no existe.');
        $this->db->table('loop_tiradas')->where('id', $id)->delete();

        return (int) $t['loop_id'];
    }

    // ---------------------------------------------------------------- utilidades

    private static function nombre(string $n): string
    {
        return mb_substr(trim($n), 0, 150) ?: throw new InvalidArgumentException('Ponle un nombre.');
    }

    /** @return array{0: ?string, 1: string} fuente válida (o null) y la unidad que le toca */
    private function fuente(string $fuente, string $unidad): array
    {
        if (isset(self::FUENTES[$fuente])) {
            return [$fuente, self::FUENTES[$fuente]['unidad']];
        }
        if (preg_match('/^journal:(\d+)$/', $fuente, $m) && $this->db->table('tasks')->where('id', $m[1])->countAllResults()) {
            return ['journal:' . (int) $m[1], self::HORAS];
        }
        if ($fuente !== '') {
            throw new InvalidArgumentException('Eso con lo que lo quieres conectar ya no existe.');
        }

        return [null, self::unidad($unidad)];
    }

    private static function unidad(string $u): string
    {
        return mb_strtolower(mb_substr(trim($u), 0, 30)) ?: throw new InvalidArgumentException('Di en qué se cuenta.');
    }

    private static function quedan(string $q, string $unidad): ?int
    {
        $q = str_replace(',', '.', trim($q));
        if ($q === '') {
            return null;
        }
        if ($unidad === self::HORAS && preg_match('/^(\d{1,6}):([0-5]\d)$/', $q, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (! is_numeric($q) || $q < 0 || $q > 1000000) {
            throw new InvalidArgumentException('Lo que queda tiene que ser un número.');
        }

        return (int) round((float) $q * ($unidad === self::HORAS ? 60 : 1));
    }

    /** «24 h 50 min», «1 vez», «1.200 enlaces». */
    public static function cuanto(int $n, string $unidad): string
    {
        if ($unidad === self::HORAS) {
            $h = intdiv($n, 60);
            $m = $n % 60;

            return $h ? number_format($h, 0, ',', '.') . ' h' . ($m ? ' ' . $m . ' min' : '') : $m . ' min';
        }

        return number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? self::singular($unidad) : $unidad);
    }

    public static function singular(string $u): string
    {
        return match (true) {
            $u === 'veces'            => 'vez',
            str_ends_with($u, 'iones') => mb_substr($u, 0, -5) . 'ión',
            default                    => preg_replace('/s$/u', '', $u),
        };
    }

    /**
     * El día al que pertenece un momento: va de las 12:00 a las 12:00, así que lo de madrugada
     * (o lo que se apunta tarde) es del día anterior. Lo que llega sin hora ya es un día: Journal,
     * Lectura y lo importado a las 00:00:00 clavadas.
     */
    public static function dia(string $fecha): string
    {
        $hora = substr($fecha, 11);

        return $hora === '' || $hora === '00:00:00' ? substr($fecha, 0, 10) : (new \DateTime($fecha))->modify('-12 hours')->format('Y-m-d');
    }

    /** Días enteros, no de 24 h, entre el día de esa fecha y el de ahora. */
    public static function dias(string $fecha, ?string $ahora = null): int
    {
        $hoy = (new \DateTime($ahora ?? 'now'))->modify('-12 hours')->format('Y-m-d');

        return max(0, (int) (new \DateTime(self::dia($fecha)))->diff(new \DateTime($hoy))->format('%r%a'));
    }

    public static function hace(int $dias): string
    {
        return $dias === 0 ? 'hoy' : ($dias === 1 ? 'ayer' : 'hace ' . $dias . ' días');
    }
}
