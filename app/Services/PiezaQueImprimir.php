<?php

namespace App\Services;

use App\Models\PiezaPedidoLineaModel;
use App\Models\PiezaPedidoModel;
use App\Models\PiezaPlacaModel;
use App\Models\PiezaVarianteModel;
use App\Models\PiezaVersionModel;

/**
 * «¿Qué imprimo hoy?» para Braintogram: pedidos abiertos, mínimos y partes que
 * faltan, descontando lo que ya hay y lo que va en una placa reciente sin dar
 * de alta. El stock se reparte primero a los pedidos, por urgencia, y lo que
 * sobra cuenta para el mínimo. Solo lee.
 */
class PiezaQueImprimir
{
    private const MAX_POR_BLOQUE  = 10;
    private const DIAS_EN_CAMINO  = 14;
    private const DIAS_URGENTE    = 7;

    /** @var array<int, array> */
    private array $variantes = [];
    /** @var array<int, array> última versión imprimible por variante */
    private array $versiones = [];

    /** Respuesta en Markdown de Telegram. */
    public function responder(): string
    {
        $this->cargar();
        $stock    = $this->variantes === [] ? [] : (new PiezaInventario())->desglose(array_keys($this->variantes));
        $enCamino = $this->enCamino();
        $quedan   = [];
        foreach ($this->variantes as $id => $_) {
            $quedan[$id] = max(0, (int) $stock[$id]['total']) + ($enCamino[$id] ?? 0);
        }

        $pedidos = $agotadas = $bajas = $cubiertas = $disenar = $sueltas = [];
        $unidades = 0;

        foreach ($this->lineasPendientes() as $l) {
            $id    = (int) $l['variante_id'];
            $falta = (int) $l['cantidad'] - (int) $l['cantidad_completada'];
            $quien = 'pedido #' . $l['pedido_id'];
            if (! isset($this->variantes[$id])) {
                $sueltas[] = $this->corto((string) ($l['descripcion_libre'] ?: $l['sku'] ?: 'sin nombre'), 40) . " (#{$l['pedido_id']})";
                continue;
            }

            $hay         = min($falta, $quedan[$id]);
            $quedan[$id] -= $hay;
            $imprimir    = $falta - $hay;
            $nombre      = $this->nombre($id);
            $nota        = trim((string) $l['notas']) !== '' ? "\n   📌 " . $this->corto((string) $l['notas'], 90) : '';
            if ($imprimir === 0) {
                $cubiertas[] = "• {$nombre}: {$quien} pide {$falta}" . ($falta > max(0, (int) $stock[$id]['total']) ? ' (contando la placa en marcha)' : '')
                    . ($nota !== '' ? $nota . "\n   ⚠️ Mira que lo que tienes ya lleve ese cambio" : '');
                continue;
            }
            if (! isset($this->versiones[$id])) {
                $disenar[] = "• {$nombre} — {$quien}";
                continue;
            }

            $entrega   = PiezaPedidoModel::entrega($l);
            $pedidos[] = "• *{$imprimir} ×* {$nombre} — {$quien}"
                . ($l['prioritario'] ? ' ⭐' : '')
                . ($entrega ? ', entrega ' . $entrega['texto'] : '')
                . ($hay > 0 ? " (las otras {$hay} ya las tienes)" : '')
                . $this->sinValidar($id) . $nota;
            $unidades += $imprimir;
        }

        $minimos = [];
        foreach ($this->variantes as $id => $v) {
            $minimo = (int) $v['stock_minimo'];
            if ($minimo > 0 && empty($v['congelado_en']) && $quedan[$id] < $minimo) {
                $minimos[$id] = $quedan[$id] / $minimo;
            }
        }
        asort($minimos);
        foreach (array_keys($minimos) as $id) {
            $minimo = (int) $this->variantes[$id]['stock_minimo'];
            if (! isset($this->versiones[$id])) {
                $disenar[] = '• ' . $this->nombre($id) . ' — bajo mínimo';
                continue;
            }
            $falta     = $minimo - $quedan[$id];
            $unidades += $falta;
            $linea     = "• *{$falta} ×* " . $this->nombre($id) . " — {$quedan[$id]} de {$minimo}" . $this->sinValidar($id);
            if ($quedan[$id] === 0) {
                $agotadas[] = $linea;
            } else {
                $bajas[] = $linea;
            }
        }

        $partes = [];
        foreach ((new PiezaPartes())->resumenes(array_keys($this->variantes)) as $id => $r) {
            if ($r['imprimir']) {
                $partes[] = '• ' . $this->nombre($id) . ': ' . $this->limpio(implode(', ', $r['imprimir']));
            }
        }

        $bloques = [$unidades + count($partes) === 0
            ? '🖨 *Nada urgente que imprimir*: no hay piezas bajo mínimo ni pedidos con piezas pendientes.'
            : '🖨 *Para imprimir: ' . $unidades . ($unidades === 1 ? ' unidad*' : ' unidades*') . ($partes ? ' y partes sueltas' : '')];
        foreach ([
            '🔴 *Para pedidos*'                     => $pedidos,
            '🟠 *Se han acabado*'                   => $agotadas,
            '🟡 *Bajo mínimo*'                      => $bajas,
            '🧩 *Partes que faltan*'                => $partes,
            '✅ *Ya hay stock para estos pedidos*'  => $cubiertas,
            '✏️ *Sin versión que se pueda imprimir*' => $disenar,
        ] as $titulo => $lineas) {
            if ($lineas) {
                $bloques[] = $titulo . "\n" . implode("\n", array_slice($lineas, 0, self::MAX_POR_BLOQUE))
                    . (count($lineas) > self::MAX_POR_BLOQUE ? "\n…y " . (count($lineas) - self::MAX_POR_BLOQUE) . ' más' : '');
            }
        }
        if ($sueltas) {
            $bloques[] = '📝 *En pedidos, sin pieza enlazada*' . "\n" . implode(', ', array_slice($sueltas, 0, self::MAX_POR_BLOQUE))
                . (count($sueltas) > self::MAX_POR_BLOQUE ? ' y ' . (count($sueltas) - self::MAX_POR_BLOQUE) . ' más' : '');
        }

        return implode("\n\n", $bloques);
    }

