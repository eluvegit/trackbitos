<?php

namespace App\Services;

/**
 * La receta de una resina en la impresora: exposición de capa y de base,
 * altura de capa y las tres esperas entre mover la placa y encender la luz.
 * La resina guarda la receta de partida; cada placa, la que usó de verdad.
 *
 * Tiempo = capas × (exposición + esperas + movimiento) + fijo. Exposición y
 * esperas se saben; el movimiento de la máquina y los minutos fijos (capas
 * base, arranque) se deducen de los tiempos reales de las placas, por
 * separado según la espera total que llevaban y según la impresora (OLD
 * tarda algo más por capa que NEW). El mismo reparto de grupos
 * está en public/assets/js/piezas-tiempos.js.
 */
class PiezaReceta
{
    public const CAMPOS = [
        'exp_capa'      => ['etiqueta' => 'Exposición', 'unidad' => 's', 'ayuda' => 'Segundos de luz en cada capa normal'],
        'exp_base'      => ['etiqueta' => 'Base', 'unidad' => 's', 'ayuda' => 'Segundos de luz en las capas de la base'],
        'altura_capa'   => ['etiqueta' => 'Capa', 'unidad' => 'mm', 'ayuda' => 'Altura de cada capa'],
        'espera_antes'  => ['etiqueta' => 'Antes de liberar', 'unidad' => 's', 'ayuda' => 'Tiempo de descanso antes de la liberación'],
        'espera_subir'  => ['etiqueta' => 'Tras liberar', 'unidad' => 's', 'ayuda' => 'Tiempo de descanso después de la liberación'],
        'espera_bajar'  => ['etiqueta' => 'Tras retirarse', 'unidad' => 's', 'ayuda' => 'Tiempo de descanso después de retirarse, antes de la siguiente exposición'],
    ];

    /** Placas mínimas con una misma espera total para fiarse solo de ellas. */
    private const MINIMO_GRUPO = 3;

    /** Entrada suelta (formulario, texto) → los campos, como número o null. */
    public static function normalizar(array $datos): array
    {
        $r = [];
        foreach (array_keys(self::CAMPOS) as $campo) {
            $v = str_replace(',', '.', trim((string) ($datos[$campo] ?? '')));
            $v = is_numeric($v) && (float) $v >= 0 ? min(999, (float) $v) : null;
            if ($campo === 'altura_capa' && $v !== null) {
                // "0.5mm" es como se venía apuntando 0,05.
                $v = $v > 0.2 ? $v / 10 : $v;
                $v = $v > 0 && $v <= 0.2 ? $v : null;
            }
            if ($campo === 'exp_capa' && $v !== null && $v <= 0) {
                $v = null;
            }
            $r[$campo] = $v === null ? null : round($v, $campo === 'altura_capa' ? 3 : 2);
        }

        return $r;
    }

    public static function de(?array $fila): array
    {
        return self::normalizar($fila ?? []);
    }

    public static function vacia(array $receta): bool
    {
        return array_filter($receta, static fn ($v) => $v !== null) === [];
    }

    /** "2s 36s 0.5mm TD 2-1.5-3s" → campos. Un rango ("2.5-2.85s") va a su media. */
    public static function desdeTexto(?string $texto): array
    {
        $t = str_replace(',', '.', (string) $texto);
        $d = [];
        if (preg_match('/TD\s*([\d.]+)\s*-\s*([\d.]+)\s*-\s*([\d.]+)/i', $t, $m)) {
            [, $d['espera_antes'], $d['espera_subir'], $d['espera_bajar']] = $m;
            $t = str_replace($m[0], '', $t);
        }
        if (preg_match('/([\d.]+)\s*mm/i', $t, $m)) {
            $d['altura_capa'] = $m[1];
            $t = str_replace($m[0], '', $t);
        }
        if (preg_match_all('/([\d.]+)(?:\s*-\s*([\d.]+))?\s*s/i', $t, $m, PREG_SET_ORDER)) {
            $valor = static fn (array $x) => isset($x[2]) ? ((float) $x[1] + (float) $x[2]) / 2 : $x[1];
            $d['exp_capa'] = $valor($m[0]);
            $d['exp_base'] = isset($m[1]) ? $valor($m[1]) : null;
        }

        return self::normalizar($d);
    }

    /** Campos → el texto corto que enseñan histórico y cuaderno. */
    public static function aTexto(array $r): ?string
    {
        $partes = [];
        if ($r['exp_capa'] !== null) {
            $partes[] = $r['exp_capa'] . 's';
        }
        if ($r['exp_base'] !== null) {
            $partes[] = $r['exp_base'] . 's' . ($r['exp_capa'] === null ? ' base' : '');
        }
        if ($r['altura_capa'] !== null) {
            $partes[] = $r['altura_capa'] . 'mm';
        }
        if (self::espera($r) > 0) {
            $partes[] = 'TD ' . implode('-', [$r['espera_antes'] ?? 0, $r['espera_subir'] ?? 0, $r['espera_bajar'] ?? 0]) . 's';
        }

        return $partes ? implode(' ', $partes) : null;
    }

