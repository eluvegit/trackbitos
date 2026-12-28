<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Una placa descargada: fecha, nombre (autogenerado, editable) y la
 * bitácora de esa impresión (fase 38) — cuándo se imprimió de verdad, la
 * exposición, el peso de resina antes y después, y las notas y conclusiones
 * para la próxima. El contenido real —qué versiones llevaba y cuántas copias
 * de cada una— vive en PiezaPlacaVersionModel; las pruebas, en
 * PiezaPlacaPruebaModel; los enlaces a lo que hay fuera (Drive, fotos), en
 * PiezaPlacaEnlaceModel.
 */
class PiezaPlacaModel extends Model
{
    protected $table         = 'piezas_placas';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'creado_en';
    protected $updatedField  = '';

    /**
     * Cómo salió la placa, en una palabra. Mismo espíritu que el veredicto de
     * una versión (impresa → validada/descartada): mientras no se juzga es
     * null, no "regular" — no haber mirado todavía no es una nota media.
     */
    public const VEREDICTOS = [
        'buena'   => 'Salió bien',
        'regular' => 'Bien, pero con fallos',
        'repetir' => 'Hay que repetirla',
    ];

    protected $allowedFields = [
        'nombre', 'impresa_en', 'exposicion', 'peso_antes', 'peso_despues',
        'exp_capa', 'exp_base', 'altura_capa', 'espera_antes', 'espera_subir', 'espera_bajar',
        'notas', 'conclusiones',
        'resina', 'resina_id', 'temperatura', 'veredicto',
        'minutos_estimados', 'minutos_previstos', 'minutos_reales', 'numero_capas', 'resina_estimada',
        'origen_placa_id', 'es_reparto', 'descargada_en',
        'inventario_sincronizado_en', 'inventario_en_recuento',
        'enviada_en', 'enviada_a', 'impresora', 'poner_en', 'acaba_en',
    ];

    protected $validationRules = [
        'nombre' => 'required|max_length[150]',
        // La bitácora se rellena a trozos y a destiempo, así que todo lo suyo
        // es opcional; solo se comprueba que lo que llegue quepa y sea un peso
        // creíble (permit_empty deja pasar el campo en blanco).
        'exposicion'   => 'permit_empty|max_length[255]',
        'peso_antes'   => 'permit_empty|decimal|greater_than_equal_to[0]|less_than[1000000]',
        'peso_despues' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than[1000000]',
        'resina_estimada' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than[1000000]',
        'resina'       => 'permit_empty|max_length[120]',
        'temperatura'  => 'permit_empty|decimal|greater_than_equal_to[-50]|less_than[200]',
        'veredicto'    => 'permit_empty|in_list[buena,regular,repetir]',
        // Sin tope realista fijado: la mayoría de piezas rondan las
        // centenas, pero una pieza alta a capa fina puede pasar de mil.
        'numero_capas' => 'permit_empty|is_natural_no_zero',
    ];

    public const IMPRESORAS = ['OLD', 'NEW'];

    public const FEP_LIMITE = 60000;

    public function despeguesFep(): array
    {
        $filas = $this->select('impresora, COALESCE(SUM(numero_capas), 0) AS capas')
            ->whereIn('impresora', self::IMPRESORAS)
            ->where('COALESCE(impresa_en, poner_en, creado_en) <=', date('Y-m-d H:i:s'))
            ->groupBy('impresora')->findAll();
        $capas = array_column($filas, 'capas', 'impresora');

        $out = [];
        foreach (self::IMPRESORAS as $imp) {
            $n   = (int) ($capas[$imp] ?? 0);
            $pct = $n / self::FEP_LIMITE;
            $out[$imp] = [
                'capas' => $n,
                'pct'   => $pct,
                'nivel' => $pct >= 1 ? 'superado' : ($pct >= .95 ? 'peligro' : ($pct >= .8 ? 'aviso' : 'ok')),
            ];
        }

        return $out;
    }

    public const FUENTES_TIEMPO = [
        'minutos_estimados' => 'Programa',
        'minutos_previstos' => 'Máquina',
        'minutos_reales'    => 'Real',
    ];

    // minutos = porCapa · capas, por mínimos cuadrados sobre las placas con
    // capas que llevaban la misma espera total que la última: mezclar placas
    // con y sin esperas da una media que no vale para ninguna.
    public function reglasTiempo(): array
    {
        $espera = 'COALESCE(espera_antes, 0) + COALESCE(espera_subir, 0) + COALESCE(espera_bajar, 0)';
        $ultima = $this->select($espera . ' AS espera', false)->where('exp_capa IS NOT NULL')
            ->orderBy('creado_en', 'DESC')->orderBy('id', 'DESC')->first();
        if ($ultima) {
            $this->where('(' . $espera . ') = ' . (float) $ultima['espera'], null, false);
        }

        $filas = $this->select('numero_capas, ' . implode(', ', array_keys(self::FUENTES_TIEMPO)))
            ->where('numero_capas >', 0)
            ->findAll();

        $reglas = [];
        foreach (self::FUENTES_TIEMPO as $campo => $etiqueta) {
            $puntos = [];
            foreach ($filas as $f) {
                if ($f[$campo] !== null && (float) $f[$campo] > 0) {
                    $puntos[] = [(float) $f['numero_capas'], (float) $f[$campo]];
                }
            }
            $reglas[$campo] = ['etiqueta' => $etiqueta, 'n' => count($puntos)] + $this->ajusteLineal($puntos);
        }

        return $reglas;
    }

    private function ajusteLineal(array $puntos): array
    {
        if (!$puntos) {
            return ['porCapa' => null];
        }

        return ['porCapa' => array_sum(array_map(fn ($p) => $p[0] * $p[1], $puntos))
            / array_sum(array_map(fn ($p) => $p[0] ** 2, $puntos))];
    }
}