    private function cargar(): void
    {
        foreach ((new PiezaVarianteModel())->select('piezas_variantes.*, f.nombre AS familia')
            ->join('piezas_familias f', 'f.id = piezas_variantes.familia_id')
            ->where('piezas_variantes.borrado_en', null)->where('f.borrado_en', null)->findAll() as $v) {
            $this->variantes[(int) $v['id']] = $v;
        }
        // Mismo criterio que Web::versionParaImprimir()
        foreach ((new PiezaVersionModel())->select('variante_id, numero, estado')
            ->whereIn('estado', ['validada', 'borrador', 'impresa'])->orderBy('numero')->findAll() as $ver) {
            $this->versiones[(int) $ver['variante_id']] = $ver;
        }
    }

    /** Líneas sin completar de pedidos abiertos, lo más urgente primero. */
    private function lineasPendientes(): array
    {
        $lineas = (new PiezaPedidoLineaModel())
            ->select('piezas_pedidos_lineas.*, p.estado, p.fecha_entrega, p.prioritario, p.orden AS orden_pedido')
            ->join('piezas_pedidos p', 'p.id = piezas_pedidos_lineas.pedido_id')
            ->whereIn('p.estado', PiezaPedidoModel::ABIERTOS)
            ->where('piezas_pedidos_lineas.cantidad > piezas_pedidos_lineas.cantidad_completada', null, false)
            ->findAll();

        $limite = date('Y-m-d', strtotime('+' . self::DIAS_URGENTE . ' days'));
        $peso   = static fn (array $l) => [
            match (true) {
                $l['fecha_entrega'] && $l['fecha_entrega'] <= $limite => 0,
                (bool) $l['prioritario']                              => 1,
                (bool) $l['fecha_entrega']                            => 2,
                default                                              => 3,
            },
            $l['fecha_entrega'] ?: '9999', (int) $l['orden_pedido'], (int) $l['pedido_id'], (int) $l['orden'],
        ];
        usort($lineas, static fn (array $a, array $b) => $peso($a) <=> $peso($b));

        return $lineas;
    }

    /** @return array<int,int> unidades por variante en placas recientes sin dar de alta (las viejas ya no se darán) */
    private function enCamino(): array
    {
        $filas = (new PiezaPlacaModel())->select('ve.variante_id, SUM(pv.cantidad - pv.fallidas) AS n')
            ->join('piezas_placas_versiones pv', 'pv.placa_id = piezas_placas.id')
            ->join('piezas_versiones ve', 've.id = pv.version_id')
            ->where('piezas_placas.inventario_sincronizado_en', null)
            ->where('piezas_placas.inventario_en_recuento', null)
            ->where('COALESCE(piezas_placas.impresa_en, piezas_placas.creado_en) >=', date('Y-m-d H:i:s', time() - self::DIAS_EN_CAMINO * DAY))
            ->groupBy('ve.variante_id')->findAll();

        return array_map(static fn ($n) => max(0, (int) $n), array_column($filas, 'n', 'variante_id'));
    }

    private function sinValidar(int $id): string
    {
        $v = $this->versiones[$id];

        return $v['estado'] === 'validada' ? '' : "\n   🧪 La v{$v['numero']} está sin validar: prueba una antes";
    }

    private function nombre(int $id): string
    {
        $v = $this->variantes[$id];

        return $this->limpio(preg_replace('/\s+base$/iu', '', trim($v['familia'] . ' ' . $v['nombre'])));
    }

    private function corto(string $texto, int $max): string
    {
        $texto = $this->limpio($texto);

        return mb_strlen($texto) > $max ? rtrim(mb_substr($texto, 0, $max - 1)) . '…' : $texto;
    }

    private function limpio(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['_', '*', '`', '[', ']'], ' ', $texto)));
    }
}
