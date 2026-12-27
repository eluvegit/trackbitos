<?php

namespace App\Libraries;

use App\Models\NotaModel;
use App\Models\TareaModel;
use App\Models\TareaPasoModel;

/**
 * Tareas por niveles: lo que comparten la web, el bot y los avisos.
 * Una lista es 'hoy' o un nivel (1-4). Los niveles son preferencia de la persona:
 * aquí nada se reordena solo, salvo que las que llevan estrella van delante.
 */
class TareasServicio
{
    public const NIVELES = [1 => 'Tareas', 2 => 'Nivel 2', 3 => 'Nivel 3', 4 => 'Nivel 4'];
    public const HORA_AVISO = '09:00';
    private const MAX_HECHAS = 200;

    private TareaModel $tareas;
    private TareaPasoModel $pasos;

    public function __construct()
    {
        $this->tareas = new TareaModel();
        $this->pasos  = new TareaPasoModel();
    }

    /** Hasta que se lance la migración, el resto (bot, panel) sigue como si esto no existiera. */
    public function disponible(): bool
    {
        return db_connect()->tableExists('tareas');
    }

    /** @return array<int, string> */
    public function niveles(): array
    {
        $propios = array_column(db_connect()->table('tareas_niveles')->get()->getResultArray(), 'nombre', 'nivel');

        return array_replace(self::NIVELES, array_intersect_key($propios, self::NIVELES));
    }

    /** Un nombre vacío vuelve al de fábrica. */
    public function guardarNiveles(array $nombres): void
    {
        $tabla = db_connect()->table('tareas_niveles');
        foreach (self::NIVELES as $n => $defecto) {
            $nombre = mb_substr(trim((string) ($nombres[$n] ?? '')), 0, 30);
            $tabla->replace(['nivel' => $n, 'nombre' => $nombre !== '' ? $nombre : $defecto]);
        }
    }

    /** Todo lo que pinta la pantalla. */
    public function estado(): array
    {
        $vivas  = $this->tareas->where('hecha_at', null)->findAll();
        $hechas = $this->tareas->where('hecha_at IS NOT NULL', null, false)->orderBy('hecha_at', 'DESC')->findAll(self::MAX_HECHAS);
        $todas  = array_merge($vivas, $hechas);

        $pasos = [];
        if ($todas) {
            foreach ($this->pasos->whereIn('tarea_id', array_column($todas, 'id'))->orderBy('orden')->orderBy('id')->findAll() as $p) {
                $pasos[$p['tarea_id']][] = ['id' => (int) $p['id'], 'texto' => $p['texto'], 'hecho' => $p['hecho_at'] !== null];
            }
        }

        return [
            'hoy'     => date('Y-m-d'),
            'niveles' => $this->niveles(),
            'tareas'  => array_map(static fn (array $t) => [
                'id'        => (int) $t['id'],
                'titulo'    => $t['titulo'],
                'notas'     => (string) $t['notas'],
                'nivel'     => (int) $t['nivel'],
                'hoy'       => $t['hoy_desde'],
                'dias'      => self::dias($t),
                'estrella'  => (bool) $t['estrella'],
                'orden'     => (int) $t['orden'],
                'orden_hoy' => (int) $t['orden_hoy'],
                'hecha'     => $t['hecha_at'],
                'avisar'    => $t['avisar_at'] ? substr($t['avisar_at'], 0, 16) : null,
                'avisada'   => $t['avisada_at'] !== null,
                'creada'    => $t['created_at'],
                'pasos'     => $pasos[$t['id']] ?? [],
            ], $todas),
        ];
    }

    /** Días que lleva en «Hoy» desde que se marcó (0 el primer día). */
    public static function dias(array $t): int
    {
        return $t['hoy_desde'] ? max(0, (int) (new \DateTime($t['hoy_desde']))->diff(new \DateTime('today'))->format('%r%a')) : 0;
    }

    /** Pendientes de una lista, en su orden. */
    public function lista(string|int $lista): array
    {
        $this->tareas->where('hecha_at', null)->orderBy('estrella', 'DESC');
        if ($lista === 'hoy') {
            $this->tareas->where('hoy_desde IS NOT NULL', null, false)->orderBy('orden_hoy');
        } else {
            $this->tareas->where('hoy_desde', null)->where('nivel', (int) $lista)->orderBy('orden');
        }

        return $this->tareas->orderBy('id', 'DESC')->findAll();
    }

    /** @return array<string|int, int> pendientes de cada lista */
    public function cuentas(): array
    {
        $c = ['hoy' => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0];
        foreach ($this->tareas->select('nivel, hoy_desde')->where('hecha_at', null)->findAll() as $t) {
            $c[$t['hoy_desde'] ? 'hoy' : (int) $t['nivel']]++;
        }

        return $c;
    }

    public function una(int $id): ?array
    {
        return $this->tareas->find($id);
    }

