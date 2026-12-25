<?php

namespace App\Services;

use App\Models\PiezaFamiliaModel;
use App\Models\PiezaHuecoModel;
use App\Models\PiezaPlacaModel;
use App\Models\PiezaPlacaVersionModel;
use App\Models\PiezaRenderModel;
use App\Models\PiezaStockMovimientoModel;
use App\Models\PiezaVarianteModel;

/**
 * Caja «Últimas impresas»: lo que acaba de salir de una placa, pieza a pieza
 * y placa a placa, hasta que se reparte (hueco, pedido, pendientes) o se
 * marca que salió mal. Una fila = una línea de placa, así dos placas con la
 * misma pieza no se mezclan y cada rotura se apunta en la que la imprimió.
 *
 * Lo que queda de cada línea = su alta en la caja − lo sacado con su
 * linea_origen_id. Lo que salga de la caja por otras pantallas (albarán,
 * «Mover» de Stock) no lleva línea: se descuenta de la placa más antigua.
 */
class PiezaUltimas
{
    private const CAJA = 'ultimas';

    /** Horas que una placa ya repartida sigue a la vista, para poder corregir. */
    private const HORAS_A_LA_VISTA = 12;

    /** Días que se avisa de una placa impresa sin meter en la caja. */
    private const DIAS_SIN_RECOGER = 21;

    private const NOTA_ROTA = 'Salió mal (últimas impresas)';

    /** La de las otras cajas (PiezaCajas); se deshace igual. */
    public const NOTA_ROTA_CAJA = 'Rota (en su caja)';

    private PiezaInventario $inventario;
    private PiezaStockMovimientoModel $movimientos;
    private PiezaPlacaModel $placas;
    private PiezaPlacaVersionModel $lineas;
    private PiezaVarianteModel $variantes;

    public function __construct()
    {
        helper('piezas_imagenes');
        $this->inventario  = new PiezaInventario();
        $this->movimientos = new PiezaStockMovimientoModel();
        $this->placas      = new PiezaPlacaModel();
        $this->lineas      = new PiezaPlacaVersionModel();
        $this->variantes   = new PiezaVarianteModel();
    }

    /** Todo lo que pinta la pantalla. Cada acción lo devuelve entero. */
    public function estado(): array
    {
        $quedan  = $this->quedan();
        $placaDe = [];
        foreach ($quedan as $q) {
            if ($q['n'] > 0 && $q['placa'] !== null) {
                $placaDe[$q['placa']] = true;
            }
        }
        foreach ($this->placasRecientes() as $id) {
            $placaDe[$id] = true;
        }

        $filas = [];
        foreach ($this->lineasDePlacas(array_keys($placaDe)) as $l) {
            $clave = 'L' . $l['id'];
            $filas[$clave] = [
                'k' => $clave, 'linea' => (int) $l['id'], 'placa' => (int) $l['placa_id'], 'vid' => (int) $l['variante_id'],
                'quedan' => $quedan[$clave]['n'] ?? 0, 'copias' => (int) $l['cantidad'], 'malas' => (int) $l['fallidas'],
            ];
        }
        foreach ($quedan as $clave => $q) {
            if ($q['linea'] === null && $q['n'] > 0) {
                $filas[$clave] = ['k' => $clave, 'linea' => 0, 'placa' => 0, 'vid' => $q['vid'], 'quedan' => $q['n'], 'copias' => $q['n'], 'malas' => 0];
            }
        }

        $filas = $this->conDatosDePieza(array_values($filas));

        return [
            'filas'      => $filas,
            'placas'     => $this->datosDePlacas(array_keys($placaDe)),
            'sinRecoger' => $this->sinRecoger(),
            'historial'  => $this->historial(),
        ];
    }

    /** Unidades que hay ahora en la caja. */
    public function unidades(): int
    {
        return array_sum(array_map(static fn (int $n) => max(0, $n), $this->inventario->stockEnCajas()[self::CAJA] ?? []));
    }

