<?php

namespace App\Services;

use App\Models\SiloEventoModel;
use App\Models\SiloFicheroModel;
use App\Models\SiloTareaModel;
use App\Models\SiloUbicacionModel;
use App\Models\SiloUnidadBucketModel;
use App\Models\SiloUnidadModel;

/**
 * Propagación física (Fase 3, docs/silo-ingesta-propagacion.md): qué tiene
 * que haber en cada unidad de copia y qué se hizo de verdad. El agente
 * (`silo --copiar` / `silo --renombrar`) pide el plan de un USB, lo
 * reconcilia contra lo que encuentra en el disco **por ID de negocio** —
 * nunca por el nombre completo, que es justo lo que puede haber cambiado en
 * el Maestro — y devuelve el resultado aquí.
 *
 * Dos clases de destino:
 *   · Copia 2/3 (USB de nivel 2 por año, nivel 3 por categoría): lo que
 *     dicen sus filas de `silo_ubicaciones`, con el nombre
 *     `{cubo}/{fecha … [id]}` (SiloService::nombreEnCopia()).
 *   · Espejo de un Maestro (`silo_unidades.espejo_de`): todas las carpetas
 *     de Copia 1 de ese Maestro, con el mismo nombre exacto y en la raíz.
 *     No tiene filas propias en `silo_ubicaciones`; está al día si su
 *     `hash_origen` es el `hash_indice` actual del Maestro.
 */
class SiloCopiaService
{
    private SiloUnidadModel $unidadModel;
    private SiloUbicacionModel $ubicacionModel;
    private SiloFicheroModel $ficheroModel;
    private SiloTareaModel $tareaModel;
    private SiloEventoModel $eventoModel;
    private SiloUnidadBucketModel $bucketModel;
    private SiloService $silo;

    public function __construct()
    {
        helper('silo');
        $this->unidadModel    = new SiloUnidadModel();
        $this->ubicacionModel = new SiloUbicacionModel();
        $this->ficheroModel   = new SiloFicheroModel();
        $this->tareaModel     = new SiloTareaModel();
        $this->eventoModel    = new SiloEventoModel();
        $this->bucketModel    = new SiloUnidadBucketModel();
        $this->silo           = new SiloService();
    }

    public function esDestino(array $unidad): bool
    {
        return (int) $unidad['nivel'] !== 1 || $unidad['espejo_de'] !== null;
    }

    /**
     * Unidades que reciben copias, en el orden en que el agente las irá
     * pidiendo (espejos, luego nivel 2, luego nivel 3), con lo que les falta.
     */
    public function destinos(): array
    {
        $unidades = $this->unidadModel
            ->groupStart()->where('nivel !=', 1)->orWhere('espejo_de IS NOT NULL')->groupEnd()
            ->orderBy('nivel', 'ASC')->orderBy('espejo_de IS NULL', 'ASC', false)->orderBy('numero', 'ASC')
            ->findAll();

        return array_map(fn (array $u) => $this->resumenUnidad($u) + ['pendiente' => $this->pendiente($u)], $unidades);
    }

    /**
     * Lo que le falta a una unidad destino: carpetas por copiar (bytes) y
     * renombrados/movimientos encolados por cambios de nombre en el Maestro.
     *
     * @return array{al_dia: bool, piezas: int, bytes: int, renombrar: int}
     */
    public function pendiente(array $unidad): array
    {
        if ($unidad['espejo_de'] !== null) {
            $maestro = $this->unidadModel->find((int) $unidad['espejo_de']);
            $alDia   = $maestro && $maestro['hash_indice'] !== null && $unidad['hash_origen'] === $maestro['hash_indice'];

            return ['al_dia' => $alDia, 'piezas' => 0, 'bytes' => 0, 'renombrar' => 0];
        }

        $faltan    = $this->ubicacionModel->pendienteDeCopiarEnUnidad((int) $unidad['id']);
        $renombrar = count($this->reubicacionesQueTocan((int) $unidad['id']));

        return ['al_dia' => $faltan['piezas'] === 0 && $renombrar === 0] + $faltan + ['renombrar' => $renombrar];
    }

