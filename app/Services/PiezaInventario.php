<?php

namespace App\Services;

use App\Models\PiezaPlacaModel;
use App\Models\PiezaPlacaVersionModel;
use App\Models\PiezaSalidaDestinoModel;
use App\Models\PiezaSalidaLineaModel;
use App\Models\PiezaSalidaModel;
use App\Models\PiezaStockMovimientoModel;
use App\Models\PiezaVarianteModel;
use App\Models\PiezaVersionModel;

/**
 * Inventario de piezas fisicas producidas (fase 60). El stock se cuenta por
 * variante: una copia fisica es la misma pieza imprima la version que la
 * imprima.
 *
 * Dos clases de movimiento en piezas_stock_movimientos:
 *  - origen='manual': alta/baja/ajuste a mano. Append-only, con su motivo;
 *    nunca se tocan.
 *  - origen='placa': reflejo de una linea de bitacora (cantidad - fallidas).
 *    UNA fila por placa_version_id. sincronizarPlaca() la crea, la reajusta
 *    o la borra segun cambien las cantidades de la placa, sin apilar
 *    movimientos nuevos en el registro.
 */
class PiezaInventario
{
    /**
     * Las cajas, con el nombre que se ve. Lo impreso entra en 'ultimas' y de
     * ahí se reparte; 'impresas' es la caja de pendientes (antes «de
     * impresas»: la clave de la base no ha cambiado).
     */
    public const CAJAS = [
        'ultimas'  => 'Últimas impresas',
        'impresas' => 'Caja de pendientes',
        'pedido'   => 'Caja de pedido',
    ];

    /** Para notas y desgloses: «caja pendientes 3». */
    public const CAJAS_CORTO = ['ultimas' => 'últimas impresas', 'impresas' => 'pendientes', 'pedido' => 'pedido'];

    private PiezaStockMovimientoModel $movimientos;
    private PiezaPlacaModel $placas;
    private PiezaPlacaVersionModel $placaVersiones;
    private PiezaVersionModel $versiones;
    private PiezaVarianteModel $variantes;

    public function __construct()
    {
        $this->movimientos    = new PiezaStockMovimientoModel();
        $this->placas         = new PiezaPlacaModel();
        $this->placaVersiones = new PiezaPlacaVersionModel();
        $this->versiones      = new PiezaVersionModel();
        $this->variantes      = new PiezaVarianteModel();
    }

    public function stockDeVariante(int $varianteId): int
    {
        return $this->stockPorVariante([$varianteId])[$varianteId] ?? 0;
    }

    /**
     * Stock real: lo de los movimientos menos las unidades a las que les
     * falta una de cada parte (esas no existen; ver PiezaPartes::descontadas).
     *
     * @param list<int> $varianteIds
     * @return array<int,int>
     */
    public function stockPorVariante(array $varianteIds = []): array
    {
        $stock = $this->stockBrutoPorVariante($varianteIds);
        foreach ((new PiezaPartes())->descontadas($stock) as $vid => $n) {
            $stock[$vid] -= $n;
        }

        return $stock;
    }

    /**
     * Solo la suma de los movimientos, sin descontar partes. Para cuentas
     * internas (partes, cuadres); para pintar, stockPorVariante().
     *
     * @param list<int> $varianteIds
     * @return array<int,int>
     */
    public function stockBrutoPorVariante(array $varianteIds = []): array
    {
        return $this->movimientos->stockPorVariante($varianteIds);
    }