    /**
     * Saca $cantidad de una fila hacia 'hueco' | 'pedido' | 'impresas'.
     *
     * @return array{mensaje:string, deshacer:array}
     * @throws \DomainException con el motivo, para enseñarlo tal cual
     */
    public function mover(int $lineaId, int $varianteId, string $a, int $cantidad, ?int $huecoId = null): array
    {
        return $this->enTransaccion($varianteId, function () use ($lineaId, $varianteId, $a, $cantidad, $huecoId): array {
            $this->comprobarQuedan($lineaId, $varianteId, $cantidad);

            return $this->sacar($lineaId, $varianteId, $a, $cantidad, $huecoId);
        });
    }

    /** Una unidad salió mal: a las fallidas de su placa (o de baja, si no se sabe de qué placa es). */
    public function salioMal(int $lineaId, int $varianteId): array
    {
        return $this->enTransaccion($varianteId, function () use ($lineaId, $varianteId): array {
            $this->comprobarQuedan($lineaId, $varianteId, 1);

            if ($lineaId === 0) {
                $id = $this->inventario->movimientoManual($varianteId, -1, 'baja_manual', self::NOTA_ROTA, null, self::CAJA);

                return ['mensaje' => '1 mala, dada de baja', 'deshacer' => ['baja' => $id]];
            }

            $linea = $this->lineas->find($lineaId);
            $this->lineas->update($lineaId, ['fallidas' => min((int) $linea['cantidad'], (int) $linea['fallidas'] + 1)]);
            $this->inventario->sincronizarPlaca((int) $linea['placa_id']);

            return ['mensaje' => '1 mala, apuntada en la placa #' . (int) $linea['placa_id'], 'deshacer' => ['mala' => $lineaId]];
        });
    }

    /** Lo que quede de una placa (0 = lo que no es de ninguna), de golpe. A 'hueco' solo va lo que ya lo tiene. */
    public function resto(int $placaId, string $a): array
    {
        return $this->enTransaccion(null, function () use ($placaId, $a): array {
            $movs   = [];
            $uds    = 0;
            $faltan = 0;
            foreach ($this->quedan() as $q) {
                if ($q['n'] < 1 || (int) $q['placa'] !== $placaId) {
                    continue;
                }
                if ($a === 'hueco' && $this->inventario->huecoDeVariante($q['vid']) === null) {
                    $faltan += $q['n'];
                    continue;
                }
                $r    = $this->sacar((int) $q['linea'], $q['vid'], $a, $q['n'], null);
                $movs = array_merge($movs, $r['deshacer']['movs']);
                $uds += $q['n'];
            }
            if ($movs === []) {
                throw new \DomainException($faltan > 0 ? 'Ninguna de las que quedan tiene hueco todavía.' : 'Ya no queda nada de esa placa.');
            }

            return [
                'mensaje'  => $uds . ' a ' . $this->nombreDestino($a) . ($faltan > 0 ? ' · ' . $faltan . ' sin hueco siguen aquí' : ''),
                'deshacer' => ['movs' => $movs],
            ];
        });
    }

    /** Mete en la caja lo servible de una placa ya impresa. */
    public function recoger(int $placaId): array
    {
        return $this->enTransaccion(null, function () use ($placaId): array {
            $placa = $this->placas->find($placaId);
            if (!$placa || $placa['inventario_en_recuento'] !== null) {
                throw new \DomainException('Esa placa ya no está o se contó en el recuento.');
            }
            if ($placa['inventario_sincronizado_en'] !== null) {
                throw new \DomainException('Esa placa ya estaba dada de alta.');
            }
            $r = $this->inventario->sincronizarPlaca($placaId, self::CAJA);

            return ['mensaje' => $r['unidades'] . ' piezas de la placa #' . $placaId . ' listas para repartir', 'deshacer' => []];
        });
    }

