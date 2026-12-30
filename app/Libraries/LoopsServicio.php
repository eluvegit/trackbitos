<?php

namespace App\Libraries;

use InvalidArgumentException;

/**
 * Loops: lo que no se acaba, pero se le dan vueltas. Toda la lógica está aquí.
 *
 * Calor = días desde el último toque frente al ritmo. El último toque es la última
 * vuelta o, si es más reciente, lo que diga la fuente (Journal, Lectura, Sesiones).
 * No hay deuda: un mes sin tocarlo se arregla con una vuelta.
 */
class LoopsServicio
{
    public const MAX_ACTIVOS = 5;
    public const TIPOS   = ['ciclo' => 'Ciclo', 'pozo' => 'Pozo', 'practica' => 'Práctica'];
    public const CALORES = ['frio' => 'Frío', 'tibio' => 'Tibio', 'caliente' => 'Caliente', 'nuevo' => 'Por estrenar'];

    /** sube: el objetivo es llegar a la meta por arriba. div: unidades guardadas por unidad escrita (minutos → horas). */
    public const FUENTES = [
        'enlaces'  => ['nombre' => 'Enlaces sin grupo', 'unidad' => 'enlaces', 'sube' => false, 'div' => 1, 'ruta' => 'enlaces/descubre/sueltos'],
        'sesiones' => ['nombre' => 'Sesiones en «subiendo»', 'unidad' => 'sesiones', 'sube' => false, 'div' => 1, 'ruta' => 'sesiones'],
        'piezas'   => ['nombre' => 'Piezas con arreglo apuntado', 'unidad' => 'piezas', 'sube' => false, 'div' => 1, 'ruta' => 'piezas'],
        'journal'  => ['nombre' => 'Horas en Journal', 'unidad' => 'horas', 'sube' => true, 'div' => 60, 'ruta' => 'journal'],
        'lectura'  => ['nombre' => 'Página de un libro', 'unidad' => 'páginas', 'sube' => true, 'div' => 1, 'ruta' => 'reading'],
    ];

    private $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    // ---------------------------------------------------------------- lectura

