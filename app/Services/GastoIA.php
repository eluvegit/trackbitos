<?php

namespace App\Services;

/**
 * Lo que cuesta la API de Claude: apunta cada llamada y prepara los datos del
 * gráfico que va junto al logo. Nada de aquí puede romper la función que ha
 * llamado a la IA ni la cabecera: si falla (o falta la migración), se calla.
 */
class GastoIA
{
    /** Dólares por millón de tokens [entrada, salida]. Al usar un modelo nuevo, añadir su línea. */
    private const PRECIOS = [
        'claude-opus-5-6'   => [4, 20],
        'claude-opus-5-5'   => [4, 20],
        'claude-sonnet-5-6' => [2, 10],
        'claude-sonnet-5-5' => [2, 10],
        'claude-haiku-5-5'  => [0.10, 0.50],
        'claude-haiku-4-5'  => [1, 5],
    ];

    /** Haiku 5.5 multiplica por 5 su precio cuando la petición pasa de 100.000 tokens. */
    private const HAIKU_LARGO = [0.50, 2.50];

    /** Fichero que llama a RedEnlacesIA::llamar() → nombre que se enseña. */
    private const USOS = [
        'RedEnlacesIA'         => 'Enlaces · Descubre',
        'EnlacesPropuestas'    => 'Enlaces · títulos',
        'EnlacesRecopilacion'  => 'Enlaces · documentos',
        'EnlacesRecategorizar' => 'Enlaces · categorías',
        'InspiracionServicio'  => 'Inspiración',
        'InventarioPreguntas'  => 'Inventario · preguntas',
        'PiezaBuscador'        => 'Piezas · buscador',
        'PiezaDescripcionIA'   => 'Piezas · descripciones',
        'PiezaSalidaBot'       => 'Bot · albaranes',
        'PiezaPedidoBot'       => 'Bot · pedidos',
        'CompraBot'            => 'Bot · compra',
    ];

    /** Lo que llega de la otra web se apunta con esto delante; así se separa el total de cada una. */
    public const PREFIJO_STERCLICKS = 'Sterclicks · ';

    public static function nombreUso(string $fichero): string
    {
        $clase = basename(str_replace('\\', '/', $fichero), '.php');

        return self::USOS[$clase] ?? $clase;
    }

    /** null si el modelo no está en la tabla de precios. */
    public static function coste(string $modelo, int $entrada, int $salida): ?float
    {
        foreach (self::PRECIOS as $id => $precio) {
            // La API puede devolver el modelo con la fecha detrás (claude-haiku-4-5-20251001)
            if ($modelo === $id || preg_match('/^' . preg_quote($id, '/') . '-\d{8}$/', $modelo)) {
                [$e, $s] = $id === 'claude-haiku-5-5' && $entrada > 100000 ? self::HAIKU_LARGO : $precio;

                return ($entrada * $e + $salida * $s) / 1e6;
            }
        }

        return null;
    }

    /** @param mixed $respuesta cuerpo ya decodificado de /v1/messages; sin «usage» (un error) no se cobra ni se apunta */
    public static function registrar($respuesta, string $uso): void
    {
        try {
            $u = $respuesta['usage'] ?? null;
            if (! is_array($u)) {
                return;
            }
            // El modelo de la respuesta, no el pedido: con «fallbacks» puede contestar otro.
            $modelo = (string) ($respuesta['model'] ?? '');
            // La app no usa caché de prompts; si algún día la usa, esto cuenta de más, nunca de menos en las lecturas.
            $entrada = (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0);
            $salida  = (int) ($u['output_tokens'] ?? 0);
            $coste   = self::coste($modelo, $entrada, $salida);
            if ($coste === null) {
                log_message('warning', 'GastoIA: sin precio para {m}; se apunta a 0. Añádelo a GastoIA::PRECIOS.', ['m' => $modelo]);
            }
            \Config\Database::connect()->table('ia_gastos')->insert([
                'uso'        => mb_substr($uso, 0, 60),
                'modelo'     => mb_substr($modelo, 0, 80),
                'entrada'    => $entrada,
                'salida'     => $salida,
                'coste'      => number_format($coste ?? 0, 8, '.', ''),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'GastoIA: no se ha podido apuntar: {m}', ['m' => $e->getMessage()]);
        }
    }

    /** Resumen (consultado una vez por página) y qué número de cabecera es: [?array, int]. */
    public static function paraCabecera(): array
    {
        static $resumen = false, $vez = 0;
        if ($resumen === false) {
            $resumen = self::resumen();
        }

        return [$resumen, ++$vez];
    }

    /**
     * Todo lo que pinta la cabecera, en una consulta.
     *
     * @return array{dias: list<array{fecha: string, coste: float, n: int}>, hoy: float, mes: float, anterior: float, prevision: float|null, llamadas: int, usos: array<string, float>, webs: array<string, float>}|null
     */
    public static function resumen(int $dias = 30): ?array
    {
        try {
            $hoy      = new \DateTimeImmutable('today');
            $mes      = $hoy->format('Y-m');
            $mesAntes = $hoy->modify('first day of last month');
            $desde    = min($hoy->modify('-' . ($dias - 1) . ' days'), $mesAntes);

            $filas = \Config\Database::connect()->table('ia_gastos')
                ->select('DATE(created_at) AS fecha, uso, SUM(coste) AS coste, COUNT(*) AS n', false)
                ->where('created_at >=', $desde->format('Y-m-d 00:00:00'))
                ->groupBy('DATE(created_at), uso', false)
                ->get()->getResultArray();
        } catch (\Throwable $e) {
            return null; // sin migrar todavía: la cabecera sale como siempre
        }

        $porDia = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $f          = $hoy->modify("-{$i} days")->format('Y-m-d');
            $porDia[$f] = ['fecha' => $f, 'coste' => 0.0, 'n' => 0];
        }
        $total = $anterior = 0.0;
        $llamadas = 0;
        $usos = [];
        $webs = ['Trackbitos' => 0.0, 'Sterclicks' => 0.0];
        foreach ($filas as $r) {
            $c = (float) $r['coste'];
            if (isset($porDia[$r['fecha']])) {
                $porDia[$r['fecha']]['coste'] += $c;
                $porDia[$r['fecha']]['n'] += (int) $r['n'];
            }
            if (str_starts_with($r['fecha'], $mes)) {
                $total += $c;
                $llamadas += (int) $r['n'];
                $usos[$r['uso']] = ($usos[$r['uso']] ?? 0) + $c;
                $webs[str_starts_with($r['uso'], self::PREFIJO_STERCLICKS) ? 'Sterclicks' : 'Trackbitos'] += $c;
            } elseif (str_starts_with($r['fecha'], $mesAntes->format('Y-m'))) {
                $anterior += $c;
            }
        }
        arsort($usos);
        $dia = (int) $hoy->format('j');

        return [
            'dias'      => array_values($porDia),
            'hoy'       => $porDia[$hoy->format('Y-m-d')]['coste'],
            'mes'       => $total,
            'anterior'  => $anterior,
            // Con menos de cinco días de mes, la previsión sería un disparate
            'prevision' => $dia >= 5 ? $total / $dia * (int) $hoy->format('t') : null,
            'llamadas'  => $llamadas,
            'usos'      => $usos,
            'webs'      => $webs,
        ];
    }

    /** Siempre en dólares: 1,23 $ · 0,35 $ · <0,01 $ · 0 $ */
    public static function dinero(float $v): string
    {
        if ($v <= 0) {
            return '0 $';
        }

        return $v < 0.005 ? '<0,01 $' : number_format($v, 2, ',', '.') . ' $';
    }
}
