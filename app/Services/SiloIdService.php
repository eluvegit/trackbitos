<?php

namespace App\Services;

use App\Models\SiloIdModel;
use App\Models\SiloPiezaModel;
use App\Models\SiloUbicacionModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Los ID de Silo (`AAnnnn`: año en que se mete + cuenta): cuál toca, cuáles
 * están reservados desde /silo/nueva y qué pasó con los que no tienen
 * carpeta. Un ID usado no se vuelve a dar: quedan restos suyos en los USB y
 * en las copias web, y el agente reconoce las carpetas por ese número.
 */
class SiloIdService
{
    /** Más seguidos que esto y sin nada apuntado: es un número mal puesto, no sesiones borradas. */
    private const TRAMO = 20;

    /** Que quepa, con los nombres de los ficheros, en los 260 caracteres de ruta de Windows. */
    private const LARGO_NOMBRE = 160;

    private SiloIdModel $ids;
    private SiloPiezaModel $piezas;

    public function __construct()
    {
        $this->ids    = new SiloIdModel();
        $this->piezas = new SiloPiezaModel();
    }

    /** El código puede llegar al servidor antes que la migración: un escaneo no debe fallar por eso. */
    public function listo(): bool
    {
        return $this->ids->db->tableExists('silo_ids');
    }

    /** El ID más alto usado este año, con los reservados y los de baja; null si no hay ninguno. */
    public function ultimo(?string $anio = null): ?int
    {
        $anio ??= date('y');
        $max = $this->piezas->ultimoIdDelAnio($anio) ?? 0;
        if ($this->listo()) {
            $fila = $this->ids->select('MAX(id_negocio) AS m')->like('id_negocio', $anio, 'after')->first();
            $max  = max($max, (int) ($fila['m'] ?? 0));
        }

        return $max ?: null;
    }

    public function siguiente(): string
    {
        return (string) (($this->ultimo() ?? (int) (date('y') . '0000')) + 1);
    }

    /**
     * Nombre de carpeta (sin el ID) a partir del formulario, o los errores
     * por campo. El orden es el que lee SiloService::parsearNombreCarpeta().
     *
     * @return array{nombre: string, errores: array<string, string>, datos: array}
     */
    public function montar(array $d): array
    {
        helper('silo');
        $limpio = static fn ($v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));
        $errores = [];