    /**
     * Da de alta / recuadra en existencias todo lo servible de una placa.
     * Re-ejecutable: no anade movimientos, reajusta los que ya hay.
     * Lo nuevo va a $caja; sin ella, a la caja en la que se dio de alta la
     * placa (cajaDePlaca). Lo que se monte con partes sueltas de la placa
     * va a esa misma caja: acaba de salir de la impresora.
     *
     * @return array{altas:int, ajustes:int, retiradas:int, unidades:int}
     */
    public function sincronizarPlaca(int $placaId, ?string $caja = null): array
    {
        $caja ??= $this->cajaDePlaca($placaId);
        $ahora = date('Y-m-d H:i:s');
        $res = ['altas' => 0, 'ajustes' => 0, 'retiradas' => 0, 'unidades' => 0];
        $tocadas = array_map('intval', array_column($this->movimientos->select('variante_id')->where('placa_id', $placaId)->findAll(), 'variante_id'));

        foreach ($this->placaVersiones->where('placa_id', $placaId)->findAll() as $linea) {
            $servibles = max(0, (int) $linea['cantidad'] - (int) $linea['fallidas']);
            $existente = $this->movimientos->where('placa_version_id', $linea['id'])->first();

            if ($servibles === 0) {
                if ($existente) {
                    $this->movimientos->delete($existente['id']);
                    $res['retiradas']++;
                }
                continue;
            }

            $version = $this->versiones->find($linea['version_id']);
            if (!$version) {
                continue;   // la version ya no existe: nada que contar
            }
            $varianteId = (int) $version['variante_id'];
            $tocadas[]  = $varianteId;

            if ($existente) {
                if ((int) $existente['delta'] !== $servibles || (int) $existente['variante_id'] !== $varianteId) {
                    $this->movimientos->update($existente['id'], [
                        'variante_id'    => $varianteId,
                        'version_id'     => (int) $version['id'],
                        'delta'          => $servibles,
                        'actualizado_en' => $ahora,
                    ]);
                    $res['ajustes']++;
                }
            } else {
                $this->movimientos->insert([
                    'variante_id'      => $varianteId,
                    'version_id'       => (int) $version['id'],
                    'caja'             => $caja,
                    'origen'           => 'placa',
                    'delta'            => $servibles,
                    'motivo'           => 'impresion',
                    'placa_id'         => $placaId,
                    'placa_version_id' => (int) $linea['id'],
                    'creado_en'        => $ahora,
                    'actualizado_en'   => $ahora,
                ]);
                $res['altas']++;
            }

            $res['unidades'] += $servibles;
        }

        $this->placas->update($placaId, ['inventario_sincronizado_en' => $ahora]);
        $this->cuadrarCajas(array_values(array_unique($tocadas)));
        (new PiezaPartes())->autoMontar($tocadas, $caja);

        return $res;
    }

    /** La caja en la que se dio de alta una placa (la de sus altas); 'ultimas' si aún no tiene. */
    public function cajaDePlaca(int $placaId): string
    {
        $fila = $this->movimientos->select('caja')->where('placa_id', $placaId)->where('origen', 'placa')
            ->where('caja IS NOT NULL', null, false)->orderBy('id')->first();

        return isset(self::CAJAS[$fila['caja'] ?? '']) ? $fila['caja'] : 'ultimas';
    }

    /**
     * El total de cada pieza y dónde está repartido: total = hueco (o sin
     * ubicación) + últimas impresas + pendientes + pedido. Es lo que pintan todas
     * las pantallas: el total en grande y su parte en pequeño.
     *
     * @param list<int> $varianteIds  las pedidas salen siempre, aunque estén a 0
     * @return array<int, array{total:int, hueco:int, ultimas:int, impresas:int, pedido:int}>
     */
    public function desglose(array $varianteIds = []): array
    {
        $mapa = $this->movimientos->desglose($varianteIds);
        foreach ($varianteIds as $id) {
            $mapa[(int) $id] ??= ['total' => 0, 'hueco' => 0, 'ultimas' => 0, 'impresas' => 0, 'pedido' => 0];
        }

        // Las unidades sin partes salen del hueco primero, luego de las cajas.
        $descontar = (new PiezaPartes())->descontadas(array_map(static fn (array $d) => (int) $d['total'], $mapa));
        foreach ($descontar as $vid => $n) {
            $mapa[$vid]['total'] -= $n;
            foreach (['hueco', 'impresas', 'pedido', 'ultimas'] as $donde) {
                $x = min($n, max(0, (int) $mapa[$vid][$donde]));
                $mapa[$vid][$donde] -= $x;
                $n -= $x;
            }
        }

        return $mapa;
    }