    /**
     * Lo que tiene que quedar en la unidad: una entrada por carpeta con su
     * ruta final, de dónde se copia (unidad Maestro + carpeta) y la lista
     * de ficheros esperada (nombre, tamaño, mtime) para comparar sin abrir
     * nada.
     */
    public function plan(array $unidad): array
    {
        $unidadId = (int) $unidad['id'];
        $items    = [];

        if ($unidad['espejo_de'] !== null) {
            $maestroId = (int) $unidad['espejo_de'];
            foreach ($this->ubicacionModel->deCopia1EnUnidad($maestroId) as $c1) {
                $items[] = [
                    'pieza_id'     => (int) $c1['pieza_id'],
                    'ubicacion_id' => null,
                    'id_negocio'   => $c1['id_negocio'],
                    'ruta'         => $c1['nombre_carpeta'],
                ];
            }
            $maestro    = $this->unidadModel->find($maestroId);
            $hashOrigen = $maestro['hash_indice'] ?? null;
        } else {
            $hashOrigen = null;
            $tareas     = $this->reubicacionesQueTocan($unidadId);

            foreach ($this->ubicacionModel->select('silo_ubicaciones.*, silo_piezas.id_negocio')
                ->join('silo_piezas', 'silo_piezas.id = silo_ubicaciones.pieza_id')
                ->where('silo_ubicaciones.unidad_id', $unidadId)->findAll() as $u) {
                $tarea = $tareas[(int) $u['id']] ?? null;
                unset($tareas[(int) $u['id']]);
                if ($tarea && ($tarea['datos']['unidad_destino_id'] ?? null) === null) {
                    $tarea = null; // cambió de cubo pero aún no hay USB con sitio: se queda como está
                }
                if ($tarea && (int) $tarea['datos']['unidad_destino_id'] !== $unidadId) {
                    continue; // se va a otro USB: aquí pasa a ser sobrante
                }
                $items[] = [
                    'pieza_id'     => (int) $u['pieza_id'],
                    'ubicacion_id' => (int) $u['id'],
                    'id_negocio'   => $u['id_negocio'],
                    'ruta'         => $tarea ? $tarea['datos']['hasta'] : $u['ruta_relativa'],
                ];
            }

            // Lo que llega de otro USB (cambió de cubo): aquí se copia de cero.
            foreach ($tareas as $ubicacionId => $tarea) {
                $pieza   = $this->ubicacionModel->select('silo_piezas.id_negocio')
                    ->join('silo_piezas', 'silo_piezas.id = silo_ubicaciones.pieza_id')
                    ->where('silo_ubicaciones.id', $ubicacionId)->first();
                $items[] = [
                    'pieza_id'     => (int) $tarea['datos']['pieza_id'],
                    'ubicacion_id' => $ubicacionId,
                    'id_negocio'   => $pieza['id_negocio'] ?? null,
                    'ruta'         => $tarea['datos']['hasta'],
                ];
            }
        }

        // Origen (Copia 1) y ficheros de todas las piezas de una vez.
        $piezaIds = array_column($items, 'pieza_id');
        $origenes = [];
        $ficheros = [];
        if ($piezaIds !== []) {
            foreach ($this->ubicacionModel->whereIn('pieza_id', $piezaIds)->where('copia', 1)->findAll() as $c1) {
                $origenes[(int) $c1['pieza_id']] = ['unidad_id' => (int) $c1['unidad_id'], 'ruta' => $c1['ruta_relativa']];
            }
            foreach ($this->ficheroModel->select('pieza_id, nombre, tamano_bytes, mtime')->whereIn('pieza_id', $piezaIds)->findAll() as $f) {
                $ficheros[(int) $f['pieza_id']][] = [
                    'nombre'       => $f['nombre'],
                    'tamano_bytes' => $f['tamano_bytes'] !== null ? (int) $f['tamano_bytes'] : null,
                    'mtime'        => $f['mtime'] !== null ? (int) $f['mtime'] : null,
                ];
            }
        }

        $maestros = [];
        foreach ($items as &$item) {
            $origen          = $origenes[$item['pieza_id']] ?? null;
            $item['origen']  = $origen;
            $item['ficheros'] = $ficheros[$item['pieza_id']] ?? [];
            if ($origen) {
                $maestros[$origen['unidad_id']] = true;
            }
        }
        unset($item);

        return [
            'unidad'      => $this->resumenUnidad($unidad) + ['fichero_control' => json_decode((string) $unidad['fichero_control'], true) ?: []],
            'maestros'    => array_map(
                fn (array $m) => $this->resumenUnidad($m),
                $maestros ? $this->unidadModel->whereIn('id', array_keys($maestros))->findAll() : []
            ),
            'hash_origen' => $hashOrigen,
            'items'       => $items,
        ];
    }