    public function pasosDe(int $id): array
    {
        return $this->pasos->where('tarea_id', $id)->orderBy('orden')->orderBy('id')->findAll();
    }

    /** Las nuevas entran arriba de su lista. Un título demasiado largo se guarda entero en las notas. */
    public function crear(string $texto, int $nivel = 1, bool $hoy = false, string $notas = ''): int
    {
        $texto  = trim($texto);
        $titulo = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($titulo === '') {
            throw new \InvalidArgumentException('La tarea está vacía.');
        }
        if (mb_strlen($titulo) > 255) {
            $notas  = trim($texto . "\n\n" . $notas);
            $titulo = mb_substr($titulo, 0, 254) . '…';
        }
        $nivel = isset(self::NIVELES[$nivel]) ? $nivel : 1;

        return (int) $this->tareas->insert([
            'titulo'    => $titulo,
            'notas'     => trim($notas) !== '' ? trim($notas) : null,
            'nivel'     => $nivel,
            'orden'     => $this->primero('orden'),
            'hoy_desde' => $hoy ? date('Y-m-d') : null,
            'orden_hoy' => $hoy ? $this->primero('orden_hoy') : 0,
        ], true);
    }

    /**
     * Cambia lo que venga en $datos: titulo, notas, nivel, hoy, estrella, hecha, avisar.
     * Al cambiar de lista entra arriba; repetir el valor que ya tenía no la mueve.
     */
    public function cambiar(int $id, array $datos): void
    {
        $t = $this->una($id) ?? throw new \InvalidArgumentException('Esa tarea ya no existe.');
        $c = [];

        if (array_key_exists('titulo', $datos)) {
            $titulo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $datos['titulo'])), 0, 255);
            if ($titulo !== '') {
                $c['titulo'] = $titulo;
            }
        }
        if (array_key_exists('notas', $datos)) {
            $notas      = trim(str_replace("\r\n", "\n", (string) $datos['notas']));
            $c['notas'] = $notas !== '' ? $notas : null;
        }
        if (array_key_exists('nivel', $datos) && isset(self::NIVELES[(int) $datos['nivel']]) && (int) $datos['nivel'] !== (int) $t['nivel']) {
            $c['nivel'] = (int) $datos['nivel'];
            $c['orden'] = $this->primero('orden');
        }
        // «hoy» puede venir con la fecha que ya tenía (deshacer): así no pierde los días que llevaba
        $desde = preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($datos['hoy'] ?? '')) === 1 ? min((string) $datos['hoy'], date('Y-m-d')) : null;
        $hoy   = $desde !== null || self::si($datos['hoy'] ?? false);
        if (array_key_exists('hoy', $datos) && $hoy !== ($t['hoy_desde'] !== null)) {
            $c['hoy_desde'] = $hoy ? ($desde ?? date('Y-m-d')) : null;
            $c += $hoy ? ['orden_hoy' => $this->primero('orden_hoy')] : ['orden' => $this->primero('orden')];
        }
        if (array_key_exists('estrella', $datos)) {
            $c['estrella'] = (int) self::si($datos['estrella']);
        }
        if (array_key_exists('hecha', $datos) && self::si($datos['hecha']) !== ($t['hecha_at'] !== null)) {
            $c['hecha_at'] = self::si($datos['hecha']) ? date('Y-m-d H:i:s') : null;
        }
        if (array_key_exists('avisar', $datos)) {
            $c['avisar_at']  = self::fechaAviso((string) $datos['avisar']);
            $c['avisada_at'] = null;
        }

        if ($c) {
            $this->tareas->update($id, $c);
        }
    }

    /** $cuanto: '1h' o 'manana' (a la misma hora a la que estaba puesto el aviso). */
    public function posponer(int $id, string $cuanto): string
    {
        $t    = $this->una($id) ?? throw new \InvalidArgumentException('Esa tarea ya no existe.');
        $hora = $t['avisar_at'] ? substr($t['avisar_at'], 11, 5) : self::HORA_AVISO;
        $a    = $cuanto === 'manana' ? date('Y-m-d', strtotime('+1 day')) . ' ' . $hora : date('Y-m-d H:i', strtotime('+1 hour'));
        $this->cambiar($id, ['avisar' => $a]);

        return $a;
    }

    /** @param list<int|string> $ids en el orden en que se ven */
    public function ordenar(string|int $lista, array $ids): void
    {
        $campo = $lista === 'hoy' ? 'orden_hoy' : 'orden';
        $db    = db_connect();
        $db->transStart();
        foreach (array_values($ids) as $i => $id) {
            $db->table('tareas')->where('id', (int) $id)->update([$campo => $i + 1]);
        }
        $db->transComplete();
    }

    public function borrar(int $id): void
    {
        $this->tareas->delete($id);
    }

    public function restaurar(int $id): void
    {
        db_connect()->table('tareas')->where('id', $id)->update(['deleted_at' => null]);
    }

    // ---------------------------------------------------------------- pasos

    /** Varias líneas = varios pasos. Van al final: son una secuencia. */
    public function anadirPasos(int $tareaId, string $texto): void
    {
        if ($this->una($tareaId) === null) {
            throw new \InvalidArgumentException('Esa tarea ya no existe.');
        }
        $orden = (int) ($this->pasos->selectMax('orden')->where('tarea_id', $tareaId)->first()['orden'] ?? 0);
        foreach (preg_split('/\R/u', $texto) as $linea) {
            if (($linea = trim($linea)) !== '') {
                $this->pasos->insert(['tarea_id' => $tareaId, 'texto' => mb_substr($linea, 0, 500), 'orden' => ++$orden]);
            }
        }
    }

    public function cambiarPaso(int $id, array $datos): void
    {
        $c = [];
        if (array_key_exists('texto', $datos) && trim((string) $datos['texto']) !== '') {
            $c['texto'] = mb_substr(trim((string) $datos['texto']), 0, 500);
        }
        if (array_key_exists('hecho', $datos)) {
            $c['hecho_at'] = self::si($datos['hecho']) ? date('Y-m-d H:i:s') : null;
        }
        if ($c) {
            $this->pasos->update($id, $c);
        }
    }

    public function borrarPaso(int $id): void
    {
        $this->pasos->delete($id);
    }

    public function ordenarPasos(int $tareaId, array $ids): void
    {
        $db = db_connect();
        $db->transStart();
        foreach (array_values($ids) as $i => $id) {
            $db->table('tareas_pasos')->where('id', (int) $id)->where('tarea_id', $tareaId)->update(['orden' => $i + 1]);
        }
        $db->transComplete();
    }

    // ---------------------------------------------------------------- notas

    /**
     * Convierte una nota en tarea y la archiva. El texto completo va a las notas de
     * la tarea si no cabe entero en el título. Null si la nota ya era una tarea viva.
     */
    public function desdeNota(array $nota, int $nivel = 1, bool $hoy = false, string $titulo = ''): ?int
    {
        if (! empty($nota['tarea_id']) && $this->una((int) $nota['tarea_id'])) {
            return null;
        }
        $texto  = trim($nota['texto']);
        $titulo = trim($titulo) !== '' ? trim($titulo) : trim(strtok($texto, "\n"));

        $db = db_connect();
        $db->transStart();
        $id = $this->crear(mb_substr($titulo, 0, 255), $nivel, $hoy, $titulo === $texto && mb_strlen($texto) <= 255 ? '' : $texto);
        (new NotaModel())->update($nota['id'], ['tarea_id' => $id, 'archivada_at' => date('Y-m-d H:i:s')]);
        $db->transComplete();
        if (! $db->transStatus()) {
            throw new \RuntimeException('No se ha podido crear la tarea. La nota sigue ahí.');
        }

        return $id;
    }

    // ---------------------------------------------------------------- avisos

    /**
     * Avisos cuya hora ha llegado. Los marca como avisados al cogerlos, para que dos
     * ejecuciones a la vez no avisen dos veces; si no sale por ningún sitio, soltarAviso().
     */
    public function cogerAvisos(): array
    {
        $db       = db_connect();
        $vencidos = $this->tareas->where('avisar_at <=', date('Y-m-d H:i:s'))->where('avisada_at', null)->where('hecha_at', null)->orderBy('avisar_at')->findAll();

        return array_values(array_filter($vencidos, static function (array $t) use ($db) {
            $db->table('tareas')->where('id', $t['id'])->where('avisada_at', null)->update(['avisada_at' => date('Y-m-d H:i:s')]);

            return $db->affectedRows() === 1;
        }));
    }

    public function soltarAviso(int $id): void
    {
        $this->tareas->update($id, ['avisada_at' => null]);
    }

    /** «2026-12-30T10:00», «2026-12-30 10:00» o «2026-12-30» (entonces, a las 9). Vacío = sin aviso. */
    private static function fechaAviso(string $texto): ?string
    {
        $texto = str_replace('T', ' ', trim($texto));
        if ($texto === '') {
            return null;
        }
        if (strlen($texto) === 10) {
            $texto .= ' ' . self::HORA_AVISO;
        }
        $f = \DateTime::createFromFormat('!Y-m-d H:i', substr($texto, 0, 16));
        if (! $f || $f->format('Y-m-d H:i') !== substr($texto, 0, 16)) {
            throw new \InvalidArgumentException('Esa fecha de aviso no vale.');
        }

        return $f->format('Y-m-d H:i:s');
    }

    /** Un puesto por delante de todas (incluye hechas y borradas: así nunca se repite al recuperarlas). */
    private function primero(string $campo): int
    {
        return (int) (db_connect()->table('tareas')->selectMin($campo, 'm')->get()->getRow('m') ?? 1) - 1;
    }

    private static function si(mixed $v): bool
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }
}