    /** @return array{total:int, hueco:int, ultimas:int, impresas:int, pedido:int} */
    public function desgloseDe(int $varianteId): array
    {
        return $this->desglose([$varianteId])[$varianteId];
    }

    /**
     * Unidades físicas que existen ahora mismo: la suma del stock de todas
     * las piezas que no están en la papelera, ni ellas ni su familia (la
     * nevera sí cuenta). Una pieza en negativo cuenta como 0. Misma cifra en
     * el índice, Existencias y Estadísticas.
     */
    public function totalGlobal(): int
    {
        $vivas = $this->variantesVivas();
        $stock = $this->stockPorVariante();

        $suma = 0;
        foreach ($vivas as $id) {
            $suma += max(0, $stock[$id] ?? 0);
        }

        return $suma;
    }

    /** @return list<int> ids de las variantes fuera de la papelera (ni ellas ni su familia borradas) */
    public function variantesVivas(): array
    {
        return array_map('intval', array_column($this->variantes->select('piezas_variantes.id')
            ->join('piezas_familias f', 'f.id = piezas_variantes.familia_id')
            ->where('piezas_variantes.borrado_en', null)->where('f.borrado_en', null)
            ->findAll(), 'id'));
    }

    /** @return array<string, array<int,int>>  caja => (varianteId => unidades) */
    public function stockEnCajas(array $varianteIds = []): array
    {
        $cajas = $this->movimientos->stockEnCajas($varianteIds);
        $tocadas = [];
        foreach ($cajas as $porVariante) {
            $tocadas += $porVariante;
        }
        if ($tocadas !== []) {
            $desglose = $this->desglose(array_keys($tocadas));
            foreach ($cajas as $caja => $porVariante) {
                foreach ($porVariante as $vid => $n) {
                    $cajas[$caja][$vid] = min($n, (int) ($desglose[$vid][$caja] ?? $n));
                    if ($cajas[$caja][$vid] === 0) {
                        unset($cajas[$caja][$vid]);
                    }
                }
            }
        }

        return $cajas;
    }

    /**
     * @param list<int> $varianteIds
     * @return array<int,int>  lo que está fuera de las cajas
     */
    public function stockEnHuecos(array $varianteIds = []): array
    {
        return array_map(static fn (array $d) => $d['hueco'], $this->desglose($varianteIds));
    }

    /**
     * Pasa n piezas de una caja a su hueco: par -n caja / +n hueco. Si la
     * pieza no tiene hueco, se le asigna $huecoId. $lineaId = la línea de
     * placa de la que salen, si salen de últimas impresas. Devuelve el id
     * del traslado, para deshacerlo.
     */
    public function guardarDeCaja(int $varianteId, string $caja, int $cantidad, ?int $huecoId = null, ?int $lineaId = null): int
    {
        $actual = $this->huecoDeVariante($varianteId);
        if ($actual === null && $huecoId !== null) {
            $this->colocarEnHueco($varianteId, $huecoId);
            $actual = $huecoId;
        }

        $ahora = date('Y-m-d H:i:s');

        return $this->trasladar([
            ['variante_id' => $varianteId, 'ubicacion_id' => null, 'caja' => $caja, 'origen' => 'manual', 'delta' => -$cantidad,
                'motivo' => 'guardado', 'nota' => 'A su hueco', 'linea_origen_id' => $lineaId, 'creado_en' => $ahora],
            ['variante_id' => $varianteId, 'ubicacion_id' => $actual, 'caja' => null, 'origen' => 'manual', 'delta' => $cantidad,
                'motivo' => 'guardado', 'nota' => 'Desde caja ' . self::CAJAS_CORTO[$caja], 'linea_origen_id' => null, 'creado_en' => $ahora],
        ]);
    }