    /**
     * Lo que hizo el agente en el disco:
     * `{ completas: [{pieza_id, ubicacion_id, ruta}], faltan: [{pieza_id, ruta, motivo}],
     *    sobrantes: [ruta], errores: [{ruta, error}], renombradas: int,
     *    copiados_bytes: int, hash_origen? }`.
     * Cada carpeta completa queda con su ruta real y `copiado_en`, y cierra
     * el renombrado/movimiento que tuviera pendiente.
     */
    public function registrarResultado(array $unidad, array $body): array
    {
        $unidadId = (int) $unidad['id'];
        $ahora    = date('Y-m-d H:i:s');
        $hechas   = 0;

        foreach ((array) ($body['completas'] ?? []) as $c) {
            $ubicacionId = (int) ($c['ubicacion_id'] ?? 0);
            if (!$ubicacionId) {
                continue; // espejo: sin filas propias
            }
            $ubicacion = $this->ubicacionModel->find($ubicacionId);
            if (!$ubicacion) {
                continue;
            }
            $this->ubicacionModel->update($ubicacionId, [
                'unidad_id'     => $unidadId,
                'ruta_relativa' => (string) $c['ruta'],
                'copiado_en'    => $ahora,
            ]);
            $tarea = $this->tareaModel->reubicacionPendienteDeUbicacion($ubicacionId);
            if ($tarea) {
                $this->tareaModel->marcarResultado((int) $tarea['id'], ['hecha_por' => 'agente', 'ruta' => (string) $c['ruta']]);
            }
            $hechas++;
        }

        // Avance parcial durante la pasada (`silo --copiar` avisa tras cada
        // carpeta copiada): solo marca las completas, sin evento ni resumen;
        // el informe entero llega al terminar el USB.
        if (!empty($body['parcial'])) {
            return ['ok' => true, 'marcadas' => $hechas];
        }

        $faltan    = (array) ($body['faltan'] ?? []);
        $errores   = (array) ($body['errores'] ?? []);
        $sobrantes = (array) ($body['sobrantes'] ?? []);

        foreach ($errores as $e) {
            $this->eventoModel->registrar('copia_error', [
                'unidad_id'  => $unidadId,
                'referencia' => (string) ($e['ruta'] ?? ''),
                'detalle'    => (string) ($e['error'] ?? ''),
            ]);
        }
        foreach ($sobrantes as $ruta) {
            $this->eventoModel->registrar('copia_sobrante', [
                'unidad_id'  => $unidadId,
                'referencia' => (string) $ruta,
                'detalle'    => 'Carpeta en el disco que ya no le toca a esta unidad (borrada o renombrada a otro cubo en el Maestro). Se borra con silo --copiar --purgar.',
            ]);
        }

        $espejoAlDia = false;
        if ($unidad['espejo_de'] !== null && $faltan === [] && $errores === [] && !empty($body['hash_origen'])) {
            $this->unidadModel->update($unidadId, ['hash_origen' => (string) $body['hash_origen']]);
            $espejoAlDia = true;
        }

        $resumen = sprintf(
            '%d carpeta(s) al día, %d renombrada(s), %s copiado(s), %d sin completar, %d sobrante(s), %d error(es).',
            $unidad['espejo_de'] !== null ? count((array) ($body['completas'] ?? [])) : $hechas,
            (int) ($body['renombradas'] ?? 0),
            ($body['copiados_bytes'] ?? 0) ? silo_formatear_tamano((int) $body['copiados_bytes']) : '0 B',
            count($faltan),
            count($sobrantes),
            count($errores)
        );
        $this->eventoModel->registrar('copia', ['unidad_id' => $unidadId, 'detalle' => $resumen]);

        return ['ok' => true, 'resumen' => $resumen, 'espejo_al_dia' => $espejoAlDia, 'pendiente' => $this->pendiente($this->unidadModel->find($unidadId))];
    }