    /**
     * Deshace una acción con lo que devolvió en 'deshacer'.
     *
     * @param array{movs?:list<int>, mala?:int, baja?:int, sin_hueco?:int, hueco?:int} $que
     */
    public function deshacer(array $que): array
    {
        return $this->enTransaccion(null, function () use ($que): array {
            $hecho = false;

            foreach (array_reverse(array_map('intval', (array) ($que['movs'] ?? []))) as $id) {
                if ($this->inventario->deshacerTraslado($id) !== null) {
                    $hecho = true;
                }
            }
            // El hueco se le puso en ese mismo toque: también se le quita.
            $vid = (int) ($que['sin_hueco'] ?? 0);
            if ($hecho && $vid > 0 && $this->inventario->huecoDeVariante($vid) === (int) ($que['hueco'] ?? 0)) {
                $this->inventario->colocarEnHueco($vid, null);
            }

            if (!empty($que['mala'])) {
                $linea = $this->lineas->find((int) $que['mala']);
                if ($linea && (int) $linea['fallidas'] > 0) {
                    $this->lineas->update($linea['id'], ['fallidas' => (int) $linea['fallidas'] - 1]);
                    $this->inventario->resincronizarSiDadaDeAlta((int) $linea['placa_id']);
                    $hecho = true;
                }
            }

            if (!empty($que['baja'])) {
                $m = $this->movimientos->find((int) $que['baja']);
                if ($m && in_array($m['nota'], [self::NOTA_ROTA, self::NOTA_ROTA_CAJA], true)) {
                    $hecho = $this->inventario->borrarMovimientoManual((int) $m['id']);
                }
            }

            if (!$hecho) {
                throw new \DomainException('Eso ya estaba deshecho.');
            }

            return ['mensaje' => 'Deshecho', 'deshacer' => []];
        });
    }

    private function sacar(int $lineaId, int $varianteId, string $a, int $cantidad, ?int $huecoId): array
    {
        $linea = $lineaId > 0 ? $lineaId : null;

        if ($a !== 'hueco') {
            $id = $this->inventario->cambiarDeCaja($varianteId, self::CAJA, $a, $cantidad, $linea);

            return ['mensaje' => $cantidad . ' a ' . $this->nombreDestino($a), 'deshacer' => ['movs' => [$id]]];
        }

        $actual   = $this->inventario->huecoDeVariante($varianteId);
        $estrena  = $actual === null;
        $destino  = $actual ?? $huecoId;
        if ($destino === null || !(new PiezaHuecoModel())->find($destino)) {
            throw new \DomainException('Esa pieza no tiene hueco: elige uno.');
        }
        $id = $this->inventario->guardarDeCaja($varianteId, self::CAJA, $cantidad, $destino, $linea);

        return [
            'mensaje'  => $cantidad . ' a ' . ($this->codigosDeHueco([$destino])[$destino] ?? 'su hueco'),
            'deshacer' => ['movs' => [$id]] + ($estrena ? ['sin_hueco' => $varianteId, 'hueco' => $destino] : []),
        ];
    }

    private function comprobarQuedan(int $lineaId, int $varianteId, int $cantidad): void
    {
        $fila   = $this->quedan([$varianteId])[$lineaId > 0 ? 'L' . $lineaId : 'V' . $varianteId] ?? null;
        $quedan = $fila !== null && $fila['vid'] === $varianteId ? $fila['n'] : 0;
        if ($cantidad < 1 || $cantidad > $quedan) {
            throw new \DomainException($quedan > 0 ? 'Aquí solo quedan ' . $quedan . ' de esa pieza.' : 'De esa pieza ya no queda ninguna aquí.');
        }
    }

    private function nombreDestino(string $a): string
    {
        return ['hueco' => 'su hueco', 'pedido' => 'la caja de pedido', 'impresas' => 'pendientes'][$a];
    }