    /** Lo contrario de guardar: n piezas de su hueco (o sin ubicación) a una caja. */
    public function meterEnCaja(int $varianteId, string $caja, int $cantidad): void
    {
        $ahora = date('Y-m-d H:i:s');
        $this->movimientos->insertBatch([
            ['variante_id' => $varianteId, 'ubicacion_id' => $this->huecoDeVariante($varianteId), 'caja' => null, 'origen' => 'manual',
                'delta' => -$cantidad, 'motivo' => 'cambio_caja', 'nota' => 'A caja ' . self::CAJAS_CORTO[$caja], 'creado_en' => $ahora],
            ['variante_id' => $varianteId, 'ubicacion_id' => null, 'caja' => $caja, 'origen' => 'manual',
                'delta' => $cantidad, 'motivo' => 'cambio_caja', 'nota' => 'Desde su hueco', 'creado_en' => $ahora],
        ]);
    }

    /**
     * Los últimos traslados hechos a mano (guardar en el hueco, meter en una
     * caja, cambiar de caja), lo más nuevo primero: lo que se ha movido, para
     * poder comprobarlo o deshacerlo. Cada traslado es un par −n/+n escrito
     * a la vez; los cuadres automáticos salen marcados y no se deshacen.
     *
     * @return list<array{id:int, variante_id:int, cantidad:int, de:string, a:string, hueco_id:?int, creado_en:string, cuadre:bool}>
     */
    public function ultimosTraslados(int $limite = 25): array
    {
        $positivos = $this->movimientos->where('origen', 'manual')->whereIn('motivo', ['guardado', 'cambio_caja'])
            ->where('delta >', 0)->orderBy('id', 'DESC')->findAll($limite);

        $salida = [];
        foreach ($positivos as $m) {
            $par = $this->parDe($m);
            if ($par === null) {
                continue;
            }
            $salida[] = [
                'id'          => (int) $m['id'],
                'variante_id' => (int) $m['variante_id'],
                'cantidad'    => (int) $m['delta'],
                'de'          => $par['caja'] ?? 'hueco',
                'a'           => $m['caja'] ?? 'hueco',
                'hueco_id'    => isset($m['ubicacion_id']) ? (int) $m['ubicacion_id'] : (isset($par['ubicacion_id']) ? (int) $par['ubicacion_id'] : null),
                'creado_en'   => (string) $m['creado_en'],
                'cuadre'      => str_starts_with((string) $m['nota'], 'Cuadre'),
            ];
        }

        return $salida;
    }

    /**
     * Deshace un traslado a mano (ver ultimosTraslados): borra su par −n/+n,
     * así las piezas vuelven a donde estaban. El hueco que se le diera a la
     * pieza al guardarla se queda. Devuelve la variante o null si no se puede.
     */
    public function deshacerTraslado(int $movimientoId): ?int
    {
        $m = $this->movimientos->find($movimientoId);
        if (!$m || $m['origen'] !== 'manual' || !in_array($m['motivo'], ['guardado', 'cambio_caja'], true)
            || (int) $m['delta'] <= 0 || str_starts_with((string) $m['nota'], 'Cuadre')) {
            return null;
        }
        $par = $this->parDe($m);
        if ($par === null) {
            return null;
        }

        $this->movimientos->delete([(int) $m['id'], (int) $par['id']]);
        $this->cuadrarCajas([(int) $m['variante_id']]);

        return (int) $m['variante_id'];
    }