    /**
     * Renombrados/movimientos pendientes que afectan a esta unidad (la
     * carpeta está aquí, o tiene que llegar aquí), por ubicacion_id.
     */
    private function reubicacionesQueTocan(int $unidadId): array
    {
        $out = [];
        foreach ($this->tareaModel->whereIn('tipo', SiloTareaModel::TIPOS_REUBICACION)
            ->whereIn('estado', ['pendiente', 'en_curso'])->findAll() as $t) {
            $t['datos'] = json_decode((string) $t['payload'], true) ?: [];
            if ((int) $t['unidad_id'] === $unidadId || (int) ($t['datos']['unidad_destino_id'] ?? 0) === $unidadId) {
                $out[(int) ($t['datos']['ubicacion_id'] ?? 0)] = $t;
            }
        }

        return $out;
    }

    /**
     * Lo que se deja sin llenar en cada disco al medirlo: ficheros de
     * control (manifiesto, réplica del catálogo), el redondeo por clúster
     * de exFAT/FAT (cada fichero ocupa clústeres enteros) y algo de aire.
     * 512 MB + 1 % del total: ~1,1 GB en un USB de 64, ~5,5 GB en 500.
     */
    public const RESERVA_FIJA_BYTES = 512 * 1024 * 1024;
    public const RESERVA_PROPORCION = 0.01;

    public static function capacidadUtil(int $totalBytes): int
    {
        return max(0, $totalBytes - self::RESERVA_FIJA_BYTES - (int) round($totalBytes * self::RESERVA_PROPORCION));
    }

    /** Marca de un nº de serie que comparten dos USB distintos (los baratos lo traen repetido de fábrica). */
    private const SERIE_REPETIDA = 'repetida:';

    /**
     * Por qué este disco NO parece el de esta unidad (o, con `$unidad` null,
     * por qué no parece un disco nuevo). Vacío = se puede vincular sin más.
     *   · Su nº de serie ya es el de otra unidad.
     *   · La unidad ya tiene otro disco.
     *   · El tamaño no cuadra con el de la etiqueta (S256-1 = 256 GB) o, si
     *     la etiqueta no lo dice, con la capacidad que consta.
     *   · Lo que lleva dentro no es lo que se copió en esa unidad.
     * Si el nº de serie es el que ya tenía la unidad, es su disco (quizá
     * formateado) y no se mira nada más.
     *
     * @param string[] $ids         IDs de negocio de las carpetas que hay en el disco
     * @param bool     $llevaFichero el disco trae el `.silo_unit.json` de esta unidad
     *
     * @return array{conflictos: string[], otra_unidad: ?string}
     */
    public function conflictosVinculo(?array $unidad, string $etiqueta, int $totalBytes, ?string $serieDisco, array $ids, bool $llevaFichero): array
    {
        $registrada = $unidad['serie_disco'] ?? null;
        if ($registrada !== null && $serieDisco !== null && in_array($registrada, [$serieDisco, self::SERIE_REPETIDA . $serieDisco], true)) {
            return ['conflictos' => [], 'otra_unidad' => null];
        }

        $nombre     = $etiqueta !== '' ? $etiqueta : 'esta unidad';
        $conflictos = [];

        $otra = $serieDisco !== null ? $this->otraUnidadConSerie($serieDisco, $unidad) : null;
        if ($otra) {
            $conflictos[] = 'Este disco ya está dado de alta como ' . $this->nombreDe($otra) . ' (mismo nº de serie).';
        }

        if ($registrada !== null) {
            $conflictos[] = "{$nombre} ya tiene otro disco, con distinto nº de serie.";
        } elseif ($unidad !== null && $unidad['vinculada_en'] !== null && !$llevaFichero) {
            $conflictos[] = "{$nombre} ya tiene un disco dado de alta el " . date('d/m/Y H:i', strtotime($unidad['vinculada_en'])) . '.';
        }

        if (preg_match('/^[a-z]+(\d+)-\d+$/i', $etiqueta, $m) && (int) $m[1] > 0) {
            $proporcion = $totalBytes / ((int) $m[1] * 1e9);
            $esperado   = $m[1] . ' GB';
        } elseif (!empty($unidad['capacidad_bytes'])) {
            $proporcion = self::capacidadUtil($totalBytes) / (int) $unidad['capacidad_bytes'];
            $esperado   = silo_formatear_tamano((int) $unidad['capacidad_bytes']) . ' útiles';
        } else {
            $proporcion = 1;
            $esperado   = '';
        }
        if ($proporcion < 0.85 || $proporcion > 1.15) {
            $conflictos[] = 'El tamaño no cuadra: el disco es de ' . round($totalBytes / 1e9) . " GB y {$nombre} es de {$esperado}.";
        }

        if ($unidad !== null && $unidad['espejo_de'] === null) {
            $copiadas = $this->copiadasPorUnidad((int) $unidad['nivel']);
            $suyas    = $copiadas[(int) $unidad['id']] ?? [];
            $propias  = count(array_intersect($suyas, $ids));
            if ($suyas !== [] && $propias === 0) {
                $conflictos[] = "Constan " . count($suyas) . " carpeta(s) copiadas en {$nombre} y en este disco no está ninguna"
                    . ($ids === [] ? ' (no tiene carpetas de Silo).' : '.');
            }
            foreach ($copiadas as $id => $deOtra) {
                $n = $id !== (int) $unidad['id'] ? count(array_intersect($deOtra, $ids)) : 0;
                if ($n > $propias) {
                    $conflictos[] = "Lleva {$n} carpeta(s) que constan copiadas en " . $this->nombreDe($this->unidadModel->find($id)) . ", y solo {$propias} de {$nombre}.";
                }
            }
        }

        return ['conflictos' => $conflictos, 'otra_unidad' => $otra ? $this->nombreDe($otra) : null];
    }