        $tipo  = $limpio($d['fecha_tipo'] ?? '');
        $valor = $limpio($d['fecha_' . $tipo] ?? '');
        $fecha = match ($tipo) {
            'dia'   => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1] . $m[2] . $m[3] : null,
            'mes'   => preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $valor, $m) ? $m[1] . $m[2] : null,
            'anio'  => preg_match('/^\d{4}$/', $valor) ? $valor : null,
            'nada'  => 'sinfecha',
            default => null,
        };
        if ($fecha === null) {
            $errores['fecha'] = 'Pon la fecha de la sesión, o marca «No lo sé».';
        } elseif ($fecha !== 'sinfecha' && ((int) substr($fecha, 0, 4) < 1900 || substr($fecha, 0, 4) > date('Y'))) {
            $errores['fecha'] = 'Revisa el año.';
        }

        $datos = ['fecha_tipo' => $tipo, 'fecha_' . $tipo => $valor];
        foreach (['categoria', 'tema', 'lugar'] as $c) {
            $datos[$c] = $limpio($d[$c] ?? '');
            if (str_contains($datos[$c], ',')) {
                $errores[$c] = 'Sin comas: la coma separa los campos del nombre.';
            }
        }
        if ($datos['categoria'] === '') {
            $errores['categoria'] = 'Elige una categoría.';
        }
        $datos['tema'] = silo_nombre_sin_contenido($datos['tema']);
        if ($datos['tema'] === '') {
            $errores['tema'] = 'Di qué es.';
        }

        $datos['contenido'] = array_values(array_intersect(['Fotos', 'Vídeos', 'Montajes'], (array) ($d['contenido'] ?? [])));
        $datos['personas']  = implode(', ', array_filter(array_map($limpio, explode(',', (string) ($d['personas'] ?? '')))));
        $datos['origen']    = trim($limpio($d['origen'] ?? ''), "\"' ");

        $tema   = $datos['tema'] . ($datos['contenido'] ? ' (' . implode(' + ', $datos['contenido']) . ')' : '');
        $campos = [$datos['categoria'], $tema, $datos['lugar'], ...($datos['personas'] !== '' ? explode(', ', $datos['personas']) : [])];
        while (end($campos) === '') {
            array_pop($campos);
        }
        $nombre = $fecha . ' ' . implode(', ', $campos);

        foreach (['categoria', 'tema', 'lugar', 'personas'] as $c) {
            if (preg_match('#[\\\\/:*?"<>|\x00-\x1f]#', $datos[$c])) {
                $errores[$c] = 'Windows no admite \ / : * ? " < > | en el nombre de una carpeta.';
            }
        }
        if (str_ends_with($nombre, '.')) {
            $errores['personas'] ??= 'El nombre no puede acabar en punto.';
        }
        if (mb_strlen($nombre) > self::LARGO_NOMBRE) {
            $errores['tema'] ??= 'El nombre sale demasiado largo (' . mb_strlen($nombre) . ' letras, máximo ' . self::LARGO_NOMBRE . '). Acorta el tema o quita personas.';
        }

        return ['nombre' => $nombre, 'errores' => $errores, 'datos' => $datos];
    }

    /** Reserva el siguiente ID con ese nombre (sin ID) y lo devuelve. */
    public function reservar(string $nombre, array $datos): string
    {
        for ($i = 0; $i < 5; $i++) {
            $id = $this->siguiente();
            try {
                $this->ids->insert([
                    'id_negocio' => $id, 'estado' => 'reservado', 'nombre' => $id . ' ' . $nombre,
                    'datos'      => json_encode($datos, JSON_UNESCAPED_UNICODE),
                ]);

                return $id;
            } catch (DatabaseException $e) {
                if (! str_contains($e->getMessage(), 'Duplicate')) {   // otra pestaña se lo ha llevado: el siguiente
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('No se ha podido reservar un ID.');
    }

    /** Reserva con sus datos y, si ya se catalogó, la pieza (`pieza_id`). */
    public function reserva(string $id): ?array
    {
        $fila = $this->ids->where('id_negocio', $id)->where('estado', 'reservado')->first();
        if (! $fila) {
            return null;
        }
        $pieza = $this->piezas->where('id_negocio', $id)->first();

        return ['datos' => json_decode((string) $fila['datos'], true) ?: [], 'pieza_id' => $pieza ? (int) $pieza['id'] : null] + $fila;
    }

    public function corregirReserva(array $reserva, string $nombre, array $datos): void
    {
        $this->ids->update($reserva['id'], [
            'nombre' => $reserva['id_negocio'] . ' ' . $nombre,
            'datos'  => json_encode($datos, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** Si era el último número se libera; si no, queda explicado como hueco. */
    public function anularReserva(array $reserva): void
    {
        if ((int) $reserva['id_negocio'] === $this->ultimo(substr($reserva['id_negocio'], 0, 2))) {
            $this->ids->delete($reserva['id']);

            return;
        }
        $this->ids->update($reserva['id'], ['estado' => 'baja', 'motivo' => 'Reservado y no usado', 'baja_en' => date('Y-m-d H:i:s')]);
    }

    /** Reservas que aún no están en el catálogo. */
    public function reservadas(): array
    {
        if (! $this->listo()) {
            return [];
        }

        return $this->ids->select('silo_ids.*')->join('silo_piezas p', 'p.id_negocio = silo_ids.id_negocio', 'left')
            ->where('silo_ids.estado', 'reservado')->where('p.id', null)->orderBy('silo_ids.id_negocio', 'ASC')->findAll();
    }

    /** Llamar ANTES de borrar la pieza: apunta su nombre y en qué USB estaba copiada. */
    public function registrarBaja(int $piezaId): void
    {
        $pieza = $this->listo() ? $this->piezas->find($piezaId) : null;
        if (! $pieza) {
            return;
        }
        $copias = [];
        foreach ((new SiloUbicacionModel())->deLaPieza($piezaId) as $u) {
            if ((int) $u['copia'] !== 1 && $u['copiado_en'] !== null) {
                $copias[] = $u['unidad_etiqueta'] ?: 'Nivel ' . (int) $u['nivel'] . ' #' . (int) $u['numero'];
            }
        }
        $fila = [
            'id_negocio' => $pieza['id_negocio'], 'estado' => 'baja', 'nombre' => $pieza['nombre_carpeta'],
            'copias'     => $copias ? mb_substr(implode(', ', $copias), 0, 500) : null, 'motivo' => null, 'baja_en' => date('Y-m-d H:i:s'),
        ];
        $antes = $this->ids->where('id_negocio', $pieza['id_negocio'])->first();
        $antes ? $this->ids->update($antes['id'], $fila) : $this->ids->insert($fila);
    }

    /**
     * Números sin carpeta, del más alto al más bajo. `hasta` solo en los
     * tramos largos sin nada apuntado. Los de antes de existir esta tabla
     * sacan el nombre y la fecha de los avisos, si quedó alguno.
     *
     * @return list<array{id: string, hasta: ?string, nombre: ?string, copias: ?string, motivo: ?string, baja_en: ?string}>
     */
    public function huecos(): array
    {
        if (! $this->listo()) {
            return [];
        }
        $hay      = array_flip(array_column($this->piezas->select('id_negocio')->findAll(), 'id_negocio'));
        $apuntado = array_column($this->ids->findAll(), null, 'id_negocio');

        $max = [];
        foreach (array_keys($hay + $apuntado) as $id) {
            if (preg_match('/^\d{6}$/', (string) $id)) {
                $a       = intdiv((int) $id, 10000);
                $max[$a] = max($max[$a] ?? 0, (int) $id % 10000);
            }
        }

        $avisos = [];
        foreach ($this->ids->db->table('silo_eventos')->select('referencia, creado_en')->where('tipo', 'carpeta_desaparecida')->orderBy('id')->get()->getResultArray() as $e) {
            $avisos[strtok((string) $e['referencia'], ' ')] = $e;
        }

        $out = [];
        krsort($max);
        foreach ($max as $a => $tope) {
            $tramo = [];
            for ($n = $tope; $n >= 0; $n--) {
                $id = sprintf('%02d%04d', $a, $n);
                $f  = $apuntado[$id] ?? null;
                $e  = $avisos[$id] ?? null;
                if ($n > 0 && ! isset($hay[$id]) && ! $f && ! $e) {
                    $tramo[] = ['id' => $id, 'hasta' => null, 'nombre' => null, 'copias' => null, 'motivo' => null, 'baja_en' => null];
                    continue;
                }
                if (count($tramo) > self::TRAMO) {
                    $tramo = [['hasta' => $tramo[0]['id']] + end($tramo)];
                }
                array_push($out, ...$tramo);
                $tramo = [];
                if ($n > 0 && ! isset($hay[$id]) && ($f['estado'] ?? '') !== 'reservado') {
                    $out[] = [
                        'id' => $id, 'hasta' => null, 'nombre' => $f['nombre'] ?? $e['referencia'] ?? null, 'copias' => $f['copias'] ?? null,
                        'motivo' => $f['motivo'] ?? null, 'baja_en' => $f['baja_en'] ?? $e['creado_en'] ?? null,
                    ];
                }
            }
        }

        return $out;
    }

    public function sinExplicar(): int
    {
        return count(array_filter($this->huecos(), static fn ($h) => ($h['motivo'] ?? '') === ''));
    }

    /** Apunta por qué no hay carpeta con ese ID. Vacío = vuelve a «sin explicar». */
    public function explicar(string $id, string $motivo): bool
    {
        foreach ($this->huecos() as $h) {
            if ($h['id'] !== $id || $h['hasta'] !== null) {
                continue;
            }
            $motivo = mb_substr(trim($motivo), 0, 500) ?: null;
            $fila   = $this->ids->where('id_negocio', $id)->first();
            $fila
                ? $this->ids->update($fila['id'], ['motivo' => $motivo])
                : $this->ids->insert(['id_negocio' => $id, 'estado' => 'baja', 'nombre' => $h['nombre'], 'baja_en' => $h['baja_en'], 'motivo' => $motivo]);

            return true;
        }

        return false;
    }
}