    /**
     * La otra mitad (−n) de un traslado +n: misma pieza, motivo y momento.
     * Todos los traslados escriben primero el −n y luego el +n en el mismo
     * insertBatch, así que es la fila justo anterior.
     */
    private function parDe(array $m): ?array
    {
        return $this->movimientos->where('id', (int) $m['id'] - 1)->where('variante_id', (int) $m['variante_id'])
            ->where('motivo', $m['motivo'])->where('creado_en', $m['creado_en'])->where('delta', -(int) $m['delta'])->first();
    }

    /**
     * Pasa n piezas de una caja a otra: par -n / +n con motivo 'cambio_caja'.
     * $lineaId y lo que devuelve, como en guardarDeCaja().
     */
    public function cambiarDeCaja(int $varianteId, string $de, string $a, int $cantidad, ?int $lineaId = null): int
    {
        $ahora = date('Y-m-d H:i:s');

        return $this->trasladar([
            ['variante_id' => $varianteId, 'caja' => $de, 'origen' => 'manual', 'delta' => -$cantidad,
                'motivo' => 'cambio_caja', 'nota' => 'A caja ' . self::CAJAS_CORTO[$a], 'linea_origen_id' => $lineaId, 'creado_en' => $ahora],
            ['variante_id' => $varianteId, 'caja' => $a, 'origen' => 'manual', 'delta' => $cantidad,
                'motivo' => 'cambio_caja', 'nota' => 'Desde caja ' . self::CAJAS_CORTO[$de], 'linea_origen_id' => null, 'creado_en' => $ahora],
        ]);
    }

    /** Escribe el par −n/+n en un solo INSERT (ver parDe) y devuelve el id del +n. */
    private function trasladar(array $par): int
    {
        $this->movimientos->insertBatch($par);

        // En un INSERT de varias filas, MySQL da el id de la primera.
        return (int) $this->movimientos->db->insertID() + 1;
    }

    /**
     * Alguien se lleva n piezas de una caja: albarán sin foto, ya
     * confirmado, con una línea y su movimiento 'salida'. Devuelve su id.
     */
    public function salidaDeCaja(int $varianteId, string $caja, int $cantidad, ?int $destinoId, ?string $nota): int
    {
        $ahora   = date('Y-m-d H:i:s');
        $destino = $destinoId !== null ? (new PiezaSalidaDestinoModel())->find($destinoId) : null;

        $salidaId = (int) (new PiezaSalidaModel())->insert([
            'fecha' => date('Y-m-d'), 'destino_id' => $destino['id'] ?? null, 'estado' => 'confirmada', 'nota' => $nota,
            'confirmada_en' => $ahora, 'creado_en' => $ahora, 'actualizado_en' => $ahora,
        ], true);
        (new PiezaSalidaLineaModel())->insert([
            'salida_id' => $salidaId, 'variante_id' => $varianteId, 'cantidad' => $cantidad, 'origen' => $caja,
        ]);
        $this->movimientos->insert([
            'variante_id' => $varianteId, 'caja' => $caja, 'origen' => 'manual', 'delta' => -$cantidad, 'motivo' => 'salida',
            'nota' => trim('Se la lleva ' . ($destino['nombre'] ?? 'alguien') . '. ' . (string) $nota), 'salida_id' => $salidaId,
            'creado_en' => $ahora,
        ]);

        return $salidaId;
    }

    /** @return array{hueco:int, ultimas:int, impresas:int, pedido:int}  dónde hay unidades de una pieza */
    public function dondeHay(int $varianteId): array
    {
        $d = $this->desgloseDe($varianteId);
        unset($d['total']);

        return $d;
    }