    public static function espera(array $r): float
    {
        return (float) $r['espera_antes'] + (float) $r['espera_subir'] + (float) $r['espera_bajar'];
    }

    /** Lo aprendido de las placas: movimiento (s/capa) y fijo (min) por grupo de espera. */
    public function modelo(): array
    {
        $filas = db_connect()->table('piezas_placas')
            ->select('impresora, numero_capas, minutos_reales, ' . implode(', ', array_keys(self::CAMPOS)))
            ->where('numero_capas >', 0)->where('minutos_reales >', 0)->where('exp_capa IS NOT NULL')
            ->get()->getResultArray();

        $grupos = [];
        foreach ($filas as $f) {
            $r      = self::de($f);
            $espera = self::espera($r);
            $capas  = (int) $f['numero_capas'];
            $punto  = [$capas, $f['minutos_reales'] * 60 - $capas * ($r['exp_capa'] + $espera), (string) $f['impresora']];
            if ($punto[1] <= 0) {
                continue; // más rápida que su propia receta: tiempo mal apuntado
            }
            $grupos[$espera > 0 ? 'con' : 'sin'][] = $punto;
            if ($espera > 0) {
                $grupos[self::clave($espera)][] = $punto;
            }
        }

        $modelo = [];
        foreach ($grupos as $clave => $puntos) {
            if (count($puntos) >= self::MINIMO_GRUPO || $clave === 'con' || $clave === 'sin') {
                $modelo[$clave] = self::ajustar($puntos);
            }
        }

        return $modelo;
    }

    /** @return array{minutos: ?int, segCapa: ?float, fijo: float, n: int} */
    public static function calcular(?int $capas, array $receta, array $modelo, ?string $impresora = null): array
    {
        $espera = self::espera($receta);
        $g = $modelo[self::clave($espera)]
            ?? ($espera > 0 ? ($modelo['con'] ?? $modelo['sin'] ?? null) : ($modelo['sin'] ?? $modelo['con'] ?? null));
        if ($receta['exp_capa'] === null || $g === null) {
            return ['minutos' => null, 'segCapa' => null, 'fijo' => 0.0, 'n' => 0];
        }
        $segCapa = $receta['exp_capa'] + $espera + ($g['maquinas'][$impresora ?? ''] ?? $g['mov']);

        return [
            'minutos' => $capas > 0 ? (int) round($capas * $segCapa / 60 + $g['fijo']) : null,
            'segCapa' => $segCapa,
            'fijo'    => $g['fijo'],
            'n'       => $g['n'],
        ];
    }

    private static function clave(float $espera): string
    {
        return 'e' . number_format($espera, 2, '.', '');
    }

    /**
     * Mediana en vez de media, para que un tiempo mal apuntado no arrastre.
     * Los minutos fijos se prueban de 0 a 15 y gana el que menos se equivoca;
     * con pocas placas no hay forma de separarlos y se quedan en 5. Los
     * minutos fijos son comunes; el movimiento, propio de cada impresora que
     * tenga bastantes placas (`maquinas`) y común (`mov`) para el resto.
     */
    private static function ajustar(array $puntos): array
    {
        $porMaquina = [];
        foreach ($puntos as $p) {
            $porMaquina[$p[2] ?? ''][] = $p;
        }
        unset($porMaquina['']);
        $porMaquina = array_filter($porMaquina, static fn ($ps) => count($ps) >= self::MINIMO_GRUPO);

        $mejor = null;
        foreach (count($puntos) >= 5 ? range(0, 15) : [5] as $fijo) {
            $mov      = self::movimiento($puntos, $fijo);
            $maquinas = array_map(static fn ($ps) => self::movimiento($ps, $fijo), $porMaquina);
            $error    = array_sum(array_map(
                static fn ($p) => abs($p[0] * ($maquinas[$p[2] ?? ''] ?? $mov) + $fijo * 60 - $p[1]),
                $puntos
            )) / count($puntos) / 60;
            if ($mejor === null || $error < $mejor['error']) {
                $mejor = ['mov' => $mov, 'maquinas' => $maquinas, 'fijo' => (float) $fijo, 'n' => count($puntos), 'error' => $error];
            }
        }

        return $mejor;
    }

    /** Mediana de los segundos por capa que quedan tras quitar los minutos fijos. */
    private static function movimiento(array $puntos, int $fijo): float
    {
        $movs = array_map(static fn ($p) => max(0, ($p[1] - $fijo * 60) / $p[0]), $puntos);
        sort($movs);
        $mitad = intdiv(count($movs), 2);

        return round(count($movs) % 2 ? $movs[$mitad] : ($movs[$mitad - 1] + $movs[$mitad]) / 2, 4);
    }
}