    /**
     * Lo que queda en la caja por línea de placa ('L12') y, de lo que no
     * viene de ninguna, por pieza ('V34'). Suma siempre lo que hay en la caja.
     *
     * @param list<int> $varianteIds vacío = todas
     * @return array<string, array{linea:?int, placa:?int, vid:int, n:int}>
     */
    private function quedan(array $varianteIds = []): array
    {
        $enCaja = array_filter($this->inventario->stockEnCajas($varianteIds)[self::CAJA] ?? [], static fn (int $n) => $n > 0);
        if ($enCaja === []) {
            return [];
        }
        $ids = array_keys($enCaja);

        $sacado = [];
        foreach ($this->movimientos->select('linea_origen_id, SUM(delta) AS n')->where('caja', self::CAJA)
            ->where('linea_origen_id IS NOT NULL', null, false)->whereIn('variante_id', $ids)
            ->groupBy('linea_origen_id')->findAll() as $f) {
            $sacado[(int) $f['linea_origen_id']] = (int) $f['n'];
        }

        $porPieza = [];
        foreach ($this->movimientos->where('caja', self::CAJA)->where('origen', 'placa')->whereIn('variante_id', $ids)
            ->orderBy('placa_id')->orderBy('placa_version_id')->findAll() as $m) {
            $linea = (int) $m['placa_version_id'];
            $n     = max(0, (int) $m['delta'] + ($sacado[$linea] ?? 0));
            if ($n > 0) {
                $porPieza[(int) $m['variante_id']][] = ['linea' => $linea, 'placa' => (int) $m['placa_id'], 'vid' => (int) $m['variante_id'], 'n' => $n];
            }
        }

        $res = [];
        foreach ($enCaja as $vid => $hay) {
            $filas  = $porPieza[$vid] ?? [];
            $sobran = array_sum(array_column($filas, 'n')) - $hay;
            foreach ($filas as $f) {
                // Salidas sin línea: de la placa más antigua primero.
                $quita = min($f['n'], max(0, $sobran));
                $f['n'] -= $quita;
                $sobran -= $quita;
                $res['L' . $f['linea']] = $f;
            }
            if ($sobran < 0) {
                $res['V' . $vid] = ['linea' => null, 'placa' => null, 'vid' => $vid, 'n' => -$sobran];
            }
        }

        return $res;
    }

    /** @return list<int> placas dadas de alta en esta caja o repartidas hace poco */
    private function placasRecientes(): array
    {
        $desde = date('Y-m-d H:i:s', time() - self::HORAS_A_LA_VISTA * 3600);
        $ids   = array_map('intval', array_column($this->placas->select('id')->where('inventario_sincronizado_en >=', $desde)->findAll(), 'id'));

        $lineas = array_column($this->movimientos->select('linea_origen_id')->distinct()->where('caja', self::CAJA)
            ->where('linea_origen_id IS NOT NULL', null, false)->where('creado_en >=', $desde)->findAll(), 'linea_origen_id');
        if ($lineas !== []) {
            $ids = array_merge($ids, array_map('intval', array_column($this->lineas->select('placa_id')->whereIn('id', $lineas)->findAll(), 'placa_id')));
        }

        return array_values(array_filter(array_unique($ids), fn (int $id) => $this->inventario->cajaDePlaca($id) === self::CAJA));
    }

    private function lineasDePlacas(array $placaIds): array
    {
        return $placaIds === [] ? [] : $this->lineas->select('piezas_placas_versiones.*, ve.variante_id')
            ->join('piezas_versiones ve', 've.id = piezas_placas_versiones.version_id')
            ->whereIn('piezas_placas_versiones.placa_id', $placaIds)
            ->where('piezas_placas_versiones.cantidad >', 0)
            ->orderBy('piezas_placas_versiones.id')->findAll();
    }