    /** Todo lo que pinta la pantalla: activos del más frío al más caliente, y el resto. */
    public function estado(): array
    {
        $objetivos = $vueltas = [];
        foreach ($this->db->table('loop_objetivos')->orderBy('orden')->orderBy('id')->get()->getResultArray() as $o) {
            $objetivos[$o['loop_id']][] = $o;
        }
        foreach ($this->db->table('loop_vueltas')->orderBy('fecha', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray() as $v) {
            $vueltas[$v['loop_id']][] = $v;
        }

        $r = ['activo' => [], 'pausa' => [], 'retirado' => []];
        foreach ($this->db->table('loops')->orderBy('id')->get()->getResultArray() as $l) {
            $r[$l['estado']][] = $this->vestir($l, $objetivos[$l['id']] ?? [], $vueltas[$l['id']] ?? []);
        }
        usort($r['activo'], static fn ($a, $b) => $b['frio'] <=> $a['frio']);

        // Solo se propone lo que ya no está caliente: lo recién tocado no pide nada.
        $r['propuesta'] = ($r['activo'][0]['calor'] ?? 'caliente') === 'caliente' ? null : $r['activo'][0]['id'];

        return $r;
    }

    private function vestir(array $l, array $objetivos, array $vueltas): array
    {
        $ultimo = max($vueltas[0]['fecha'] ?? '', $this->ultimoDeFuente($l));
        $dias   = self::dias($ultimo ?: (string) $l['created_at']);
        $ritmo  = max(1, (int) $l['ritmo_dias']);

        $activo = null;
        foreach ($objetivos as $o) {
            if ($o['estado'] === 'activo') {
                $activo = $o + $this->progreso($l, $o, $vueltas);
            }
        }

        return $l + [
            'ultimo'    => $ultimo ?: null,
            'dias'      => $dias,
            'frio'      => $dias / $ritmo,
            'calor'     => $ultimo ? self::calor($dias, $ritmo) : 'nuevo',
            'objetivo'  => $activo,
            'cola'      => array_values(array_filter($objetivos, static fn ($o) => $o['estado'] === 'cola')),
            'cerrados'  => array_values(array_filter($objetivos, static fn ($o) => in_array($o['estado'], ['cumplido', 'soltado'], true))),
            'vueltas'   => $vueltas,
            'enlace'    => $this->enlace($l, $activo),
            'ids_tareas' => self::ids($l['tareas_journal']),
        ];
    }

    /** Caliente hasta medio ritmo, tibio hasta el ritmo entero y frío a partir de ahí. */
    public static function calor(int $dias, int $ritmo): string
    {
        return $dias * 2 <= $ritmo ? 'caliente' : ($dias <= $ritmo ? 'tibio' : 'frio');
    }

    /** @return array{actual: ?int, pct: ?int, llegado: bool, pasado: bool, auto: bool, unidad: string, div: int} */
    private function progreso(array $l, array $o, array $vueltas): array
    {
        $f    = self::FUENTES[$l['fuente'] ?? ''] ?? null;
        $auto = $f && $o['forma'] === 'nivel';
        $r    = ['actual' => null, 'pct' => null, 'llegado' => false, 'auto' => (bool) $auto,
            'pasado' => $o['fecha_orientativa'] && $o['fecha_orientativa'] < date('Y-m-d'),
            'unidad' => $auto ? $f['unidad'] : '', 'div' => $auto ? $f['div'] : 1];
        if ($o['forma'] !== 'nivel') {
            return $r;
        }

        $ini    = (int) $o['valor_inicial'];
        $meta   = (int) $o['valor_meta'];
        $actual = $auto ? $this->medir($l, $o) : $ini;
        if (! $auto) {
            foreach ($vueltas as $v) {
                $actual += (int) $v['objetivo_id'] === (int) $o['id'] ? (int) $v['avance'] : 0;
            }
        }
        if ($actual === null) {
            return $r;
        }

        return array_replace($r, self::avance($ini, $meta, $actual, $auto ? $f['sube'] : $meta >= $ini));
    }

    public static function avance(int $ini, int $meta, int $actual, bool $sube): array
    {
        $llegado = $sube ? $actual >= $meta : $actual <= $meta;
        $pct     = $meta === $ini ? 0 : (int) floor(($actual - $ini) / ($meta - $ini) * 100);

        return ['actual' => $actual, 'llegado' => $llegado, 'pct' => $llegado ? 100 : max(0, min(99, $pct))];
    }

    // ---------------------------------------------------------------- fuentes

    /** Nivel actual de la fuente, en su unidad guardada (Journal: minutos). */
    public function medir(array $l, ?array $o = null): ?int
    {
        $n = fn (string $sql, array $v = []) => (int) ($this->db->query($sql, $v)->getRow('n') ?? 0);

        switch ($l['fuente'] ?? '') {
            case 'enlaces':
                return $n('SELECT COUNT(*) n FROM enlaces_items i WHERE i.archivado_at IS NULL AND NOT EXISTS (SELECT 1 FROM enlaces_grupo_items g WHERE g.item_id = i.id)');
            case 'sesiones':
                return $n("SELECT COUNT(*) n FROM sesiones WHERE COALESCE(pausada, 0) = 0 AND (estado_foto = 'subiendo' OR estado_video = 'subiendo')");
            case 'piezas':
                return $n("SELECT COUNT(*) n FROM piezas_variantes WHERE borrado_en IS NULL AND congelado_en IS NULL AND TRIM(COALESCE(tareas, '')) <> ''");
            case 'journal':
                $ids = self::ids($l['tareas_journal'] ?? null);

                return $ids ? $n('SELECT SUM(minutes) n FROM journal_task_logs WHERE task_id IN ?', [$ids]) : null;
            case 'lectura':
                return empty($o['fuente_id']) ? null : $n('SELECT current_page n FROM books WHERE id = ?', [$o['fuente_id']]);
        }

        return null;
    }

    /** Último toque apuntado en otro módulo ('' si no hay). Las tareas de Journal cuentan sea cual sea la fuente. */
    private function ultimoDeFuente(array $l): string
    {
        $f   = fn (string $sql, array $v = []) => (string) $this->db->query($sql, $v)->getRow('f');
        $u   = '';
        $ids = self::ids($l['tareas_journal']);
        if ($ids) {
            $u = $f('SELECT MAX(log_date) f FROM journal_task_logs WHERE task_id IN ?', [$ids]);
        }
        if ($l['fuente'] === 'lectura') {
            $u = max($u, $f('SELECT MAX(session_date) f FROM reading_sessions WHERE skipped = 0'));
        } elseif ($l['fuente'] === 'sesiones') {
            $u = max($u, $f("SELECT MAX(cambiado_at) f FROM sesion_historial_estados WHERE estado IN ('subiendo', 'completado')"));
        }

        return $u;
    }

    /** Dónde se le da la vuelta: lo más directo que se pueda. */
    private function enlace(array $l, ?array $o): ?string
    {
        $ids = self::ids($l['tareas_journal']);
        switch ($l['fuente'] ?? '') {
            case 'journal':
                return count($ids) === 1 ? 'journal/edit/' . $ids[0] : 'journal';
            case 'lectura':
                return empty($o['fuente_id']) ? 'reading' : 'reading/libro/' . $o['fuente_id'];
            case 'piezas':
                $id = $this->db->query("SELECT id FROM piezas_variantes WHERE borrado_en IS NULL AND congelado_en IS NULL AND TRIM(COALESCE(tareas, '')) <> '' ORDER BY id LIMIT 1")->getRow('id');

                return $id ? 'piezas/variante/' . $id : 'piezas';
        }

        return self::FUENTES[$l['fuente'] ?? '']['ruta'] ?? ($l['modulo'] ?: null);
    }

    // ---------------------------------------------------------------- loops

    /** Con el cupo lleno nace en pausa. */
    public function crear(string $nombre, array $datos = []): int
    {
        $ahora = date('Y-m-d H:i:s');
        $fila  = $this->limpiar(['nombre' => $nombre] + $datos);
        $this->db->table('loops')->insert($fila + [
            'estado' => $this->activos() < self::MAX_ACTIVOS ? 'activo' : 'pausa', 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        return (int) $this->db->insertID();
    }

    public function guardar(int $id, array $datos): void
    {
        $l    = $this->uno($id);
        $fila = $this->limpiar($datos + ['nombre' => $l['nombre']]);
        if (array_key_exists('fuente', $fila) && $fila['fuente'] !== $l['fuente'] && $this->objetivoActivo($id, 'nivel')) {
            throw new InvalidArgumentException('Cierra antes el objetivo en marcha: se está midiendo con lo que tiene ahora.');
        }
        $this->db->table('loops')->where('id', $id)->update($fila + ['updated_at' => date('Y-m-d H:i:s')]);
    }

    /** Solo devuelve los campos que vienen. */
    private function limpiar(array $d): array
    {
        $nombre = mb_substr(trim((string) $d['nombre']), 0, 150);
        if ($nombre === '') {
            throw new InvalidArgumentException('Ponle un nombre.');
        }
        $f = ['nombre' => $nombre];
        if (isset($d['tipo'])) {
            $f['tipo'] = isset(self::TIPOS[$d['tipo']]) ? $d['tipo'] : 'practica';
        }
        if (isset($d['ritmo_dias'])) {
            $f['ritmo_dias'] = max(1, min(365, (int) $d['ritmo_dias']));
        }
        if (isset($d['vuelta_minima'])) {
            $f['vuelta_minima'] = mb_substr(trim((string) $d['vuelta_minima']), 0, 255) ?: null;
        }
        if (isset($d['marcapaginas'])) {
            $f['marcapaginas'] = trim((string) $d['marcapaginas']) ?: null;
        }
        if (isset($d['modulo'])) {
            $f['modulo'] = in_array($d['modulo'], array_column(MenuPrincipal::modulos(), 'ruta'), true) ? $d['modulo'] : null;
        }
        if (isset($d['fuente'])) {
            $f['fuente'] = isset(self::FUENTES[$d['fuente']]) ? $d['fuente'] : null;
        }
        if (isset($d['tareas_journal'])) {
            $ids = implode(',', self::ids(implode(',', (array) $d['tareas_journal'])));
            if (strlen($ids) > 255) {
                throw new InvalidArgumentException('Son demasiadas tareas de Journal para un solo loop.');
            }
            $f['tareas_journal'] = $ids ?: null;
        }

        return $f;
    }

    /** Devuelve false si no cabe: hay que elegir cuál se pausa ($pausar). */
    public function activar(int $id, int $pausar = 0): bool
    {
        $l = $this->uno($id);
        if ($l['estado'] === 'activo') {
            return true;
        }
        $this->db->transStart();
        if ($pausar && $pausar !== $id) {
            $this->db->table('loops')->where(['id' => $pausar, 'estado' => 'activo'])->update(['estado' => 'pausa']);
        }
        $cabe = $this->activos() < self::MAX_ACTIVOS;
        if ($cabe) {
            $this->db->table('loops')->where('id', $id)->update(['estado' => 'activo']);
        }
        $this->db->transComplete();

        return $cabe;
    }

    public function apartar(int $id, string $estado): void
    {
        $this->uno($id);
        $this->db->table('loops')->where('id', $id)->update(['estado' => $estado === 'retirado' ? 'retirado' : 'pausa']);
    }

    /** Borrar se lleva el historial, así que solo desde retirados. */
    public function borrar(int $id): void
    {
        if ($this->uno($id)['estado'] !== 'retirado') {
            throw new InvalidArgumentException('Retíralo antes de borrarlo.');
        }
        $this->db->table('loops')->where('id', $id)->delete();
    }

    private function activos(): int
    {
        return $this->db->table('loops')->where('estado', 'activo')->countAllResults();
    }

    public function uno(int $id): array
    {
        return $this->db->table('loops')->where('id', $id)->get()->getRowArray()
            ?? throw new InvalidArgumentException('Ese loop ya no existe.');
    }

    // ---------------------------------------------------------------- vueltas

    /** Un toque y ya cuenta. Lo que cuente la fuente se apunta solo, como diferencia con la vez anterior. */
    public function vuelta(int $loopId): int
    {
        $l      = $this->uno($loopId);
        $o      = $this->objetivoActivo($loopId);
        $medida = $o && $o['forma'] === 'nivel' ? $this->medir($l, $o) : null;
        $avance = null;
        if ($medida !== null) {
            $antes = $this->db->table('loop_vueltas')->select('medida')->where('objetivo_id', $o['id'])->where('medida IS NOT NULL', null, false)
                ->orderBy('fecha', 'DESC')->orderBy('id', 'DESC')->get(1)->getRow('medida');
            // En Journal y Lectura lo de antes de abrir el objetivo no es mérito de esta vuelta.
            if ($antes === null && ! self::FUENTES[$l['fuente']]['sube']) {
                $antes = $o['valor_inicial'];
            }
            $avance = $antes === null ? null : $medida - (int) $antes;
        }
        $this->db->table('loop_vueltas')->insert([
            'loop_id' => $loopId, 'objetivo_id' => $o['id'] ?? null, 'fecha' => date('Y-m-d H:i:s'), 'avance' => $avance, 'medida' => $medida,
        ]);

        return (int) $this->db->insertID();
    }

    /** Lo opcional de la vuelta. «Qué toca después» pasa a ser el marcapáginas. */
    public function detalle(int $vueltaId, array $d): int
    {
        $v   = $this->unaVuelta($vueltaId);
        $l   = $this->uno((int) $v['loop_id']);
        $sig = trim((string) ($d['despues'] ?? ''));
        $min = (int) ($d['minutos'] ?? 0);
        $f   = ['minutos' => $min > 0 ? min($min, 1440) : null];
        if ($sig !== (string) $l['marcapaginas']) {
            $f['nota'] = mb_substr($sig, 0, 500) ?: null;
            $this->db->table('loops')->where('id', $l['id'])->update(['marcapaginas' => $sig ?: null]);
        }
        if ($v['medida'] === null && is_numeric($d['avance'] ?? '')) {
            $f['avance'] = (int) $d['avance'];
        }
        $this->db->table('loop_vueltas')->where('id', $vueltaId)->update($f);

        return (int) $l['id'];
    }

    public function borrarVuelta(int $id): void
    {
        $this->unaVuelta($id);
        $this->db->table('loop_vueltas')->where('id', $id)->delete();
    }

    public function unaVuelta(int $id): array
    {
        return $this->db->table('loop_vueltas')->where('id', $id)->get()->getRowArray()
            ?? throw new InvalidArgumentException('Esa vuelta ya no existe.');
    }

    // ---------------------------------------------------------------- objetivos

    /** Si no hay ninguno en marcha, empieza ya; si no, a la cola. Los valores llegan en unidades de persona (horas). */
    public function crearObjetivo(int $loopId, array $d): int
    {
        $l    = $this->uno($loopId);
        $fila = $this->limpiarObjetivo($l, $d);
        $ult  = (int) $this->db->table('loop_objetivos')->selectMax('orden')->where('loop_id', $loopId)->get()->getRow('orden');
        $this->db->table('loop_objetivos')->insert($fila + ['loop_id' => $loopId, 'orden' => $ult + 1, 'estado' => 'cola']);
        $id = (int) $this->db->insertID();
        if (! $this->objetivoActivo($loopId)) {
            $this->activarObjetivo($id);
        }

        return $id;
    }

    public function guardarObjetivo(int $id, array $d): int
    {
        $o = $this->unObjetivo($id);
        $l = $this->uno((int) $o['loop_id']);
        $f = $this->limpiarObjetivo($l, $d + ['forma' => $o['forma'], 'fuente_id' => $o['fuente_id']]);
        if ($f['valor_inicial'] === null) {
            $f['valor_inicial'] = $o['valor_inicial'];
        }
        $this->db->table('loop_objetivos')->where('id', $id)->update($f);

        return (int) $l['id'];
    }

    private function limpiarObjetivo(array $l, array $d): array
    {
        $fuente = self::FUENTES[$l['fuente'] ?? ''] ?? null;
        $num    = static function ($v) use ($fuente): ?int {
            $v = str_replace(',', '.', trim((string) $v));

            return is_numeric($v) ? (int) round((float) $v * ($fuente['div'] ?? 1)) : null;
        };
        $titulo = mb_substr(trim((string) ($d['titulo'] ?? '')), 0, 200);
        $meta   = $num($d['valor_meta'] ?? '');
        $libro  = null;
        if (($l['fuente'] ?? '') === 'lectura' && (int) ($d['fuente_id'] ?? 0)) {
            $libro = $this->db->table('books')->where('id', (int) $d['fuente_id'])->get()->getRowArray();
            if ($libro) {
                $titulo = $titulo ?: mb_substr('Acabar «' . $libro['title'] . '»', 0, 200);
                $meta ??= (int) $libro['total_pages'] ?: null;
            }
        }
        if ($titulo === '') {
            throw new InvalidArgumentException('Ponle un título al objetivo.');
        }
        // Con número es un nivel; sin él, un hito de sí o no. Así no hay que elegir la forma.
        $nivel = $meta !== null && (($l['fuente'] ?? '') !== 'lectura' || $libro);
        $fecha = (string) ($d['fecha_orientativa'] ?? '');

        return [
            'titulo'            => $titulo,
            'forma'             => $nivel ? 'nivel' : 'hito',
            'valor_inicial'     => $nivel ? $num($d['valor_inicial'] ?? '') : null,
            'valor_meta'        => $nivel ? $meta : null,
            'fuente_id'         => $libro ? (int) $libro['id'] : null,
            'fecha_orientativa' => preg_match('/^\d{4}-\d\d-\d\d$/', $fecha) ? $fecha : null,
        ];
    }

    /** El punto de partida se fija al empezar, no al apuntarlo en la cola. */
    public function activarObjetivo(int $id): int
    {
        $o = $this->unObjetivo($id);
        if ($o['estado'] !== 'cola') {
            throw new InvalidArgumentException('Ese objetivo no está en la cola.');
        }
        if ($this->objetivoActivo((int) $o['loop_id'])) {
            throw new InvalidArgumentException('Ya hay un objetivo en marcha: ciérralo antes.');
        }
        $f = ['estado' => 'activo'];
        if ($o['forma'] === 'nivel' && $o['valor_inicial'] === null) {
            $f['valor_inicial'] = $this->medir($this->uno((int) $o['loop_id']), $o) ?? 0;
        }
        $this->db->table('loop_objetivos')->where('id', $id)->update($f);

        return (int) $o['loop_id'];
    }

    /** $despues: 'siguiente' (el primero de la cola), 'pausa' o '' (seguir sin objetivo). */
    public function cerrarObjetivo(int $id, string $como, string $despues = ''): array
    {
        $o = $this->unObjetivo($id);
        if ($o['estado'] !== 'activo') {
            throw new InvalidArgumentException('Ese objetivo ya no está en marcha.');
        }
        $loopId = (int) $o['loop_id'];
        $this->db->table('loop_objetivos')->where('id', $id)->update([
            'estado' => $como === 'cumplido' ? 'cumplido' : 'soltado', 'cerrado_at' => date('Y-m-d H:i:s'),
        ]);
        $falta = false;
        if ($despues === 'pausa') {
            $this->apartar($loopId, 'pausa');
        } elseif ($despues === 'siguiente') {
            $sig = $this->db->table('loop_objetivos')->where(['loop_id' => $loopId, 'estado' => 'cola'])->orderBy('orden')->orderBy('id')->get(1)->getRow('id');
            $sig ? $this->activarObjetivo((int) $sig) : $falta = true;
        }

        return ['loop' => $loopId, 'falta' => $falta];
    }

    /** Dos semanas más, contadas desde hoy si la fecha ya pasó. */
    public function ampliar(int $id): int
    {
        $o     = $this->unObjetivo($id);
        $desde = max(date('Y-m-d'), (string) $o['fecha_orientativa']);
        $this->db->table('loop_objetivos')->where('id', $id)->update(['fecha_orientativa' => date('Y-m-d', strtotime($desde . ' +14 days'))]);

        return (int) $o['loop_id'];
    }

    public function borrarObjetivo(int $id): int
    {
        $o = $this->unObjetivo($id);
        if ($o['estado'] !== 'cola') {
            throw new InvalidArgumentException('Solo se quitan los que esperan en la cola.');
        }
        $this->db->table('loop_objetivos')->where('id', $id)->delete();

        return (int) $o['loop_id'];
    }

    private function objetivoActivo(int $loopId, ?string $forma = null): ?array
    {
        $q = $this->db->table('loop_objetivos')->where(['loop_id' => $loopId, 'estado' => 'activo']);
        if ($forma) {
            $q->where('forma', $forma);
        }

        return $q->get(1)->getRowArray();
    }

    private function unObjetivo(int $id): array
    {
        return $this->db->table('loop_objetivos')->where('id', $id)->get()->getRowArray()
            ?? throw new InvalidArgumentException('Ese objetivo ya no existe.');
    }

    // ---------------------------------------------------------------- utilidades

    /** @return int[] */
    public static function ids(?string $lista): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $lista)))));
    }

    /** Días de calendario, no de 24 h: lo de anoche fue ayer. */
    public static function dias(string $fecha): int
    {
        return $fecha === '' ? 0 : max(0, (int) (new \DateTime(substr($fecha, 0, 10)))->diff(new \DateTime('today'))->format('%r%a'));
    }

    public static function hace(int $dias): string
    {
        return $dias === 0 ? 'hoy' : ($dias === 1 ? 'ayer' : 'hace ' . $dias . ' días');
    }

    public static function num(?int $n, int $div = 1): string
    {
        $v = (int) $n / $div;

        return number_format($v, fmod($v, 1.0) ? 1 : 0, ',', '.');
    }
}
