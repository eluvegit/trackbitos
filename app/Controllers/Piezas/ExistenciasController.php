<?php

namespace App\Controllers\Piezas;

use App\Controllers\BaseController;
use App\Models\PiezaCategoriaModel;
use App\Models\PiezaEstucheModel;
use App\Models\PiezaFamiliaModel;
use App\Models\PiezaHuecoModel;
use App\Models\PiezaRenderModel;
use App\Models\PiezaVarianteModel;
use App\Services\PiezaInventario;
use App\Services\PiezaPartes;

/**
 * Existencias (fase 60): inventario de piezas fisicas producidas, contado
 * por variante. El alta automatica de lo impreso la dispara el boton de la
 * bitacora (Web::inventarioSincronizar); el alta/baja a mano vive aqui.
 *
 * Semaforo por variante: rojo a cero, amarillo entre 1 y el minimo
 * (piezas_variantes.stock_minimo), verde por encima del minimo.
 */
class ExistenciasController extends BaseController
{
    protected $helpers = ['url', 'form', 'piezas_imagenes'];

    private const FILTROS = ['existencias', 'bajo-minimo', 'sin-stock', 'todas'];

    private PiezaInventario $inventario;
    private PiezaVarianteModel $variantes;
    private PiezaFamiliaModel $familias;
    private PiezaRenderModel $renders;
    private PiezaCategoriaModel $categorias;
    private PiezaEstucheModel $estuches;
    private PiezaHuecoModel $huecos;

    public function __construct()
    {
        $this->inventario = new PiezaInventario();
        $this->variantes  = new PiezaVarianteModel();
        $this->familias   = new PiezaFamiliaModel();
        $this->renders    = new PiezaRenderModel();
        $this->categorias = new PiezaCategoriaModel();
        $this->estuches   = new PiezaEstucheModel();
        $this->huecos     = new PiezaHuecoModel();
    }

    public function index()
    {
        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_existencias_nueva', $nueva === '1');
        }
        $vistaNueva = session('piezas_existencias_nueva') !== false;

        $vista  = $this->request->getGet('vista') === 'lista' ? 'lista' : 'galeria';
        $filtro = in_array($this->request->getGet('filtro'), self::FILTROS, true)
            ? $this->request->getGet('filtro')
            : 'todas';

        // Categoría: id numérico, 'sin' (sin clasificar) o '' (todas). Se
        // combina con el filtro de stock — son ejes distintos.
        $categoria    = (string) $this->request->getGet('categoria');
        $catValida    = $categoria === 'sin' || ($categoria !== '' && ctype_digit($categoria));
        $categoriaSel = $catValida ? $categoria : '';

        // Visibilidad en sterclicks: otro eje transversal, como la categoría.
        // No es un filtro de stock más, es "enséñame solo lo que de verdad
        // hay que llevar controlado" y se combina con todos los demás. Va
        // encendido por defecto: se apaga explícitamente con sterclicks=0.
        $soloSterclicks = $this->request->getGet('sterclicks') !== '0';

        $desglose = $this->inventario->desglose();

        $familias = [];
        foreach ($this->familias->findAll() as $f) {
            $familias[(int) $f['id']] = $f;
        }

        $categorias   = $this->categorias->ordenadas();
        $catVisibleSt = [];
        foreach ($categorias as $c) {
            $catVisibleSt[(int) $c['id']] = !empty($c['visible_sterclicks']);
        }

        $variantes = $this->variantes
            ->where('borrado_en', null)
            ->orderBy('familia_id')->orderBy('nombre')
            ->findAll();