    /** Nombre, fotos, hueco y qué hay ya en cada sitio. Lo pendiente de repartir, primero. */
    private function conDatosDePieza(array $filas): array
    {
        $ids = array_values(array_unique(array_column($filas, 'vid')));
        if ($ids === []) {
            return [];
        }

        $variantes = array_column($this->variantes->whereIn('id', $ids)->findAll(), null, 'id');
        $familias  = array_column((new PiezaFamiliaModel())->whereIn('id', array_unique(array_column($variantes, 'familia_id')) ?: [0])->findAll(), 'nombre', 'id');
        $codigos   = $this->codigosDeHueco(array_values(array_unique(array_filter(array_map(static fn (array $v) => (int) ($v['hueco_predeterminado_id'] ?? 0), $variantes)))));
        $desglose  = $this->inventario->desglose($ids);

        $fotos = [];
        foreach ((new PiezaRenderModel())->whereIn('variante_id', $ids)->orderBy('subida_en', 'DESC')->findAll() as $r) {
            $vid = (int) $r['variante_id'];
            if (!isset($fotos[$vid]) && (!empty($r['ruta_imagen']) || !empty($r['hash_imagen']))) {
                $fotos[$vid] = [imagen_pieza($r, 'render', 't'), imagen_pieza($r, 'render', 'v')];
            }
        }

        $res = [];
        foreach ($filas as $f) {
            $v = $variantes[$f['vid']] ?? null;
            if ($v === null) {
                continue;
            }
            $d     = $desglose[$f['vid']];
            $res[] = $f + [
                'nombre' => trim(($familias[$v['familia_id']] ?? '') . ' ' . $v['nombre']),
                'img'    => $fotos[$f['vid']][0] ?? null,
                'imgG'   => $fotos[$f['vid']][1] ?? null,
                'hueco'  => $codigos[(int) ($v['hueco_predeterminado_id'] ?? 0)] ?? null,
                'en'     => ['hueco' => $d['hueco'], 'pedido' => $d['pedido'], 'impresas' => $d['impresas'], 'ultimas' => $d['ultimas'], 'total' => $d['total']],
            ];
        }
        usort($res, static fn (array $a, array $b) => [$a['quedan'] < 1, $a['nombre'], $a['k']] <=> [$b['quedan'] < 1, $b['nombre'], $b['k']]);

        return $res;
    }

    /** @return array<int,string> huecoId => código completo ("E1H2") */
    private function codigosDeHueco(array $huecoIds): array
    {
        if ($huecoIds === []) {
            return [];
        }
        $res = [];
        foreach ((new PiezaHuecoModel())->select('piezas_huecos.*, e.codigo AS estuche')->join('piezas_estuches e', 'e.id = piezas_huecos.estuche_id')
            ->whereIn('piezas_huecos.id', $huecoIds)->findAll() as $h) {
            $res[(int) $h['id']] = PiezaHuecoModel::codigoCompleto(['codigo' => $h['estuche']], $h);
        }

        return $res;
    }

    /** Las más nuevas primero: son las que se tienen en la mano. */
    private function datosDePlacas(array $ids): array
    {
        return $ids === [] ? [] : array_map(fn (array $p) => $this->placaCorta($p), $this->placas->whereIn('id', $ids)->orderBy('id', 'DESC')->findAll());
    }

    private function placaCorta(array $p): array
    {
        $id = (int) $p['id'];

        return [
            'id'     => $id,
            'corto'  => '#' . $id . (!empty($p['impresora']) ? ' ' . $p['impresora'] : ''),
            'nombre' => trim((string) preg_replace('/^#' . $id . '\s*((NEW|OLD)\b)?\s*/', '', (string) $p['nombre'])),
            'url'    => site_url('piezas/placa/' . $id . '/bitacora/editar'),
        ];
    }