    /**
     * Confirma un albarán en borrador: un movimiento 'salida' por línea,
     * restando de su origen. Devuelve un error o null.
     */
    public function confirmarSalida(int $salidaId): ?string
    {
        $salidas = new PiezaSalidaModel();
        $salida  = $salidas->find($salidaId);
        if (!$salida || $salida['estado'] !== 'borrador') {
            return 'Ese albarán no está en borrador.';
        }
        $lineas = (new PiezaSalidaLineaModel())->where('salida_id', $salidaId)->findAll();
        if ($lineas === []) {
            return 'El albarán no tiene líneas.';
        }
        foreach ($lineas as $l) {
            if (empty($l['variante_id'])) {
                return 'Hay líneas sin pieza asignada («' . ($l['descripcion'] ?? '') . '»).';
            }
        }

        $destino = !empty($salida['destino_id']) ? (new PiezaSalidaDestinoModel())->find($salida['destino_id']) : null;
        $ahora   = date('Y-m-d H:i:s');
        $filas   = [];
        foreach ($lineas as $l) {
            $vid     = (int) $l['variante_id'];
            $filas[] = [
                'variante_id'  => $vid,
                'ubicacion_id' => $l['origen'] === 'hueco' ? $this->huecoDeVariante($vid) : null,
                'caja'         => $l['origen'] === 'hueco' ? null : $l['origen'],
                'origen'       => 'manual',
                'delta'        => -(int) $l['cantidad'],
                'motivo'       => 'salida',
                'nota'         => 'Albarán #' . $salidaId . ($destino ? ' · ' . $destino['nombre'] : ''),
                'salida_id'    => $salidaId,
                'creado_en'    => $ahora,
            ];
        }
        $this->movimientos->insertBatch($filas);
        // Los cuadres que provoque llevan el id del albarán: si se reabre,
        // se van con él y cada pieza vuelve exactamente a donde estaba.
        $this->cuadrarCajas(array_values(array_unique(array_column($filas, 'variante_id'))), false, $salidaId);
        $salidas->update($salidaId, ['estado' => 'confirmada', 'confirmada_en' => $ahora, 'actualizado_en' => $ahora]);

        return null;
    }

    /** Vuelve a borrador: borra los movimientos del albarán (y sus cuadres), las piezas vuelven a su origen. */
    public function reabrirSalida(int $salidaId): void
    {
        $this->movimientos->where('salida_id', $salidaId)->delete();
        (new PiezaSalidaModel())->update($salidaId, ['estado' => 'borrador', 'confirmada_en' => null, 'actualizado_en' => date('Y-m-d H:i:s')]);
    }

    /** @return list<int> variantes con movimientos de esta placa */
    public function variantesDePlaca(int $placaId): array
    {
        return array_values(array_unique(array_map('intval', array_column(
            $this->movimientos->select('variante_id')->where('placa_id', $placaId)->findAll(), 'variante_id'))));
    }

    /**
     * Tras tocar la bitácora: si la placa ya está dada de alta, recuadra su
     * stock. $variantesAntes = las que tenía antes del cambio (una fila
     * borrada se lleva su movimiento por cascada y su caja puede quedar en negativo).
     */
    public function resincronizarSiDadaDeAlta(int $placaId, array $variantesAntes = []): void
    {
        $placa = $this->placas->find($placaId);
        if ($placa && $placa['inventario_sincronizado_en'] !== null) {
            $this->sincronizarPlaca($placaId);
        }
        if ($variantesAntes !== []) {
            $this->cuadrarCajas($variantesAntes);
        }
    }

    /** Quita del inventario todo lo que aportaba una placa. */
    public function desvincularPlaca(int $placaId): int
    {
        $tocadas = array_map('intval', array_column($this->movimientos->select('variante_id')->where('placa_id', $placaId)->findAll(), 'variante_id'));
        $this->movimientos->where('placa_id', $placaId)->delete();
        $this->placas->update($placaId, ['inventario_sincronizado_en' => null]);
        if ($tocadas !== []) {
            $this->cuadrarCajas(array_values(array_unique($tocadas)));
        }

        return count($tocadas);
    }