        // Todas las de la categoría elegida (los contadores de la cabecera
        // salen de aquí); el filtro de stock solo decide qué se pinta.
        $todas = [];
        foreach ($variantes as $v) {
            $familia = $familias[(int) $v['familia_id']] ?? null;
            $catFam  = $familia['categoria_id'] ?? null;

            // Familia en la papelera = toda la pieza lo está, aunque la
            // variante no tenga fecha propia: ni sale ni cuenta (totalGlobal).
            if ($familia !== null && $familia['borrado_en'] !== null) {
                continue;
            }
            if ($categoriaSel === 'sin' && $catFam !== null) {
                continue;
            }
            if ($categoriaSel !== '' && $categoriaSel !== 'sin' && (int) $catFam !== (int) $categoriaSel) {
                continue;
            }

            $d      = $desglose[(int) $v['id']] ?? ['total' => 0, 'hueco' => 0, 'ultimas' => 0, 'impresas' => 0, 'pedido' => 0];
            $s      = $d['total'];
            $minimo = (int) ($v['stock_minimo'] ?? 0);

            // Visible en sterclicks = de verdad llega al catálogo: su propio
            // interruptor y los de su familia y su categoría, los tres
            // encendidos (misma cascada que SterclicksApi::catalogo y que lo
            // que deja ver el índice). Si cualquiera de los tres está
            // apagado, la pieza no se publica y aquí cuenta como oculta.
            $padresVisibles = ($familia === null || !empty($familia['visible_sterclicks']))
                && ($catFam === null || ($catVisibleSt[(int) $catFam] ?? true));
            $visibleSterclicks = !empty($v['visible_sterclicks']) && $padresVisibles;

            if ($soloSterclicks && !$visibleSterclicks) {
                continue;
            }

            $todas[] = [
                'variante' => $v,
                'familia'  => $familia,
                'nombre'   => trim(($familia['nombre'] ?? '') . ' ' . $v['nombre']),
                'stock'    => $s,
                'desglose' => $d,
                'minimo'   => $minimo,
                'estado'   => $s <= 0 ? 'cero' : ($minimo > 0 && $s < $minimo ? 'bajo' : 'ok'),
                // "Bajo mínimo" = por debajo del mínimo fijado, incluidas las
                // que están a cero (son las más urgentes). El semáforo las
                // sigue pintando en rojo; el filtro no las deja fuera.
                'bajoMinimo' => $minimo > 0 && $s < $minimo,
                'visibleSterclicks' => $visibleSterclicks,
                'padresVisibles'    => $padresVisibles,
            ];
        }

        $filas = array_values(array_filter($todas, static function (array $f) use ($filtro) {
            $tiene = $f['stock'] > 0;

            return match ($filtro) {
                'existencias' => $tiene,
                'bajo-minimo' => $f['bajoMinimo'],
                'sin-stock'   => !$tiene,
                default       => true,
            };
        }));

        // Imágenes solo en galería y solo de lo que se va a pintar: el
        // render más reciente de cada variante (con versión o suelto).
        $imagenes = [];
        // "Dónde está", igual que la ficha de la variante pero resuelto en
        // una sola pasada para toda la galería: el código del hueco de cada
        // una, para verlo de un vistazo sin entrar pieza por pieza.
        $ubicaciones = [];
        if (($vista === 'galeria' || $vistaNueva) && $filas !== []) {
            $ids = array_map(static fn (array $f) => (int) $f['variante']['id'], $filas);
            foreach ($this->renders->whereIn('variante_id', $ids)->orderBy('subida_en', 'DESC')->findAll() as $r) {
                $vid = (int) $r['variante_id'];
                if (isset($imagenes[$vid]) || (empty($r['ruta_imagen']) && empty($r['hash_imagen']))) {
                    continue;
                }
                $imagenes[$vid] = [
                    't' => imagen_pieza($r, 'render', 't'),
                    'v' => imagen_pieza($r, 'render', 'v'),
                ];
            }

            $codigoPorHuecoId = [];
            foreach ($this->estuches->ordenados() as $est) {
                foreach ($this->huecos->deEstuche((int) $est['id']) as $h) {
                    $codigoPorHuecoId[(int) $h['id']] = PiezaHuecoModel::codigoCompleto($est, $h);
                }
            }
            foreach ($filas as $f) {
                $huecoId = (int) ($f['variante']['hueco_predeterminado_id'] ?? 0);
                $ubicaciones[(int) $f['variante']['id']] = $huecoId > 0 ? [$codigoPorHuecoId[$huecoId] ?? '?'] : [];
            }
        }

