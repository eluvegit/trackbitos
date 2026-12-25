<?php

namespace App\Services;

use App\Models\PiezaHuecoModel;

/**
 * Repartir lo que hay en las cajas de pendientes y de pedido por fetch():
 * a su hueco, a la otra caja o de baja por rotura. Devuelve lo mismo que
 * PiezaUltimas (mensaje + cómo deshacerlo) y usa su mismo cerrojo.
 */
class PiezaCajas
{
    /** Las que se reparten aquí y a cuál se pasa desde cada una. */
    public const OTRA = ['impresas' => 'pedido', 'pedido' => 'impresas'];

    private PiezaInventario $inventario;
    private PiezaUltimas $ultimas;

    public function __construct()
    {
        $this->inventario = new PiezaInventario();
        $this->ultimas    = new PiezaUltimas();
    }

    /** $a: 'hueco' | 'caja' (la otra). */
    public function mover(string $caja, int $varianteId, string $a, int $cantidad, ?int $huecoId = null): array
    {
        return $this->ultimas->enTransaccion($varianteId, function () use ($caja, $varianteId, $a, $cantidad, $huecoId): array {
            $this->comprobar($caja, $varianteId, $cantidad);

            if ($a === 'caja') {
                $otra = self::OTRA[$caja];

                return ['mensaje' => $cantidad . ' a ' . PiezaInventario::CAJAS_CORTO[$otra],
                    'deshacer' => ['movs' => [$this->inventario->cambiarDeCaja($varianteId, $caja, $otra, $cantidad)]]];
            }
            if ($a !== 'hueco') {
                throw new \DomainException('Ese destino no existe.');
            }

            $actual  = $this->inventario->huecoDeVariante($varianteId);
            $destino = $actual ?? $huecoId;
            if ($destino === null || !(new PiezaHuecoModel())->find($destino)) {
                throw new \DomainException('Esa pieza no tiene hueco: elige uno.');
            }
            $id = $this->inventario->guardarDeCaja($varianteId, $caja, $cantidad, $destino);

            return ['mensaje' => $cantidad . ' a su hueco',
                'deshacer' => ['movs' => [$id]] + ($actual === null ? ['sin_hueco' => $varianteId, 'hueco' => $destino] : [])];
        });
    }

    /** Una unidad rota: baja a mano de esa caja (aquí ya no se sabe de qué placa era). */
    public function rota(string $caja, int $varianteId): array
    {
        return $this->ultimas->enTransaccion($varianteId, function () use ($caja, $varianteId): array {
            $this->comprobar($caja, $varianteId, 1);

            return ['mensaje' => '1 rota, dada de baja',
                'deshacer' => ['baja' => $this->inventario->movimientoManual($varianteId, -1, 'baja_manual', PiezaUltimas::NOTA_ROTA_CAJA, null, $caja)]];
        });
    }

    /** Todo lo de una caja que ya tiene hueco. */
    public function guardarTodo(string $caja): array
    {
        return $this->ultimas->enTransaccion(null, function () use ($caja): array {
            $this->comprobarCaja($caja);
            $movs = [];
            $uds  = 0;
            foreach ($this->inventario->stockEnCajas()[$caja] ?? [] as $vid => $n) {
                if ($n > 0 && $this->inventario->huecoDeVariante($vid) !== null) {
                    $movs[] = $this->inventario->guardarDeCaja($vid, $caja, $n);
                    $uds   += $n;
                }
            }
            if ($movs === []) {
                throw new \DomainException('No queda nada con hueco en esa caja.');
            }

            return ['mensaje' => $uds . ' a sus huecos', 'deshacer' => ['movs' => $movs]];
        });
    }

    public function deshacer(array $que): array
    {
        return $this->ultimas->deshacer($que);
    }

    private function comprobar(string $caja, int $varianteId, int $cantidad): void
    {
        $this->comprobarCaja($caja);
        $hay = $this->inventario->stockEnCajas([$varianteId])[$caja][$varianteId] ?? 0;
        if ($cantidad < 1 || $cantidad > $hay) {
            throw new \DomainException($hay > 0 ? 'En esa caja solo quedan ' . $hay . '.' : 'De esa pieza ya no queda ninguna en esa caja.');
        }
    }

    private function comprobarCaja(string $caja): void
    {
        if (!isset(self::OTRA[$caja])) {
            throw new \DomainException('Esa caja no existe.');
        }
    }
}