    /**
     * Ni las cajas ni el hueco pueden quedar en negativo si hay piezas en
     * otro sitio. Últimas impresas en negativo (fallidas marcadas o alta
     * bajada después de repartirlas) se cubre con pendientes, luego con el
     * hueco y al final con pedido, que es lo apartado a propósito y no debe
     * vaciarse sola. Pendientes en negativo, primero con el hueco —es adonde
     * suele haber ido—. Pedido en negativo, con pendientes, últimas y hueco.
     * Un hueco en negativo (baja o albarán del hueco de piezas que estaban en
     * una caja) se cubre con pendientes, últimas y luego pedido. El total
     * no cambia. Devuelve cuántas piezas cuadró; con $simular no escribe nada.
     */
    public function cuadrarCajas(array $varianteIds = [], bool $simular = false, ?int $salidaId = null): int
    {
        $ahora = date('Y-m-d H:i:s');
        $filas = [];
        $piezas = [];
        $deudas = $this->movimientos->lineasEnNegativo($varianteIds);
        foreach ($this->movimientos->desglose($varianteIds) as $vid => $d) {
            $mover = function (string $de, string $a, int $n, ?int $lineaId = null) use ($vid, &$d, &$filas, &$piezas, $ahora, $salidaId): void {
                if ($n <= 0) {
                    return;
                }
                $d[$de] -= $n;
                $d[$a]  += $n;
                $piezas[$vid] = true;
                $motivo = $de === 'hueco' || $a === 'hueco' ? 'guardado' : 'cambio_caja';
                foreach ([[$de, -$n, $a], [$a, $n, $de]] as [$donde, $delta, $otro]) {
                    $filas[] = [
                        'variante_id'  => $vid,
                        'ubicacion_id' => $donde === 'hueco' ? $this->huecoDeVariante($vid) : null,
                        'caja'         => $donde === 'hueco' ? null : $donde,
                        'origen'       => 'manual',
                        'delta'        => $delta,
                        'motivo'       => $motivo,
                        'nota'         => 'Cuadre: ' . ($delta < 0 ? 'a ' : 'desde ') . ($otro === 'hueco' ? 'su hueco' : 'caja ' . self::CAJAS_CORTO[$otro]),
                        'salida_id'    => $salidaId,
                        'linea_origen_id' => $donde === 'ultimas' ? $lineaId : null,
                        'creado_en'    => $ahora,
                    ];
                }
            };

            // De dónde se tapa cada caja, en orden; lo que falte al final sale del último.
            $tapar = [
                'ultimas'  => ['impresas', 'hueco', 'pedido'],
                'impresas' => ['hueco', 'ultimas', 'pedido'],
                'pedido'   => ['impresas', 'ultimas', 'hueco'],
            ];
            // Últimas impresas, placa a placa: una fallida apuntada tarde sale de
            // donde fueron las piezas de ESA placa, no de lo que quede de otra.
            foreach ($deudas[$vid] ?? [] as $lineaId => $debe) {
                foreach ($tapar['ultimas'] as $fuente) {
                    $n = min($debe, max(0, $d[$fuente]));
                    $mover($fuente, 'ultimas', $n, $lineaId);
                    $debe -= $n;
                }
            }
            foreach ($tapar as $caja => $fuentes) {
                if ($d[$caja] < 0) {
                    foreach ($fuentes as $fuente) {
                        $mover($fuente, $caja, min(-$d[$caja], max(0, $d[$fuente])));
                    }
                    $mover('hueco', $caja, -$d[$caja]);
                }
            }
            foreach (['impresas', 'ultimas', 'pedido'] as $caja) {
                if ($d['hueco'] < 0) {
                    $mover($caja, 'hueco', min(-$d['hueco'], max(0, $d[$caja])));
                }
            }
        }
        if ($filas !== [] && !$simular) {
            $this->movimientos->insertBatch($filas);
        }

        return count($piezas);
    }