    private function nombreDe(array $unidad): string
    {
        return $unidad['etiqueta'] ?: "Nivel {$unidad['nivel']} #{$unidad['numero']}";
    }

    private function otraUnidadConSerie(string $serieDisco, ?array $unidad): ?array
    {
        if ($unidad !== null) {
            $this->unidadModel->where('id !=', (int) $unidad['id']);
        }

        return $this->unidadModel->where('serie_disco', $serieDisco)->first();
    }

    /** @return array<int, string[]> unidad => IDs de negocio de lo que consta copiado de verdad en ella */
    private function copiadasPorUnidad(int $nivel): array
    {
        $out = [];
        foreach ($this->ubicacionModel->select('silo_ubicaciones.unidad_id, silo_piezas.id_negocio')
            ->join('silo_piezas', 'silo_piezas.id = silo_ubicaciones.pieza_id')
            ->join('silo_unidades', 'silo_unidades.id = silo_ubicaciones.unidad_id')
            ->where('silo_unidades.nivel', $nivel)
            ->where('silo_ubicaciones.copiado_en IS NOT NULL')->findAll() as $f) {
            $out[(int) $f['unidad_id']][] = (string) $f['id_negocio'];
        }

        return $out;
    }

    /**
     * Vincula el disco físico conectado a esta unidad (`silo --alta`): su
     * capacidad útil medida pasa a ser la que usa el reparto y la unidad
     * entra en el reparto y en `silo --copiar`. Rellena la identificación
     * física con la etiqueta y el nº de serie del volumen solo si estaba
     * vacía (no pisa lo escrito a mano). Avisa si lo que ya le asignó el
     * reparto no cabe en el disco real. Guarda también el nº de serie del
     * aparato: si era el de otra unidad, esa se queda sin disco (hasta que
     * se conecte el suyo), salvo `$serieRepetida` (dos USB distintos con el
     * mismo nº), que lo anota como no fiable en las dos.
     * Las comprobaciones van antes, en conflictosVinculo().
     *
     * @return array{unidad: array, capacidad_bytes: int, antes_bytes: ?int, usado_bytes: int, no_cabe: bool, fichero_control: array}
     */
    public function vincular(array $unidad, int $totalBytes, ?string $etiquetaVolumen, ?string $serie, ?string $serieDisco = null, bool $serieRepetida = false): array
    {
        $util  = self::capacidadUtil($totalBytes);
        $antes = $unidad['capacidad_bytes'] !== null ? (int) $unidad['capacidad_bytes'] : null;
        $datos = ['capacidad_bytes' => $util, 'vinculada_en' => date('Y-m-d H:i:s')];

        // Mismo disco con el nº ya marcado como repetido: se conserva la marca.
        $serieRepetida = $serieRepetida || ($serieDisco !== null && ($unidad['serie_disco'] ?? null) === self::SERIE_REPETIDA . $serieDisco);
        $datos['serie_disco'] = $serieDisco !== null && $serieRepetida ? self::SERIE_REPETIDA . $serieDisco : $serieDisco;

        $otra = $serieDisco !== null ? $this->otraUnidadConSerie($serieDisco, $unidad) : null;
        if ($otra) {
            $this->unidadModel->update((int) $otra['id'], $serieRepetida
                ? ['serie_disco' => self::SERIE_REPETIDA . $serieDisco]
                : ['serie_disco' => null, 'vinculada_en' => null]);
        }

        if (trim((string) ($unidad['identificacion_fisica'] ?? '')) === '') {
            $partes = [];
            if ($etiquetaVolumen) {
                $partes[] = 'Volumen «' . $etiquetaVolumen . '»';
            }
            if ($serie) {
                $partes[] = 'nº de serie del volumen ' . $serie;
            }
            $partes[] = round($totalBytes / 1e9, 1) . ' GB reales';
            $datos['identificacion_fisica'] = implode(' · ', $partes);
        }

        $this->unidadModel->update((int) $unidad['id'], $datos);
        $usado = $this->ubicacionModel->sumaTamanoPorUnidad((int) $unidad['id']);
        $unidad = $this->unidadModel->find((int) $unidad['id']);

        return [
            'unidad'          => $this->resumenUnidad($unidad),
            'capacidad_bytes' => $util,
            'antes_bytes'     => $antes,
            'usado_bytes'     => $usado,
            'no_cabe'         => $usado > $util,
            'fichero_control' => json_decode((string) $unidad['fichero_control'], true) ?: [],
        ];
    }

