<?php

namespace App\Services;

use App\Models\PiezaPlacaVersionImagenModel;
use App\Models\PiezaPlacaVersionModel;
use App\Models\PiezaVersionModel;

/**
 * Deja las líneas de una placa como dice el proyecto de Chitubox, que ya
 * viene leído del navegador (piezas-chitubox.js). Lo que tenga algo escrito
 * a mano (notas, fallidas, partes, capturas) no se borra: se devuelve en
 * `conservadas` para que lo decida el usuario.
 */
class PiezaPlacaFichero
{
    private PiezaPlacaVersionModel $filas;
    private PiezaVersionModel $versiones;

    public function __construct()
    {
        $this->filas     = new PiezaPlacaVersionModel();
        $this->versiones = new PiezaVersionModel();
    }

    /**
     * @param list<array{variante_id: int, version?: ?int, cantidad: int}> $lineas lo que hay en el fichero
     * @param list<int> $quitar variantes apuntadas que no están en él
     *
     * @return array{antes: list<array>, conservadas: list<int>, sin_version: list<int>}
     */
    public function poner(int $placaId, array $lineas, array $quitar = []): array
    {
        $antes = $this->foto($placaId);

        $suyas = [];
        foreach ($this->filas->select('piezas_placas_versiones.*, ve.variante_id, ve.numero')
            ->join('piezas_versiones ve', 've.id = piezas_placas_versiones.version_id')
            ->where('placa_id', $placaId)->orderBy('piezas_placas_versiones.id')->findAll() as $f) {
            $suyas[(int) $f['variante_id']][] = $f;
        }

        $pedidas = [];
        foreach ($lineas as $l) {
            $n = min(999, (int) ($l['cantidad'] ?? 0));
            if ($n > 0) {
                $clave = (int) ($l['version'] ?? 0);
                $vid   = (int) ($l['variante_id'] ?? 0);
                $pedidas[$vid][$clave] = ($pedidas[$vid][$clave] ?? 0) + $n;
            }
        }

        $conservadas = $sinVersion = [];
        foreach ($pedidas as $vid => $porNumero) {
            $filas  = $suyas[$vid] ?? [];
            $deAqui = [];
            foreach ($porNumero as $numero => $n) {
                $version = $this->version($vid, $numero, $filas);
                if ($version === null) {
                    $sinVersion[] = $vid;

                    continue 2;
                }
                $deAqui[$version] = ($deAqui[$version] ?? 0) + $n;
            }

            // Primero las líneas que ya son de esa versión; las que sobren
            // sirven para la versión que falte, y así no pierden sus notas.
            $libres = array_values(array_filter($filas, static fn (array $f): bool => !isset($deAqui[(int) $f['version_id']])));
            foreach ($deAqui as $version => $n) {
                $mias = array_values(array_filter($filas, static fn (array $f): bool => (int) $f['version_id'] === $version));
                if ($mias === [] && $libres !== []) {
                    $mias = [array_shift($libres)];
                }
                if ($this->repartir($placaId, $version, $n, $mias)) {
                    $conservadas[] = $vid;
                }
            }
            foreach ($libres as $f) {
                if (!$this->borrar($f)) {
                    $conservadas[] = $vid;
                }
            }
        }

        foreach (array_diff(array_map('intval', $quitar), array_keys($pedidas)) as $vid) {
            foreach ($suyas[$vid] ?? [] as $f) {
                if (!$this->borrar($f)) {
                    $conservadas[] = $vid;
                }
            }
        }

        return ['antes' => $antes, 'conservadas' => array_values(array_unique($conservadas)), 'sin_version' => $sinVersion];
    }

    /** @return list<array{id: int, version_id: int, cantidad: int, fallidas: int}> */
    public function foto(int $placaId): array
    {
        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'], 'version_id' => (int) $f['version_id'],
            'cantidad' => (int) $f['cantidad'], 'fallidas' => (int) $f['fallidas'],
        ], $this->filas->where('placa_id', $placaId)->orderBy('id')->findAll());
    }

    /** Deshacer: las líneas vuelven a lo que decía foto(). */
    public function restaurar(int $placaId, array $foto): void
    {
        $hay = array_column($this->filas->where('placa_id', $placaId)->findAll(), null, 'id');
        foreach ($foto as $f) {
            $id    = (int) ($f['id'] ?? 0);
            $n     = max(0, min(999, (int) ($f['cantidad'] ?? 1)));
            $datos = [
                'version_id' => (int) ($f['version_id'] ?? 0),
                'cantidad'   => $n,
                'fallidas'   => min($n, max(0, (int) ($f['fallidas'] ?? 0))),
            ];
            if (!$this->versiones->find($datos['version_id'])) {
                continue;
            }
            if (isset($hay[$id])) {
                $this->filas->update($id, $datos);
                unset($hay[$id]);
            } else {
                $this->filas->insert(['placa_id' => $placaId] + $datos);
            }
        }
        foreach ($hay as $f) {
            $this->borrar($f);
        }
    }

    /** Deja $n copias de esa versión entre sus líneas. True si alguna no se ha podido borrar. */
    private function repartir(int $placaId, int $versionId, int $n, array $filas): bool
    {
        if ($filas === []) {
            $this->filas->insert(['placa_id' => $placaId, 'version_id' => $versionId, 'cantidad' => $n]);

            return false;
        }

        $total    = array_sum(array_map(static fn (array $f): int => (int) $f['cantidad'], $filas));
        $sobran   = max(0, $total - $n);
        $conserva = false;
        foreach (array_reverse($filas, true) as $i => $f) {
            $cantidad = (int) $f['cantidad'];
            $quito    = min($sobran, $i === 0 ? $cantidad - 1 : $cantidad);
            $sobran  -= max(0, $quito);
            $cantidad = $cantidad - max(0, $quito) + ($i === 0 ? max(0, $n - $total) : 0);
            if ($cantidad === 0 && (int) $f['cantidad'] > 0) {
                $conserva = !$this->borrar($f) || $conserva;

                continue;
            }
            $this->filas->update((int) $f['id'], [
                'version_id' => $versionId,
                'cantidad'   => $cantidad,
                'fallidas'   => min($cantidad, (int) $f['fallidas']),
            ]);
        }

        return $conserva;
    }

    /** La versión del nombre del STL; si no se sabe, la apuntada, y si no hay, la vigente. */
    private function version(int $varianteId, int $numero, array $filas): ?int
    {
        $fila = $numero ? $this->versiones->where('variante_id', $varianteId)->where('numero', $numero)->first() : null;
        if (!$fila && $filas !== []) {
            return (int) $filas[0]['version_id'];
        }
        $fila ??= $this->versiones->where('variante_id', $varianteId)->where('estado !=', 'superada')
            ->orderBy('numero', 'DESC')->first();

        return $fila ? (int) $fila['id'] : null;
    }

    private function borrar(array $fila): bool
    {
        $id = (int) $fila['id'];
        if (trim((string) $fila['notas']) !== '' || (int) $fila['fallidas'] > 0
            || (new PiezaPartes())->deFilas([$id]) !== []
            || (new PiezaPlacaVersionImagenModel())->where('placa_version_id', $id)->countAllResults() > 0) {
            return false;
        }

        return (bool) $this->filas->delete($id);
    }
}
