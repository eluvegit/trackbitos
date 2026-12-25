<?php

namespace App\Services;

use App\Models\PiezaEstucheModel;
use App\Models\PiezaFamiliaModel;
use App\Models\PiezaHuecoModel;
use App\Models\PiezaRenderModel;
use App\Models\PiezaSalidaLineaModel;
use App\Models\PiezaSalidaModel;
use App\Models\PiezaVarianteModel;

/**
 * Editar un albarán en borrador por fetch(). Se guardan cantidades finales,
 * no sumas: repetir un envío no descuadra y deshacer es volver a fijar la
 * cantidad de antes. No toca el stock; eso lo hace confirmar.
 */
class PiezaSalidaEdicion
{
    public const ORIGENES = ['pedido', 'ultimas', 'impresas', 'hueco'];

    private PiezaSalidaModel $salidas;
    private PiezaSalidaLineaModel $lineas;
    private PiezaVarianteModel $variantes;
    private PiezaInventario $inventario;

    public function __construct()
    {
        $this->salidas    = new PiezaSalidaModel();
        $this->lineas     = new PiezaSalidaLineaModel();
        $this->variantes  = new PiezaVarianteModel();
        $this->inventario = new PiezaInventario();
    }

    /** @param list<array{0:int,1:string,2:int}> $cambios [variante, origen, cantidad]; cantidad 0 quita la línea */
    public function fijar(int $salidaId, array $cambios): void
    {
        $this->enBorrador($salidaId, function () use ($salidaId, $cambios): void {
            $orden = (int) ($this->lineas->selectMax('orden')->where('salida_id', $salidaId)->first()['orden'] ?? 0);
            foreach ($cambios as $c) {
                $vid    = (int) ($c[0] ?? 0);
                $origen = (string) ($c[1] ?? '');
                $n      = (int) ($c[2] ?? -1);
                if ($vid < 1 || $n < 0 || $n > 9999 || !in_array($origen, self::ORIGENES, true)) {
                    throw new \DomainException('Ese cambio no es válido.');
                }

                $ids = array_column($this->lineas->where('salida_id', $salidaId)->where('variante_id', $vid)
                    ->where('origen', $origen)->orderBy('id')->findAll(), 'id');
                if ($n === 0) {
                    if ($ids !== []) {
                        $this->lineas->delete($ids);
                    }
                } elseif ($ids !== []) {
                    $this->lineas->update(array_shift($ids), ['cantidad' => $n]);
                    if ($ids !== []) {
                        $this->lineas->delete($ids);
                    }
                } else {
                    if (!$this->variantes->find($vid)) {
                        throw new \DomainException('Esa pieza ya no existe.');
                    }
                    $this->lineas->insert(['salida_id' => $salidaId, 'variante_id' => $vid, 'cantidad' => $n, 'origen' => $origen, 'orden' => ++$orden]);
                }
            }
            if ($cambios !== []) {
                $this->salidas->update($salidaId, ['actualizado_en' => date('Y-m-d H:i:s')]);
            }
        });
    }

    /** Una línea que se quedó sin pieza (se borró del todo): solo se puede quitar. */
    public function quitarSuelta(int $salidaId, int $lineaId): void
    {
        $this->enBorrador($salidaId, function () use ($salidaId, $lineaId): void {
            $this->lineas->where('salida_id', $salidaId)->where('variante_id', null)->where('id', $lineaId)->delete();
        });
    }