    /**
     * Alta de una unidad de copia desde el agente, con su disco delante
     * (`silo --alta`): crea la unidad y la vincula a ese disco en el mismo
     * paso. Nivel 2 (año), 3 (temática; `agrupador` opcional = solo esa
     * categoría) o espejo de un Maestro (`espejo_de`, nivel 1).
     *
     * @return array{error?: string}|array
     */
    public function darDeAlta(int $nivel, string $etiqueta, ?string $agrupador, ?int $espejoDe, ?string $tipoFisico, int $totalBytes, ?string $etiquetaVolumen, ?string $serie, ?string $serieDisco = null, bool $serieRepetida = false): array
    {
        if ($espejoDe !== null) {
            $maestro = $this->unidadModel->find($espejoDe);
            if (!$maestro || (int) $maestro['nivel'] !== 1 || $maestro['espejo_de'] !== null) {
                return ['error' => 'La unidad de la que sería espejo no es un Maestro.'];
            }
            $nivel = 1;
        } elseif (!in_array($nivel, [2, 3], true)) {
            return ['error' => 'Nivel inválido: 2 (año), 3 (temática) o espejo de un Maestro.'];
        }

        if ($etiqueta === '') {
            return ['error' => 'Falta la etiqueta.'];
        }
        if ($this->unidadModel->where('etiqueta', $etiqueta)->countAllResults() > 0) {
            return ['error' => "Ya hay una unidad con la etiqueta «{$etiqueta}»."];
        }
        if (!in_array($tipoFisico, ['usb', 'hdd_interno', 'hdd_externo'], true)) {
            $tipoFisico = 'usb';
        }
        $agrupador = $nivel === 3 && $agrupador ? $this->silo->slugify($agrupador) : null;

        $nueva = $this->silo->crearUnidad($nivel, $etiqueta, $agrupador, null, null, $tipoFisico);
        if ($espejoDe !== null) {
            $this->unidadModel->update((int) $nueva['id'], ['espejo_de' => $espejoDe]);
        }

        return $this->vincular($this->unidadModel->find((int) $nueva['id']), $totalBytes, $etiquetaVolumen, $serie, $serieDisco, $serieRepetida);
    }

    private function resumenUnidad(array $u): array
    {
        return [
            'unidad_id'       => (int) $u['id'],
            'nivel'           => (int) $u['nivel'],
            'numero'          => (int) $u['numero'],
            'etiqueta'        => $u['etiqueta'],
            'espejo_de'       => $u['espejo_de'] !== null ? (int) $u['espejo_de'] : null,
            'capacidad_bytes' => $u['capacidad_bytes'] !== null ? (int) $u['capacidad_bytes'] : null,
            'vinculada'       => ($u['vinculada_en'] ?? null) !== null,
            'ruta_montaje'    => $u['ruta_montaje'],
            'buckets'         => $this->silo->comprimirAnios($this->bucketModel->bucketsDe((int) $u['id'])),
        ]
        // Sin la columna (falta `spark migrate`) no va la clave: así el
        // agente sabe que no puede comprobar los discos y no da altas.
        + (array_key_exists('serie_disco', $u) ? ['serie_disco' => $u['serie_disco']] : []);
    }
}
