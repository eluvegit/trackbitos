<?php

namespace App\Services;

use App\Models\PiezaFamiliaModel;
use App\Models\PiezaPlacaModel;
use App\Models\PiezaPlacaVersionModel;
use App\Models\PiezaRenderModel;
use App\Models\PiezaStockMovimientoModel;
use App\Models\PiezaVarianteModel;

/**
 * Lo impreso en un día, separado en piezas nuevas (nunca antes había salido
 * una buena) y material extra (más copias de algo que ya se había impreso).
 * Solo cuenta lo que salió bien: cantidad − fallidas.
 */
class PiezaInformeImpresas
{
    private PiezaPlacaModel $placas;
    private PiezaPlacaVersionModel $lineas;

    public function __construct()
    {
        helper('piezas_imagenes');
        $this->placas = new PiezaPlacaModel();
        $this->lineas = new PiezaPlacaVersionModel();
    }

    /** @return array<string,int> 'Y-m-d' => nº de placas, el día más reciente primero */
    public function dias(): array
    {
        $filas = $this->placas->select('DATE(impresa_en) AS dia, COUNT(*) AS n', false)
            ->where('impresa_en IS NOT NULL', null, false)
            ->groupBy('dia')->orderBy('dia', 'DESC')->findAll();

        return array_map('intval', array_column($filas, 'n', 'dia'));
    }

    /**
     * @return array{nuevas: list<array{vid:int, nombre:string, n:int, img:?string}>, extra: list<array>, fallidas: int}
     */
    public function delDia(string $dia): array
    {
        $manana = date('Y-m-d', strtotime($dia . ' +1 day'));
        $filas  = $this->lineasImpresas()
            ->where('p.impresa_en >=', $dia)->where('p.impresa_en <', $manana)->findAll();

        $buenas   = [];
        $fallidas = 0;
        foreach ($filas as $f) {
            $vid          = (int) $f['variante_id'];
            $buenas[$vid] = ($buenas[$vid] ?? 0) + max(0, (int) $f['cantidad'] - (int) $f['fallidas']);
            $fallidas    += (int) $f['fallidas'];
        }
        $buenas = array_filter($buenas);
        if ($buenas === []) {
            return ['nuevas' => [], 'extra' => [], 'fallidas' => $fallidas];
        }

        $ids       = array_keys($buenas);
        $antes     = $this->yaImpresasAntes($ids, $dia);
        $variantes = (new PiezaVarianteModel())->whereIn('id', $ids)->findAll();
        $familias  = $variantes === [] ? [] : array_column(
            (new PiezaFamiliaModel())->whereIn('id', array_unique(array_column($variantes, 'familia_id')))->findAll(),
            'nombre',
            'id'
        );
        $fotos = $this->fotos($ids);

        $res = ['nuevas' => [], 'extra' => [], 'fallidas' => $fallidas];
        foreach ($variantes as $v) {
            $vid = (int) $v['id'];
            $res[isset($antes[$vid]) ? 'extra' : 'nuevas'][] = [
                'vid'    => $vid,
                'nombre' => trim(($familias[$v['familia_id']] ?? '') . ' ' . $v['nombre']),
                'n'      => $buenas[$vid],
                'img'    => $fotos[$vid] ?? null,
            ];
        }
        foreach (['nuevas', 'extra'] as $grupo) {
            usort($res[$grupo], static fn (array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre']));
        }

        return $res;
    }

    private function lineasImpresas(): PiezaPlacaVersionModel
    {
        return $this->lineas
            ->select('ve.variante_id, piezas_placas_versiones.cantidad, piezas_placas_versiones.fallidas')
            ->join('piezas_placas p', 'p.id = piezas_placas_versiones.placa_id')
            ->join('piezas_versiones ve', 've.id = piezas_placas_versiones.version_id');
    }

    /**
     * Con alguna copia buena en una placa anterior, o dadas de alta a mano en
     * el stock antes de ese día (impresas antes de que se apuntaran placas).
     *
     * @return array<int,int> las claves son los varianteId
     */
    private function yaImpresasAntes(array $ids, string $dia): array
    {
        $placas = $this->lineasImpresas()->whereIn('ve.variante_id', $ids)->where('p.impresa_en <', $dia)
            ->where('piezas_placas_versiones.cantidad > piezas_placas_versiones.fallidas', null, false)->findAll();
        $altas = (new PiezaStockMovimientoModel())->select('variante_id')->whereIn('variante_id', $ids)
            ->where('motivo', 'alta_manual')->where('delta >', 0)->where('creado_en <', $dia)->findAll();

        return array_flip(array_map('intval', array_column(array_merge($placas, $altas), 'variante_id')));
    }

    /** @return array<int,string> la foto más reciente de cada pieza */
    private function fotos(array $ids): array
    {
        $fotos = [];
        foreach ((new PiezaRenderModel())->whereIn('variante_id', $ids)->orderBy('subida_en', 'DESC')->findAll() as $r) {
            $vid = (int) $r['variante_id'];
            if (!isset($fotos[$vid]) && (!empty($r['ruta_imagen']) || !empty($r['hash_imagen']))) {
                $fotos[$vid] = imagen_pieza($r, 'render', PiezaImagenesPublicas::MINIATURA);
            }
        }

        return $fotos;
    }
}