        return view($vistaNueva ? 'piezas/existencias/index_nueva' : 'piezas/existencias/index', [
            'filas'        => $filas,
            'vista'        => $vista,
            'filtro'       => $filtro,
            'imagenes'     => $imagenes,
            'ubicaciones'  => $ubicaciones,
            'huecosDisponibles' => $vistaNueva ? $this->huecosDisponibles() : [],
            'partesPieza'  => (new PiezaPartes())->resumenes([]),
            'categorias'     => $categorias,
            'categoriaSel'   => $categoriaSel,
            'soloSterclicks' => $soloSterclicks,
            'totales'        => [
                // Todo lo que existe, con o sin filtros; 'unidades' es solo
                // lo de la categoría / visibilidad elegidas.
                'unidadesTotal' => $this->inventario->totalGlobal(),
                'unidades' => array_sum(array_map(static fn (array $f) => max(0, $f['stock']), $todas)),
                'conStock' => count(array_filter($todas, static fn (array $f) => $f['stock'] > 0)),
                'bajo'     => count(array_filter($todas, static fn (array $f) => $f['bajoMinimo'])),
            ],
        ]);
    }

    public function variante(int $id)
    {
        $variante = $this->variantes->find($id);
        if (!$variante) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa variante no existe.');
        }

        $desglose = $this->inventario->desglose([$id])[$id] ?? ['total' => 0, 'hueco' => 0, 'ultimas' => 0, 'impresas' => 0, 'pedido' => 0];
        $stock    = $desglose['total'];
        $minimo   = (int) ($variante['stock_minimo'] ?? 0);

        $huecosDisponibles = $this->huecosDisponibles();
        $huecosPorId = [];
        foreach ($huecosDisponibles as $hd) {
            $huecosPorId[(int) $hd['hueco']['id']] = ['hueco' => $hd['hueco'], 'codigo' => $hd['codigo']];
        }

        $huecoId = $this->inventario->huecoDeVariante($id);

        $imagen = null;
        foreach ($this->renders->where('variante_id', $id)->orderBy('subida_en', 'DESC')->findAll() as $r) {
            if (!empty($r['ruta_imagen']) || !empty($r['hash_imagen'])) {
                $imagen = ['vista' => imagen_pieza($r, 'render', 'v'), 'original' => site_url('piezas/render/' . (int) $r['id'] . '/imagen')];
                break;
            }
        }

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_existencias_nueva', $nueva === '1');
        }
        return view(session('piezas_existencias_nueva') !== false ? 'piezas/existencias/variante_nueva' : 'piezas/existencias/variante', [
            'variante'   => $variante,
            'familia'    => $this->familias->find($variante['familia_id']),
            'stock'      => $stock,
            'desglose'   => $desglose,
            'minimo'     => $minimo,
            'estado'     => $stock <= 0 ? 'cero' : ($minimo > 0 && $stock < $minimo ? 'bajo' : 'ok'),
            'historial'  => $this->inventario->historialDeVariante($id),
            'hueco'      => $huecoId !== null ? ($huecosPorId[$huecoId] ?? null) : null,
            'huecosDisponibles' => $huecosDisponibles,
            'imagen'     => $imagen,
            'partes'     => (new PiezaPartes())->resumenDe($id),
            'historialPartes' => (new PiezaPartes())->historialDe($id),
        ]);
    }

    public function movimientosDe(int $id)
    {
        $variante = $this->variantes->find($id);
        if (!$variante) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa variante no existe.');
        }

        $pasos = $this->pasosDe(array_reverse($this->inventario->historialDeVariante($id)));

        $huecoId = $this->inventario->huecoDeVariante($id);
        $hueco   = $huecoId !== null ? $this->huecos->find($huecoId) : null;
        $estuche = $hueco ? $this->estuches->find($hueco['estuche_id']) : null;

        return view('piezas/existencias/movimientos', [
            'variante' => $variante,
            'familia'  => $this->familias->find($variante['familia_id']),
            'pasos'    => array_reverse($pasos),
            'stock'    => $this->inventario->desglose([$id])[$id]['total'] ?? 0,
            'codigo'   => $estuche ? PiezaHuecoModel::codigoCompleto($estuche, $hueco) : null,
            'fotos'    => $this->fotosDePasos($pasos),
        ]);
    }

    /**
     * Los movimientos, del más viejo al más nuevo, con lo que quedaba en cada
     * sitio después de cada uno. Los dos apuntes de un traslado van en un paso.
     */
    private function pasosDe(array $movimientos): array
    {
        $en    = ['hueco' => 0, 'ultimas' => 0, 'impresas' => 0, 'pedido' => 0];
        $pasos = [];
        for ($i = 0, $n = count($movimientos); $i < $n; $i++) {
            $m     = $movimientos[$i];
            $delta = (int) $m['delta'];
            $sitio = $m['caja'] ?? 'hueco';
            $antes = $en[$sitio];
            $en[$sitio] += $delta;

            $paso = [
                'tipo'     => $delta > 0 ? 'entrada' : 'salida',
                'delta'    => $delta,
                'motivo'   => $m['motivo'],
                'nota'     => trim((string) $m['nota']),
                'fecha'    => $m['creado_en'],
                'editado'  => $m['origen'] === 'placa' && $m['actualizado_en'] && $m['actualizado_en'] !== $m['creado_en'] ? $m['actualizado_en'] : null,
                'placa_id' => (int) $m['placa_id'] ?: null,
                'salida_id' => (int) $m['salida_id'] ?: null,
                'sitio'    => $sitio,
                'marcaba'  => $antes,
                'habia'    => $en[$sitio],
            ];

            if (in_array($m['motivo'], ['guardado', 'cambio_caja'], true)) {
                $paso['tipo'] = 'traslado';
                $par = $movimientos[$i + 1] ?? null;
                if ($par && $par['motivo'] === $m['motivo'] && $par['creado_en'] === $m['creado_en'] && (int) $par['delta'] === -$delta) {
                    $otro = $par['caja'] ?? 'hueco';
                    $en[$otro] += (int) $par['delta'];
                    $paso['de'] = $delta < 0 ? $sitio : $otro;
                    $paso['a']  = $delta < 0 ? $otro : $sitio;
                    $i++;
                }
            } elseif (preg_match('/^recuento(?! de existencias inicial)/i', $paso['nota']) && $m['origen'] === 'manual') {
                $paso['tipo'] = 'recuento';
            }

            $paso['en']    = $en;
            $paso['total'] = array_sum($en);
            $pasos[] = $paso;
        }

        return $pasos;
    }

    /** @return array{placa: array<int,array>, salida: array<int,array>} id => ['mini' => url, 'vista' => url] */
    private function fotosDePasos(array $pasos): array
    {
        $fotos    = ['placa' => [], 'salida' => []];
        $placas   = array_values(array_unique(array_filter(array_column($pasos, 'placa_id'))));
        $albaranes = array_values(array_unique(array_filter(array_column($pasos, 'salida_id'))));
        if ($placas !== []) {
            foreach ((new \App\Models\PiezaPlacaImagenModel())->whereIn('placa_id', $placas)->orderBy('orden')->orderBy('id')->findAll() as $f) {
                $fotos['placa'][(int) $f['placa_id']] ??= ['mini' => imagen_pieza($f, 'placa-imagen'), 'vista' => imagen_pieza($f, 'placa-imagen', 'v')];
            }
        }
        if ($albaranes !== []) {
            foreach ((new \App\Models\PiezaSalidaModel())->whereIn('id', $albaranes)->findAll() as $s) {
                if (!empty($s['ruta_imagen']) || !empty($s['hash_imagen'])) {
                    $fotos['salida'][(int) $s['id']] = ['mini' => imagen_pieza($s, 'salidas'), 'vista' => imagen_pieza($s, 'salidas', 'v')];
                }
            }
        }

        return $fotos;
    }

    public function parteCrear(int $id)
    {
        // Se añaden desde el stock de la variante o desde su ficha (volver=ficha).
        $volver = site_url(($this->request->getPost('volver') === 'ficha' ? 'piezas/variante/' : 'piezas/existencias/') . $id) . '#partes';
        $nombre = trim((string) $this->request->getPost('nombre'));
        if (!$this->variantes->find($id) || $nombre === '') {
            return redirect()->to($volver)->with('error', 'Escribe el nombre de la parte.');
        }
        (new PiezaPartes())->crear($id, $nombre, (int) $this->request->getPost('por_unidad') ?: 1);

        return redirect()->to($volver)->with('success', 'Parte añadida.');
    }

    public function parteActualizar(int $parteId)
    {
        $servicio = new PiezaPartes();
        $parte = $servicio->parte($parteId);
        if (!$parte) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa parte no existe.');
        }
        $volver = site_url('piezas/existencias/' . (int) $parte['variante_id']) . '#partes';
        if ($this->request->getPost('borrar')) {
            $servicio->borrar($parteId);

            return redirect()->to($volver)->with('success', 'Parte quitada.' . $this->textoMontadas($servicio->autoMontar([(int) $parte['variante_id']])));
        }
        $nombre = trim((string) $this->request->getPost('nombre')) ?: $parte['nombre'];
        $servicio->actualizar($parteId, $nombre, (int) $this->request->getPost('por_unidad') ?: 1);

        return redirect()->to($volver)->with('success', 'Parte guardada.' . $this->textoMontadas($servicio->autoMontar([(int) $parte['variante_id']])));
    }

    public function parteMovimiento(int $parteId)
    {
        $servicio = new PiezaPartes();
        $parte = $servicio->parte($parteId);
        if (!$parte) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa parte no existe.');
        }
        $volver = site_url('piezas/existencias/' . (int) $parte['variante_id']) . '#partes';
        $cantidad = (int) $this->request->getPost('cantidad');
        $motivo = (string) $this->request->getPost('motivo');
        if ($cantidad < 1 || !in_array($motivo, ['rota', 'suelta', 'ajuste_mas', 'ajuste_menos'], true)) {
            return redirect()->to($volver)->with('error', 'Indica una cantidad de al menos 1.');
        }
        $delta = in_array($motivo, ['rota', 'ajuste_menos'], true) ? -$cantidad : $cantidad;
        $servicio->movimiento($parteId, $delta, str_starts_with($motivo, 'ajuste') ? 'ajuste' : $motivo, trim((string) $this->request->getPost('nota')) ?: null);

        return redirect()->to($volver)->with('success', ($delta > 0 ? '+' : '') . $delta . ' ' . $parte['nombre'] . '.' . $this->textoMontadas($servicio->autoMontar([(int) $parte['variante_id']])));
    }

    private function textoMontadas(int $n): string
    {
        return $n > 0 ? ' Con lo suelto se ha' . ($n > 1 ? 'n montado ' . $n . ' unidades' : ' montado 1 unidad') . ': +' . $n . ' en stock.' : '';
    }

    public function parteMovimientoBorrar(int $movId)
    {
        $servicio = new PiezaPartes();
        $vid = $servicio->borrarMovimiento($movId);
        $montadas = $vid ? $servicio->autoMontar([$vid]) : 0;

        return redirect()->to($vid ? site_url('piezas/existencias/' . $vid) . '#partes' : site_url('piezas/existencias'))
            ->with($vid ? 'success' : 'error', $vid ? 'Movimiento de parte borrado.' . $this->textoMontadas($montadas) : 'Ese movimiento no se puede borrar aquí: viene de una placa o es de un montaje automático (si sobra, corrige las partes).');
    }

    /**
     * Mete en un hueco una pieza que no tiene ninguno, tenga stock o no. Lo
     * que estuviera sin asignar va con ella.
     */
    public function asignarSueltos(int $id)
    {
        $volver = site_url('piezas/existencias/' . $id);

        $variante = $this->variantes->find($id);
        if (!$variante) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa variante no existe.');
        }

        $huecoId = (int) $this->request->getPost('hueco_id') ?: null;
        if ($huecoId === null || !$this->huecos->find($huecoId)) {
            return redirect()->to($volver)->with('error', 'Elige en qué hueco va.');
        }

        if ($error = $this->errorOtroHueco($id, $huecoId)) {
            return redirect()->to($volver)->with('error', $error);
        }

        $this->inventario->colocarEnHueco($id, $huecoId);

        return redirect()->to($volver)->with('success', 'Pieza colocada en su hueco.');
    }

    /**
     * Borra un movimiento manual metido por error (p. ej. una alta
     * duplicada al colocar una pieza en un hueco). Solo admite movimientos
     * origen='manual' — ver PiezaInventario::borrarMovimientoManual().
     */
    public function borrarMovimiento(int $id)
    {
        $ok = $this->inventario->borrarMovimientoManual($id);

        $varianteId = (int) $this->request->getPost('variante_id');
        $volver      = $varianteId > 0
            ? site_url('piezas/existencias/' . $varianteId)
            : site_url('piezas/existencias');

        return redirect()->to($volver)->with($ok ? 'success' : 'error', $ok
            ? 'Movimiento borrado.'
            : 'Ese movimiento no existe o no se puede borrar a mano (es un reflejo de una placa, un traslado o un montaje con partes).');
    }

    public function movimiento()
    {
        $varianteId = (int) $this->request->getPost('variante_id');
        $sentido    = (string) $this->request->getPost('sentido');
        $cantidad   = (int) $this->request->getPost('cantidad');
        $nota       = trim((string) $this->request->getPost('nota'));
        $huecoId    = (int) $this->request->getPost('ubicacion_id') ?: null;

        // De dónde sale una baja: del hueco de la pieza (o de lo que tiene
        // sin ubicación) o de una de las cajas. Por defecto, el hueco.
        // Una baja del hueco no lleva ubicación: se resta de donde viva la
        // pieza (PiezaStockMovimientoModel::reparto()).
        $origen = (string) $this->request->getPost('origen');
        $caja   = $sentido === 'baja' && isset(PiezaInventario::CAJAS[$origen]) ? $origen : null;

        if ($sentido === 'baja') {
            $huecoId = null;
        } elseif ($huecoId !== null && !$this->huecos->find($huecoId)) {
            $huecoId = null;
        }

        $variante = $this->variantes->find($varianteId);
        $volver   = $this->volverA($variante ? $varianteId : null);

        $error = !$variante ? 'Esa variante no existe.'
            : (!in_array($sentido, ['alta', 'baja'], true) || $cantidad < 1 ? 'Indica una cantidad de al menos 1.'
            : ($nota === '' ? 'Escribe el motivo del movimiento.' : null));
        // Una caja no puede quedar en negativo: de ahí solo sale lo que hay.
        if ($error === null && $caja !== null) {
            $hay = $this->inventario->desgloseDe($varianteId)[$caja];
            if ($cantidad > $hay) {
                $error = 'En «' . PiezaInventario::CAJAS[$caja] . '» solo hay ' . $hay . ' de esa pieza.';
            }
        }
        if ($error !== null) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $error])
                : redirect()->to($volver)->with('error', $error);
        }

        if ($sentido === 'alta') {
            $actual = $this->inventario->huecoDeVariante($varianteId);
            if ($huecoId === null) {
                $huecoId = $actual;
            } elseif ($error = $this->errorOtroHueco($varianteId, $huecoId)) {
                return redirect()->to($volver)->with('error', $error);
            } elseif ($actual === null) {
                $this->inventario->colocarEnHueco($varianteId, $huecoId);
            }
        }

        $delta  = $sentido === 'alta' ? $cantidad : -$cantidad;
        $motivo = $sentido === 'alta' ? 'alta_manual' : 'baja_manual';
        $this->inventario->movimientoManual($varianteId, $delta, $motivo, $nota, $huecoId, $caja);

        $desglose = $this->inventario->desgloseDe($varianteId);
        $nuevo    = $desglose['total'];
        $aviso    = $nuevo < 0 ? ' Ojo: el stock queda en negativo.'
            : ($desglose['hueco'] < 0 ? ' Ojo: fuera de las cajas queda en negativo; quizá la baja era de una caja.' : '');
        $mensaje  = 'Movimiento registrado. Stock total: ' . $nuevo . '.' . $aviso;

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'stock' => $nuevo, 'desglose' => $desglose, 'mensaje' => $mensaje]);
        }

        return redirect()->to($volver)->with('success', $mensaje);
    }

    /**
     * Pasa unidades entre el hueco de la pieza y las cajas (últimas
     * impresas, pendientes, pedido; modal común piezas/_modal_traslado_stock). Es lo mismo que
     * hacen los botones de Cajas: un par −n/+n que no cambia el total, y se
     * puede deshacer desde Cajas («Lo último que has movido»).
     */
    public function traslado()
    {
        $varianteId = (int) $this->request->getPost('variante_id');
        $de         = (string) $this->request->getPost('de');
        $a          = (string) $this->request->getPost('a');
        $cantidad   = (int) $this->request->getPost('cantidad');
        $huecoId    = (int) $this->request->getPost('ubicacion_id') ?: null;

        $variante = $this->variantes->find($varianteId);
        $volver   = $this->volverA($variante ? $varianteId : null);
        $nombres  = ['hueco' => 'su hueco', 'ultimas' => 'últimas impresas', 'impresas' => 'la caja de pendientes', 'pedido' => 'la caja de pedido'];
        $sitios   = array_keys($nombres);

        $error = null;
        if (!$variante) {
            $error = 'Esa variante no existe.';
        } elseif (!in_array($de, $sitios, true) || !in_array($a, $sitios, true) || $de === $a) {
            $error = 'Elige de dónde y a dónde van.';
        } elseif ($cantidad < 1) {
            $error = 'Indica una cantidad de al menos 1.';
        } else {
            $hay = $this->inventario->desgloseDe($varianteId)[$de];
            if ($cantidad > $hay) {
                $error = 'En ' . $nombres[$de] . ' solo hay ' . max(0, $hay) . ' de esa pieza.';
            }
        }
        $tieneHueco = $variante && $this->inventario->huecoDeVariante($varianteId) !== null;
        if ($error === null && $a === 'hueco' && !$tieneHueco && ($huecoId === null || !$this->huecos->find($huecoId))) {
            $error = 'Esa pieza no tiene hueco: elige uno.';
        }
        if ($error !== null) {
            return redirect()->to($volver)->with('error', $error);
        }

        if ($a === 'hueco') {
            $this->inventario->guardarDeCaja($varianteId, $de, $cantidad, $tieneHueco ? null : $huecoId);
        } elseif ($de === 'hueco') {
            $this->inventario->meterEnCaja($varianteId, $a, $cantidad);
        } else {
            $this->inventario->cambiarDeCaja($varianteId, $de, $a, $cantidad);
        }

        $d = $this->inventario->desgloseDe($varianteId);

        return redirect()->to($volver)->with('success', $cantidad . ' pieza(s) pasada(s) de ' . $nombres[$de] . ' a ' . $nombres[$a]
            . '. Ahora: hueco ' . $d['hueco'] . ($d['ultimas'] ? ' · últimas impresas ' . $d['ultimas'] : '') . ' · pendientes ' . $d['impresas'] . ' · pedido ' . $d['pedido'] . ' (total ' . $d['total'] . ', sin cambios).');
    }

    /**
     * Fija (o quita) el hueco de una pieza desde la bitácora. Lo que salga
     * de sus placas irá ahí (PiezaInventario::sincronizarPlaca()), y lo que
     * tuviera sin asignar se coloca ya.
     */
    public function fijarHuecoPredeterminado(int $id)
    {
        $variante = $this->variantes->find($id);
        if (!$variante) {
            $mensaje = 'Esa variante no existe.';

            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje])
                : redirect()->back()->with('error', $mensaje);
        }

        $huecoId = (int) $this->request->getPost('hueco_id') ?: null;
        $hueco   = $huecoId !== null ? $this->huecos->find($huecoId) : null;
        if ($huecoId !== null && !$hueco) {
            $mensaje = 'Ese hueco no existe.';

            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje])
                : redirect()->back()->with('error', $mensaje);
        }

        if ($huecoId !== null && ($mensaje = $this->errorOtroHueco($id, $huecoId))) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje])
                : redirect()->back()->with('error', $mensaje);
        }

        $this->inventario->colocarEnHueco($id, $huecoId);

        $mensaje = $huecoId === null ? 'Hueco quitado.' : 'Hueco fijado.';

        if ($this->request->isAJAX()) {
            // El JS repinta solo la fila de esta variante (badge + botón
            // "Fijar"), sin volver a pedir el panel entero al servidor.
            $codigo = null;
            if ($hueco) {
                $estuche = $this->estuches->find($hueco['estuche_id']);
                $codigo  = $estuche ? PiezaHuecoModel::codigoCompleto($estuche, $hueco) : $hueco['codigo'];
            }

            return $this->response->setJSON([
                'ok'      => true,
                'mensaje' => $mensaje,
                'huecoId' => $huecoId,
                'codigo'  => $codigo,
            ]);
        }

        return redirect()->back()->with('success', $mensaje);
    }

    public function minimo(int $id)
    {
        $variante = $this->variantes->find($id);
        if (!$variante) {
            return redirect()->to(site_url('piezas/existencias'))->with('error', 'Esa variante no existe.');
        }

        $min = max(0, (int) $this->request->getPost('stock_minimo'));
        $this->variantes->update($id, ['stock_minimo' => $min]);

        return redirect()->to(site_url('piezas/existencias/' . $id))
            ->with('success', $min > 0 ? 'Mínimo fijado en ' . $min . '.' : 'Mínimo quitado.');
    }

    /**
     * Huecos para los <select> de los modales comunes, en orden de
     * estuche, con su código completo ("E1H2") y si está libre.
     *
     * @return list<array{estuche:array, hueco:array, codigo:string, libre:bool}>
     */
    private function huecosDisponibles(): array
    {
        $salida   = [];
        $ocupados = $this->inventario->huecosOcupados();
        foreach ($this->estuches->ordenados() as $e) {
            foreach ($this->huecos->deEstuche((int) $e['id']) as $h) {
                $salida[] = ['estuche' => $e, 'hueco' => $h, 'codigo' => PiezaHuecoModel::codigoCompleto($e, $h), 'libre' => !isset($ocupados[(int) $h['id']])];
            }
        }

        return $salida;
    }

    /**
     * A dónde volver tras un modal común: la pantalla que lo abrió (campo
     * 'volver', solo rutas de piezas/) o, si no, la ficha de stock.
     */
    private function volverA(?int $varianteId): string
    {
        $pedido = (string) $this->request->getPost('volver');
        if ($pedido === 'ubicaciones') {
            return site_url('piezas/ubicaciones');
        }
        if (preg_match('#^piezas(/[A-Za-z0-9_\-/]*)?(\?[A-Za-z0-9_\-=&%.]*)?$#', $pedido)) {
            return site_url($pedido);
        }

        return site_url($varianteId !== null ? 'piezas/existencias/' . $varianteId : 'piezas/existencias');
    }

    private function errorOtroHueco(int $varianteId, int $huecoId): ?string
    {
        $actual = $this->inventario->huecoDeVariante($varianteId);
        if ($actual === null || $actual === $huecoId) {
            return null;
        }

        $hueco   = $this->huecos->find($actual);
        $estuche = $hueco ? $this->estuches->find($hueco['estuche_id']) : null;
        $codigo  = $estuche ? PiezaHuecoModel::codigoCompleto($estuche, $hueco) : ($hueco['codigo'] ?? '#' . $actual);

        return 'Esta pieza ya está en el hueco «' . $codigo . '» y solo puede estar en uno. '
            . 'Muévela desde allí o usa «Traer pieza aquí» en el hueco nuevo.';
    }
}