    /** Placas impresas hace poco que nadie ha metido todavía en la caja. */
    private function sinRecoger(): array
    {
        $placas = $this->placas->where('impresa_en >=', date('Y-m-d H:i:s', strtotime('-' . self::DIAS_SIN_RECOGER . ' days')))
            ->where('inventario_sincronizado_en', null)->where('inventario_en_recuento', null)->orderBy('impresa_en', 'DESC')->findAll();
        if ($placas === []) {
            return [];
        }
        $uds = array_column($this->lineas->select('placa_id, SUM(cantidad - LEAST(cantidad, fallidas)) AS n')
            ->whereIn('placa_id', array_column($placas, 'id'))->groupBy('placa_id')->findAll(), 'n', 'placa_id');

        return array_values(array_map(
            fn (array $p) => $this->placaCorta($p) + ['uds' => (int) $uds[$p['id']], 'fecha' => date('d/m H:i', strtotime($p['impresa_en']))],
            array_filter($placas, static fn (array $p) => (int) ($uds[$p['id']] ?? 0) > 0)
        ));
    }

    /** Lo último que ha salido de esta caja a mano, para deshacerlo aunque se haya recargado la página. */
    private function historial(): array
    {
        $salidas = $this->movimientos->where('caja', self::CAJA)->where('origen', 'manual')->where('delta <', 0)
            ->whereIn('motivo', ['guardado', 'cambio_caja'])->notLike('nota', 'Cuadre', 'after')
            ->orderBy('id', 'DESC')->findAll(12);
        if ($salidas === []) {
            return [];
        }
        // La otra mitad del traslado (+n) es siempre la fila siguiente.
        $pares     = array_column($this->movimientos->whereIn('id', array_map(static fn (array $m) => (int) $m['id'] + 1, $salidas))->findAll(), null, 'id');
        $variantes = array_column($this->variantes->whereIn('id', array_unique(array_column($salidas, 'variante_id')))->findAll(), null, 'id');
        $familias  = array_column((new PiezaFamiliaModel())->whereIn('id', array_unique(array_column($variantes, 'familia_id')) ?: [0])->findAll(), 'nombre', 'id');
        $codigos   = $this->codigosDeHueco(array_values(array_unique(array_filter(array_map(static fn (array $m) => (int) ($m['ubicacion_id'] ?? 0), $pares)))));

        $res = [];
        foreach ($salidas as $m) {
            $par = $pares[(int) $m['id'] + 1] ?? null;
            $v   = $variantes[$m['variante_id']] ?? null;
            if ($par === null || $v === null || $par['variante_id'] !== $m['variante_id']) {
                continue;
            }
            $res[] = [
                'id'     => (int) $par['id'],
                'hora'   => date('d/m H:i', strtotime($m['creado_en'])),
                'n'      => -(int) $m['delta'],
                'nombre' => trim(($familias[$v['familia_id']] ?? '') . ' ' . $v['nombre']),
                'a'      => $par['caja'] !== null ? PiezaInventario::CAJAS_CORTO[$par['caja']] : ($codigos[(int) $par['ubicacion_id']] ?? 'su hueco'),
            ];
        }

        return $res;
    }

    /**
     * Todo o nada, y de uno en uno: con dos toques seguidos, el segundo ve
     * ya lo que dejó el primero.
     */
    public function enTransaccion(?int $varianteId, callable $pasos): array
    {
        $db = db_connect();
        if ((int) ($db->query("SELECT GET_LOCK('piezas_ultimas', 5) AS ok")->getRow()->ok ?? 0) !== 1) {
            throw new \DomainException('Otra acción está en marcha. Prueba otra vez.');
        }
        try {
            if ($varianteId !== null && !$this->variantes->find($varianteId)) {
                throw new \DomainException('Esa pieza ya no existe.');
            }
            $db->transBegin();
            try {
                $r = $pasos();
            } catch (\Throwable $e) {
                $db->transRollback();
                throw $e;
            }
            if ($db->transStatus() === false) {
                $db->transRollback();
                throw new \DomainException('No se ha podido guardar. Prueba otra vez.');
            }
            $db->transCommit();

            return $r;
        } finally {
            $db->query("SELECT RELEASE_LOCK('piezas_ultimas')");
        }
    }
}