    /**
     * @param list<int> $varianteIds  además de las del albarán, de cuáles decir el stock
     * @return array{lineas:list<array>, sueltas:list<array>, otros:array<string,int>, en:array<int,array>}
     */
    public function estado(int $salidaId, array $varianteIds = []): array
    {
        $lineas  = [];
        $sueltas = [];
        foreach ($this->lineas->where('salida_id', $salidaId)->orderBy('orden')->orderBy('id')->findAll() as $l) {
            if ($l['variante_id'] === null) {
                $sueltas[] = ['id' => (int) $l['id'], 'nombre' => $l['descripcion'] ?: 'Pieza borrada', 'n' => (int) $l['cantidad']];
                continue;
            }
            $k = $l['variante_id'] . '|' . $l['origen'];
            $lineas[$k] ??= ['v' => (int) $l['variante_id'], 'o' => $l['origen'], 'n' => 0];
            $lineas[$k]['n'] += (int) $l['cantidad'];
        }

        $otros = [];
        foreach ($this->lineas->select('variante_id, origen, SUM(piezas_salida_lineas.cantidad) AS uds')
            ->join('piezas_salidas s', 's.id = piezas_salida_lineas.salida_id')
            ->where('s.estado', 'borrador')->where('s.id !=', $salidaId)->where('variante_id IS NOT NULL')
            ->groupBy('variante_id, origen')->findAll() as $o) {
            $otros[$o['variante_id'] . '|' . $o['origen']] = (int) $o['uds'];
        }

        $ids = array_values(array_unique(array_merge(array_map('intval', $varianteIds), array_column($lineas, 'v'))));

        return ['lineas' => array_values($lineas), 'sueltas' => $sueltas, 'otros' => (object) $otros,
            'en' => (object) ($ids === [] ? [] : array_intersect_key($this->inventario->desglose($ids), array_flip($ids)))];
    }

    /** Todas las piezas que se pueden apuntar, en el orden de los estuches. */
    public function catalogo(int $salidaId): array
    {
        helper('piezas_imagenes');
        $deAqui = array_map('intval', array_filter(array_column($this->lineas->where('salida_id', $salidaId)->findAll(), 'variante_id')));
        $ids    = array_values(array_unique(array_merge($this->inventario->variantesVivas(), $deAqui)));
        if ($ids === []) {
            return [];
        }
        $variantes = $this->variantes->whereIn('id', $ids)->findAll();
        $familias  = array_column((new PiezaFamiliaModel())->findAll(), 'nombre', 'id');

        $fotos = [];
        foreach ((new PiezaRenderModel())->whereIn('variante_id', $ids)->orderBy('subida_en', 'DESC')->findAll() as $r) {
            $vid = (int) $r['variante_id'];
            if (!isset($fotos[$vid]) && (!empty($r['ruta_imagen']) || !empty($r['hash_imagen']))) {
                $fotos[$vid] = [imagen_pieza($r, 'render', 't'), imagen_pieza($r, 'render', 'v')];
            }
        }

        $huecos = [];
        $modelo = new PiezaHuecoModel();
        foreach ((new PiezaEstucheModel())->ordenados() as $e) {
            foreach ($modelo->deEstuche((int) $e['id']) as $h) {
                $huecos[(int) $h['id']] = [PiezaHuecoModel::codigoCompleto($e, $h), $e['codigo'], count($huecos)];
            }
        }

        $piezas = [];
        foreach ($variantes as $v) {
            $vid   = (int) $v['id'];
            $hueco = $huecos[(int) ($v['hueco_predeterminado_id'] ?? 0)] ?? null;
            $piezas[] = [
                'id'      => $vid,
                'nombre'  => trim(($familias[$v['familia_id']] ?? '') . ' ' . $v['nombre']),
                'sku'     => $v['sku'] ?? null,
                'hueco'   => $hueco[0] ?? null,
                'estuche' => $hueco[1] ?? null,
                'pos'     => $hueco[2] ?? PHP_INT_MAX,
                'img'     => $fotos[$vid][0] ?? null,
                'imgG'    => $fotos[$vid][1] ?? null,
            ];
        }
        usort($piezas, static fn ($a, $b) => [$a['pos'], mb_strtolower($a['nombre'])] <=> [$b['pos'], mb_strtolower($b['nombre'])]);

        return array_map(static function (array $p): array {
            unset($p['pos']);

            return $p;
        }, $piezas);
    }

    /** Con el cerrojo de las cajas: ni se edita mientras se confirma ni se confirma dos veces. */
    private function enBorrador(int $salidaId, callable $pasos): void
    {
        (new PiezaUltimas())->enTransaccion(null, function () use ($salidaId, $pasos): array {
            $salida = $this->salidas->find($salidaId);
            if (!$salida || $salida['estado'] !== 'borrador') {
                throw new \DomainException('Este albarán ya no está en borrador. Recarga la página.');
            }
            $pasos();

            return [];
        });
    }
}