    /**
     * El hueco de la pieza (piezas_variantes.hueco_predeterminado_id). Es un
     * dato de la pieza, no sale del stock: sigue siendo suyo aunque esté a 0.
     */
    public function huecoDeVariante(int $varianteId): ?int
    {
        $variante = $this->variantes->find($varianteId);

        return isset($variante['hueco_predeterminado_id']) ? (int) $variante['hueco_predeterminado_id'] : null;
    }

    /** @return list<array> variantes (no borradas) cuyo hueco es este */
    public function variantesDeHueco(int $huecoId): array
    {
        return $this->variantes->where('hueco_predeterminado_id', $huecoId)->where('borrado_en', null)->findAll();
    }

    /** @return array<int,true> ids de huecos con alguna pieza (no borrada) */
    public function huecosOcupados(): array
    {
        $filas = $this->variantes->select('hueco_predeterminado_id')->distinct()
            ->where('hueco_predeterminado_id IS NOT NULL')->where('borrado_en', null)->findAll();

        return array_fill_keys(array_map(static fn (array $f) => (int) $f['hueco_predeterminado_id'], $filas), true);
    }

    /**
     * Mete la pieza en un hueco, o la saca (null), con o sin stock. Lleva
     * sus altas al mismo sitio. Devuelve cuántas filas de movimiento tocó.
     */
    public function colocarEnHueco(int $varianteId, ?int $huecoId): int
    {
        $this->variantes->update($varianteId, ['hueco_predeterminado_id' => $huecoId]);

        return $this->movimientos->colocarVariante($varianteId, $huecoId);
    }

    /**
     * Un alta/baja/ajuste a mano. $delta con signo. Con $caja el movimiento
     * va contra esa caja (una baja de lo que está en impresas o en pedido);
     * sin ella, contra el hueco de la pieza. Devuelve el id insertado.
     */
    public function movimientoManual(int $varianteId, int $delta, string $motivo, ?string $nota, ?int $huecoId = null, ?string $caja = null): int
    {
        $id = (int) $this->movimientos->insert([
            'variante_id'  => $varianteId,
            'ubicacion_id' => $caja === null ? $huecoId : null,
            'caja'         => $caja,
            'origen'       => 'manual',
            'delta'        => $delta,
            'motivo'       => $motivo,
            'nota'         => $nota,
            'creado_en'    => date('Y-m-d H:i:s'),
        ], true);
        $this->cuadrarCajas([$varianteId]);

        return $id;
    }

    /** Mueve todas las piezas de un hueco a otro. Devuelve cuántas piezas movió. */
    public function moverHueco(int $origenId, int $destinoId): int
    {
        $n = count($this->variantesDeHueco($origenId));
        $this->variantes->where('hueco_predeterminado_id', $origenId)->set('hueco_predeterminado_id', $destinoId)->update();
        $this->movimientos->moverUbicacion($origenId, $destinoId);

        return $n;
    }

    /** Historial completo de una variante, lo mas nuevo primero. */
    public function historialDeVariante(int $varianteId): array
    {
        return $this->movimientos
            ->where('variante_id', $varianteId)
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    /**
     * Borra un movimiento manual (alta/baja a mano) por error, p. ej. un
     * alta duplicada. Solo admite origen='manual': las de origen='placa'
     * son un reflejo vivo de la bitácora (PiezaInventario::sincronizarPlaca)
     * y borrarlas aquí no las quita de verdad, solo desincroniza — para esas
     * hay que corregir la bitácora o desvincular la placa.
     */
    public function borrarMovimientoManual(int $movimientoId): bool
    {
        $movimiento = $this->movimientos->find($movimientoId);
        if (!$movimiento || $movimiento['origen'] !== 'manual' || in_array($movimiento['motivo'], ['guardado', 'cambio_caja', 'salida'], true)
            || PiezaPartes::esMontaje($movimiento['nota'] ?? null)) {
            return false;
        }

        $this->movimientos->delete($movimientoId);
        $this->cuadrarCajas([(int) $movimiento['variante_id']]);

        return true;
    }
}
