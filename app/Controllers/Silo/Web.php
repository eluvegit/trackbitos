<?php

namespace App\Controllers\Silo;

use App\Controllers\BaseController;
use App\Models\SiloEventoModel;
use App\Models\SiloFicheroModel;
use App\Models\SiloPiezaAtributoModel;
use App\Models\SiloPiezaModel;
use App\Models\SiloProxyModel;
use App\Models\SiloTareaModel;
use App\Models\SiloUbicacionModel;
use App\Models\SiloUnidadBucketModel;
use App\Models\SiloUnidadModel;
use App\Models\SiloVocabularioModel;
use App\Services\SiloCopiaService;
use App\Services\SiloIdService;
use App\Filters\SoloSiloMedia;
use App\Services\SiloMedia;
use App\Services\SiloPropagacionService;
use App\Services\SiloService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Cara de navegador de Silo. Las piezas de Nivel 1 (Maestro) las da de
 * alta la ingesta (real o simulada, ver SiloIngestaService / `spark
 * silo:simular-ingesta`) a partir de lo que hay en la unidad física — el
 * formulario manual de aquí (`create`/`store`) es la vía secundaria para
 * cuando no hay nada que escanear todavía. No toca disco: los nombres de
 * carpeta y el `.silo_unit.json` de cada unidad se calculan y quedan
 * descargables, nunca se escriben solos en ningún sitio.
 */
class Web extends BaseController
{
    protected SiloPiezaModel $piezaModel;
    protected SiloPiezaAtributoModel $atributoModel;
    protected SiloUbicacionModel $ubicacionModel;
    protected SiloVocabularioModel $vocabularioModel;
    protected SiloUnidadModel $unidadModel;
    protected SiloFicheroModel $ficheroModel;
    protected SiloProxyModel $proxyModel;
    protected SiloTareaModel $tareaModel;
    protected SiloEventoModel $eventoModel;
    protected SiloUnidadBucketModel $unidadBucketModel;
    protected SiloService $silo;
    protected SiloPropagacionService $propagacion;

    public function __construct()
    {
        helper('silo');

        $this->piezaModel        = new SiloPiezaModel();
        $this->atributoModel     = new SiloPiezaAtributoModel();
        $this->ubicacionModel    = new SiloUbicacionModel();
        $this->vocabularioModel  = new SiloVocabularioModel();
        $this->unidadModel       = new SiloUnidadModel();
        $this->ficheroModel      = new SiloFicheroModel();
        $this->proxyModel        = new SiloProxyModel();
        $this->tareaModel        = new SiloTareaModel();
        $this->eventoModel       = new SiloEventoModel();
        $this->unidadBucketModel = new SiloUnidadBucketModel();
        $this->silo              = new SiloService();
        $this->propagacion       = new SiloPropagacionService();
    }

    public function index()
    {
        $filtros = [
            'q'            => $this->request->getGet('q'),
            'categoria_id' => $this->request->getGet('categoria_id'),
            'atributo_id'  => $this->request->getGet('atributo_id'),
            'anio'         => $this->request->getGet('anio'),
            'orden'        => $this->request->getGet('orden') === 'anio' ? 'anio' : 'nombre',
            // Lo más reciente primero, salvo que se pida al revés.
            'dir'          => $this->request->getGet('dir') === 'asc' ? 'asc' : 'desc',
        ];

        // Nombre a mostrar en el banner "Filtrando por..." cuando se llega
        // desde una etiqueta de /silo/vocabulario (tema/lugar/persona/evento;
        // la categoría ya se resuelve con `categorias` para el desplegable).
        $atributoFiltro = !empty($filtros['atributo_id'])
            ? $this->vocabularioModel->find((int) $filtros['atributo_id'])
            : null;

        $piezas = $this->piezaModel->buscar($filtros);
        $vista  = $this->vistaSolicitada();
        $ids    = array_column($piezas, 'id');

        return view('silo/index', [
            'piezas'           => $piezas,
            // El mosaico lleva varias miniaturas por carpeta; lo demás, una.
            'proxiesPorPieza'  => $vista === 'miniaturas' ? $this->proxyModel->dePiezas($ids) : $this->proxyModel->primeras($ids),
            'categorias'       => $this->vocabularioModel->categoriasEnUso(),
            'anios'            => $this->piezaModel->aniosEnUso(),
            'filtros'          => $filtros,
            'atributoFiltro'   => $atributoFiltro,
            'vista'            => $vista,
            'tareasPendientes' => $this->tareaModel->contarPendientes(),
            'avisosProblema'   => $this->eventoModel->contarProblemasActuales() + (new SiloIdService())->sinExplicar(),
        ]);
    }

    /**
     * Galería de entrada: todas las carpetas con su portada, por años. Se
     * mandan todas de una vez (son cientos) y el filtro lo hace el navegador.
     */
    public function galeria()
    {
        SoloSiloMedia::permitir();
        $piezas = $this->piezaModel->buscar(['orden' => 'anio', 'dir' => 'desc']);
        $media  = new SiloMedia();
        $info   = [];
        $nombres = [];
        foreach ($piezas as $p) {
            $r = $media->portada((string) $p['id_negocio'], date('m-d'));
            if ($r !== null) {
                $info[(int) $p['id']] = $r;
                array_push($nombres, ...array_filter([$r['nombre'], $r['hoy']['nombre'] ?? null]));
            }
        }
        $ids = $this->ficheroModel->idsPorNombre(array_keys($info), array_values(array_unique($nombres)));

        // Carpetas sin índice todavía: vale su primera foto, si la copia está.
        $sinIndice = array_diff(array_map('intval', array_column($piezas, 'id')), array_keys($info));
        $primeras  = $this->ficheroModel->primeraFoto($sinIndice);

        $carpetas = $hoy = [];
        foreach ($piezas as $p) {
            $id     = (int) $p['id'];
            $partes = silo_carpeta_partes($p);
            $r      = $info[$id] ?? null;
            $f      = $primeras[$id] ?? null;
            $titulo = silo_titulo_carpeta($partes);
            $carpetas[] = [
                'id' => $id, 'num' => $p['id_negocio'], 'titulo' => $titulo,
                'cat' => $partes['categoria'], 'lugares' => $partes['lugares'], 'personas' => $partes['personas'],
                'eventos' => $partes['eventos'], 'anio' => $p['fecha'] ? substr($p['fecha'], 0, 4) : '',
                'cuando' => silo_fecha_carpeta($p), 'bytes' => (int) $p['tamano_bytes'],
                'fotos' => $r['fotos'] ?? null, 'videos' => $r['videos'] ?? null,
                'portada' => $r ? ($ids[$id][$r['nombre']] ?? null)
                    : ($f && $media->ruta((string) $p['id_negocio'], $f['nombre'], 'foto') ? (int) $f['id'] : null),
                'v' => $r ? $media->version((string) $p['id_negocio'], (string) $r['nombre'], $r['video'] ? 'video' : 'foto')
                    : ($f ? $media->version((string) $p['id_negocio'], $f['nombre'], 'foto') : ''),
                'video' => $r['video'] ?? false, 'dura' => $r['dura'] ?? 0, 'alta' => $r && $r['h'] > $r['w'], 'color' => $r['color'] ?? null,
            ];
            if (! empty($r['hoy']) && isset($ids[$id][$r['hoy']['nombre']])) {
                $hoy[] = ['id' => $id, 'foto' => $ids[$id][$r['hoy']['nombre']],
                    'v' => $media->version((string) $p['id_negocio'], $r['hoy']['nombre'], 'foto'), 'anio' => $r['hoy']['anio'], 'titulo' => $titulo, 'color' => $r['hoy']['color']];
            }
        }
        usort($hoy, static fn ($a, $b) => $b['anio'] <=> $a['anio']);

        return view('silo/galeria', ['title' => 'Recuerdos', 'carpetas' => $carpetas, 'hoy' => $hoy]);
    }

    /**
     * Forma de ver las carpetas: 'lista2' (por defecto), 'galeria2'
     * (fichas) o 'miniaturas' (mosaico). Las direcciones antiguas
     * ?vista=lista y ?vista=galeria llevan a las de ahora.
     */
    private function vistaSolicitada(): string
    {
        $v = (string) $this->request->getGet('vista');

        return match ($v) {
            'galeria', 'galeria2' => 'galeria2',
            'miniaturas'          => 'miniaturas',
            default               => 'lista2',
        };
    }

    /**
     * Ranking de los ficheros que más ocupan en disco (todo el Silo, sobre
     * lo que ya midió el agente al escanear — no toca disco aquí). Filtro
     * opcional `?tipo=foto|video|otro` y `?n=` para cuántos enseñar (tope
     * 500, por defecto 100).
     */
    public function ranking()
    {
        $tipo = $this->request->getGet('tipo');
        if (!in_array($tipo, ['foto', 'video', 'otro'], true)) {
            $tipo = null;
        }

        $n = (int) $this->request->getGet('n');
        $n = $n > 0 ? min($n, 500) : 100;

        return view('silo/ranking', [
            'ficheros' => $this->ficheroModel->ranking($n, $tipo),
            'totales'  => $this->ficheroModel->totalesPorTipo(),
            'tipo'     => $tipo,
            'n'        => $n,
        ]);
    }

    /**
     * "Datos que faltan": repasa todas las piezas y las agrupa por lo que
     * les falta (temática, lugar, personas) o por si el nombre está mal de
     * fondo (sin categoría/fecha, fuera de formato). Una pestaña por grupo;
     * las piezas completas no aparecen. Se corrige en el nombre de la carpeta
     * del Maestro: cada escaneo vuelve a sacar los datos de ahí.
     */
    /**
     * Lista de tareas de Silo (cola silo_tareas): escaneos pedidos desde la
     * web y correcciones de Copia 2/3 (renombrar/mover tras renombrar en el
     * Maestro). `?ver=cerradas` enseña las últimas ya hechas/canceladas.
     */
    public function tareas()
    {
        $verCerradas = $this->request->getGet('ver') === 'cerradas';
        $tareas      = $this->tareaModel->paraListado(!$verCerradas);

        // Pieza y unidad destino de las correcciones, resueltas de una vez.
        $piezaIds  = array_filter(array_map(static fn ($t) => (int) ($t['datos']['pieza_id'] ?? 0), $tareas));
        $unidadIds  = array_filter(array_map(static fn ($t) => (int) ($t['datos']['unidad_destino_id'] ?? 0), $tareas));
        $piezas    = $piezaIds ? array_column($this->piezaModel->whereIn('id', array_unique($piezaIds))->findAll(), null, 'id') : [];
        $unidades  = $unidadIds ? array_column($this->unidadModel->whereIn('id', array_unique($unidadIds))->findAll(), null, 'id') : [];

        return view('silo/tareas', [
            'tareas'      => $tareas,
            'piezas'      => $piezas,
            'unidades'    => $unidades,
            'verCerradas' => $verCerradas,
            'pendientes'  => $verCerradas ? $this->tareaModel->contarPendientes() : count($tareas),
        ]);
    }

    /**
     * Panel de avisos (silo_eventos): arriba, lo que dejó el ÚLTIMO escaneo
     * de cada unidad (IDs duplicados, errores, carpetas que desaparecieron y
     * lo que se ignoró) — lo corregido deja de salir en la siguiente pasada;
     * abajo, el historial (`?tipo=` para filtrar; sin él, todo menos las
     * carpetas saltadas, que se repiten en cada pasada).
     */
    public function avisos()
    {
        $tipo  = (string) $this->request->getGet('tipo');
        $tipos = ['escaneo', 'ficheros_cambiados', 'id_duplicado', 'error_ingesta', 'hash_distinto', 'carpeta_desaparecida',
            'carpeta_saltada', 'catalogo_mas_nuevo', 'catalogo_restaurado', 'copia', 'copia_sobrante', 'copia_error'];
        $tipo  = in_array($tipo, $tipos, true) ? $tipo : null;

        $porUnidad = $this->eventoModel->ultimoEscaneoPorUnidad();
        $unidades  = array_column($this->unidadModel->findAll(), null, 'id');

        // Un problema del historial está resuelto si ya no salió en el
        // último escaneo de su unidad (cada pasada lo vuelve a registrar
        // mientras siga ahí).
        $enUltimo = [];
        foreach ($porUnidad as $unidadId => $bloque) {
            foreach ($bloque['eventos'] as $e) {
                $enUltimo[$unidadId . '|' . $e['tipo'] . '|' . $e['referencia']] = true;
            }
        }
        $historial = $this->eventoModel->historial($tipo);
        foreach ($historial as &$h) {
            $h['resuelto'] = in_array($h['tipo'], SiloEventoModel::TIPOS_PROBLEMA, true)
                && isset($porUnidad[(int) $h['unidad_id']])
                && !isset($enUltimo[$h['unidad_id'] . '|' . $h['tipo'] . '|' . $h['referencia']]);
        }
        unset($h);

        return view('silo/avisos', [
            'porUnidad'       => $porUnidad,
            'unidades'        => $unidades,
            'historial'       => $historial,
            'tipo'            => $tipo,
            'tiposConEventos' => array_column($this->eventoModel->select('tipo')->groupBy('tipo')->findAll(), 'tipo'),
            'idsSinExplicar'  => (new SiloIdService())->sinExplicar(),
            'catalogoMasNuevo' => $this->eventoModel->catalogoMasNuevoRecientes(),
        ]);
    }

    public function datosFaltan()
    {
        $grupos = $this->piezaModel->datosQueFaltan();

        return view('silo/datos_faltan', [
            'grupos'   => $grupos,
            'portadas' => $this->proxyModel->primeras(array_unique(array_column(array_merge(...array_values($grupos)), 'id'))),
        ]);
    }

    /** Ayuda/wiki del Silo: procesos, comandos y conceptos, con buscador. Estática. */
    public function ayuda()
    {
        return view('silo/ayuda');
    }

    /** Procedimiento: de una sesión en otro disco a verla en la web, y qué repetir si cambia. */
    public function ayudaSesion()
    {
        return view('silo/ayuda_sesion', ['anio' => date('y'), 'ultimoId' => (new SiloIdService())->ultimo()]);
    }

    /** "Mi PC": todas las unidades como discos del explorador, para entrar en cada una. */
    public function miPc()
    {
        $porNivel = [
            1 => $this->unidadModel->porNivel(1),
            2 => $this->unidadModel->porNivel(2),
            3 => $this->unidadModel->porNivel(3),
        ];

        // "Mi PC" es el mapa unidad definida -> disco físico real: solo
        // interesa poder reconocer cada unidad, no qué contiene.
        return view('silo/mi_pc', [
            'porNivel'        => $porNivel,
            'bucketsPorUnidad' => $this->bucketsPorNivel($porNivel),
        ]);
    }

    /**
     * Recalcula el reparto de Nivel 2 entre las unidades **ya dadas de
     * alta** (SiloPropagacionService::aplicarPlanNivel2()) — botón
     * "Recalcular reparto" en /silo/unidades. No borra ni crea unidades
     * (conserva identificación física/ruta de montaje/etiqueta puestas a
     * mano); solo reconstruye qué años tiene cada una y las ubicaciones de
     * copia 2. Vuelve a llamarse cuando das de alta una unidad nueva o
     * cuánto ha crecido el contenido.
     */
    /**
     * "Recalcular reparto": recoloca las copias automáticas (2 por año, 3
     * por categoría) entre las unidades **ya dadas de alta**. Nunca crea
     * unidades — lo que no cabe en ninguna queda "pendiente de almacenar"
     * (tarjeta de resumen) hasta que se registre una unidad donde quepa y
     * se vuelva a pulsar aquí.
     */
    public function recalcularNivel2()
    {
        $plan   = $this->propagacion->aplicarPlanNivel2();
        $copia3 = $this->propagacion->repartirCopia3();

        // Lo ya copiado cuyo nombre en el USB ya no es el que toca (p. ej.
        // la fecha completada a 8 cifras) queda como corrección
        // renombrar_copia para `silo --renombrar`.
        $this->propagacion->propagarTodo();

        $partes = [];

        if ($plan === []) {
            $partes[] = 'Nivel 2: sin unidades con capacidad dadas de alta todavía.';
        } else {
            $sinSitio = count(array_filter($plan, fn ($run) => $run['estado'] !== 'ok'));
            $partes[] = count($plan) . ' tramo(s) de Nivel 2 repartidos'
                . ($sinSitio > 0 ? " ({$sinSitio} sin sitio — dar de alta más unidades)" : '') . '.';
        }

        if ($copia3['colocadas'] > 0 || $copia3['pendientes'] > 0) {
            $partes[] = "Nivel 3: {$copia3['colocadas']} carpeta(s) colocada(s)"
                . ($copia3['pendientes'] > 0 ? ", {$copia3['pendientes']} pendiente(s)" : '') . '.';
        }

        // Solo reparten las unidades con su disco vinculado (silo --alta):
        // se avisa de las que se han quedado fuera por no tenerlo.
        $sinDisco = $this->unidadModel->where('nivel !=', 1)->where('vinculada_en', null)->findAll();
        if ($sinDisco) {
            $nombres  = array_map(static fn (array $u) => $u['etiqueta'] ?: ('#' . $u['id']), $sinDisco);
            $partes[] = 'Fuera del reparto por no tener disco vinculado: ' . implode(', ', $nombres)
                . '. Conecta cada USB y ejecuta «silo --alta».';
        }

        return redirect()->to(site_url('silo/unidades'))->with('success', implode(' ', $partes));
    }

    /**
     * Años/categorías de cada unidad de Nivel 2/3 ya comprimidos en
     * notación de rango ("2010-2018"), para mostrar en vez de `agrupador`
     * (que queda vacío en las unidades combinadas por
     * SiloPropagacionService::aplicarPlanNivel2() — una unidad ya puede
     * agrupar varios años consecutivos, ver docs/silo-ingesta-propagacion.md).
     *
     * @param array<int, array> $porNivel
     * @return array<int, string>
     */
    private function bucketsPorNivel(array $porNivel): array
    {
        $buckets = [];
        foreach ([2, 3] as $nivel) {
            foreach ($porNivel[$nivel] ?? [] as $u) {
                $lista               = $this->unidadBucketModel->bucketsDe((int) $u['id']);
                $buckets[$u['id']] = $lista !== [] ? $this->silo->comprimirAnios($lista) : '';
            }
        }

        return $buckets;
    }

    public function create()
    {
        return view('silo/create');
    }

    public function store()
    {
        $bloqueCrudo   = (string) $this->request->getPost('bloque_semantico');
        $fechaExtraida = $this->silo->extraerFecha($bloqueCrudo);

        $resuelto = $this->resolverBloque(
            (array) $this->request->getPost('elementos_texto'),
            (array) $this->request->getPost('elementos_tipo'),
            $fechaExtraida['resto']
        );

        $idNegocio = $this->silo->siguienteIdNegocio();

        $nombreCarpeta = $this->silo->formatearNombreCarpeta(
            $idNegocio,
            $fechaExtraida['fecha'],
            $resuelto['categoria']['nombre'] ?? null,
            array_column($resuelto['atributos'], 'nombre')
        );

        $piezaId = $this->piezaModel->insert([
            'id_negocio'       => $idNegocio,
            'fecha'            => $fechaExtraida['fecha'],
            'tipo'             => $this->request->getPost('tipo') ?: null,
            'fuente'           => $this->request->getPost('fuente') ?: null,
            'categoria_id'     => $resuelto['categoria']['id'] ?? null,
            'bloque_semantico' => $bloqueCrudo,
            'nombre_carpeta'   => $nombreCarpeta,
            'notas'            => $this->request->getPost('notas') ?: null,
        ], true);

        if (!empty($resuelto['atributos'])) {
            $this->atributoModel->reemplazarDeLaPieza($piezaId, array_column($resuelto['atributos'], 'id'));
        }

        return redirect()->to(site_url('silo/' . $piezaId))->with('success', 'Pieza creada: ' . $nombreCarpeta);
    }

    /** AJAX: separa la fecha del principio (si la hay), trocea el resto por coma y sugiere tipo/coincidencia por trozo. */
    public function parsearBloque()
    {
        $texto = (string) ($this->request->getPost('texto') ?? '');
        $resto = $this->silo->extraerFecha($texto)['resto'];

        return $this->response->setJSON([
            'trozos' => $this->silo->parsearBloqueSemantico($resto),
        ]);
    }

    public function show(int $id)
    {
        $pieza = $this->piezaModel->find($id);
        if (!$pieza) {
            throw PageNotFoundException::forPageNotFound('Pieza no encontrada');
        }

        // De qué unidad venías (la vista de esa unidad pasa ?desde=ID en el
        // enlace): es a donde apunta el botón "Subir". Sin ello se sube al
        // listado del Silo, no a una unidad concreta.
        $desdeId = (int) $this->request->getGet('desde');
        $desde   = $desdeId ? $this->unidadModel->find($desdeId) : null;

        // Copias 2/3 que se quedaron con nombre/cubo viejo tras renombrar en
        // el Maestro (ubicacion_id => tarea), ver sincronizarCopia(). Con la
        // unidad destino ya resuelta para pintarla.
        $reubicaciones = $this->tareaModel->reubicacionesPendientesDePieza($id);
        foreach ($reubicaciones as &$t) {
            $destinoId    = (int) ($t['datos']['unidad_destino_id'] ?? 0);
            $t['destino'] = $destinoId ? $this->unidadModel->find($destinoId) : null;
        }
        unset($t);

        SoloSiloMedia::permitir();
        $ficheros = $this->ficheroModel->deLaPieza($id);

        return view('silo/show', [
            'pieza'         => $pieza,
            'media'         => (new SiloMedia())->deLaPieza((string) $pieza['id_negocio'], $ficheros),
            'atributos'     => $this->atributoModel->deLaPieza($id),
            'ubicaciones'   => $this->ubicacionModel->deLaPieza($id),
            'reubicaciones' => $reubicaciones,
            'categoria'     => $pieza['categoria_id'] ? $this->vocabularioModel->find($pieza['categoria_id']) : null,
            'ficheros'      => $ficheros,
            'proxies'       => $this->proxyModel->deLaPieza($id),
            'desde'         => $desde,
        ]);
    }

    /**
     * Copia web de un fichero (foto, vídeo o, con ?resumen=1, su resumen).
     * El vídeo va a trozos (Range): así se puede saltar a cualquier punto y
     * uno de 1 GB no ocupa el servidor de una sentada.
     */
    public function media(int $ficheroId)
    {
        // Con clave (todas las de la galería) no se toca la base de datos.
        $clave = $this->request->getGet('k');
        $datos = is_string($clave) ? SiloMedia::abrirClave($clave) : null;
        if ($datos === null) {
            $fichero = $this->ficheroModel->find($ficheroId);
            $pieza   = $fichero ? $this->piezaModel->find($fichero['pieza_id']) : null;
            $datos   = $pieza ? [(string) $pieza['id_negocio'], $fichero['nombre'], $fichero['tipo']] : null;
        }
        $ruta = $datos ? (new SiloMedia())->ruta($datos[0], $datos[1], $datos[2], (bool) $this->request->getGet('resumen')) : null;
        if ($ruta === null) {
            throw PageNotFoundException::forPageNotFound('Copia no encontrada');
        }

        // La galería pide decenas a la vez: sin soltar la sesión irían en fila.
        session_write_close();

        $total = filesize($ruta);
        $etag  = '"' . md5($ruta . '|' . $total . '|' . filemtime($ruta)) . '"';
        $video = $datos[2] === 'video';

        $this->response
            ->setHeader('Cache-Control', 'private, max-age=31536000')
            ->setHeader('ETag', $etag)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setContentType($video ? 'video/webm' : 'image/avif', '');

        if ($this->request->getHeaderLine('If-None-Match') === $etag) {
            return $this->response->setStatusCode(304);
        }
        if (! $video) {
            return $this->response->setBody(file_get_contents($ruta));
        }

        // Sin Range también se contesta a trozos: Chrome siempre lo manda.
        $rango = SiloMedia::rango($this->request->getHeaderLine('Range') ?: 'bytes=0-', $total)
            ?? [0, min($total, SiloMedia::TROZO) - 1];
        if ($rango === false) {
            return $this->response->setStatusCode(416)->setHeader('Content-Range', "bytes */{$total}");
        }
        [$desde, $hasta] = $rango;

        return $this->response
            ->setStatusCode(206)
            ->setHeader('Accept-Ranges', 'bytes')
            ->setHeader('Content-Range', "bytes {$desde}-{$hasta}/{$total}")
            ->setBody(file_get_contents($ruta, false, null, $desde, $hasta - $desde + 1));
    }

    public function edit(int $id)
    {
        $pieza = $this->piezaModel->find($id);
        if (!$pieza) {
            throw PageNotFoundException::forPageNotFound('Pieza no encontrada');
        }

        return view('silo/edit', [
            'pieza'     => $pieza,
            'atributos' => $this->atributoModel->deLaPieza($id),
            'categoria' => $pieza['categoria_id'] ? $this->vocabularioModel->find($pieza['categoria_id']) : null,
        ]);
    }

    /**
     * Reclasificar: cambia categoría/atributos pero nunca `nombre_carpeta`
     * (histórico, congelado en el alta — plan Silo §4 "Categoría").
     */
    public function update(int $id)
    {
        $pieza = $this->piezaModel->find($id);
        if (!$pieza) {
            throw PageNotFoundException::forPageNotFound('Pieza no encontrada');
        }

        $resuelto = $this->resolverBloque(
            (array) $this->request->getPost('elementos_texto'),
            (array) $this->request->getPost('elementos_tipo'),
            ''
        );

        $this->piezaModel->update($id, [
            'tipo'         => $this->request->getPost('tipo') ?: null,
            'fuente'       => $this->request->getPost('fuente') ?: null,
            'categoria_id' => $resuelto['categoria']['id'] ?? null,
            'notas'        => $this->request->getPost('notas') ?: null,
        ]);

        $this->atributoModel->reemplazarDeLaPieza($id, array_column($resuelto['atributos'], 'id'));

        return redirect()->to(site_url('silo/' . $id))->with('success', 'Pieza actualizada.');
    }

    public function delete(int $id)
    {
        (new SiloIdService())->registrarBaja($id);
        $this->piezaModel->delete($id);
        return redirect()->to(site_url('silo'))->with('success', 'Pieza eliminada.');
    }

    /**
     * Borra una ubicación puntual (limpieza de un ingesta equivocada). No
     * hay alta manual de ubicación desde la web — una pieza vive en una
     * unidad porque la ingesta la encontró ahí, no porque alguien la
     * asigne a mano (corrección de rumbo 2026-09-03: la web es escáner +
     * propagación + búsqueda/filtro, no asignación manual).
     */
    public function borrarUbicacion(int $id)
    {
        $ubicacion = $this->ubicacionModel->find($id);
        if (!$ubicacion) {
            throw PageNotFoundException::forPageNotFound('Ubicación no encontrada');
        }

        $this->ubicacionModel->delete($id);

        return redirect()->to(site_url('silo/' . $ubicacion['pieza_id']))->with('success', 'Ubicación eliminada.');
    }

    /**
     * Confirma a mano que la corrección de una Copia 2/3 (renombrar o mover
     * su carpeta, ver SiloPropagacionService::sincronizarCopia) ya está
     * hecha en disco: la ubicación pasa a la ruta/unidad nueva y la tarea se
     * cierra. Aquí no se toca disco.
     */
    public function reubicacionHecha(int $id)
    {
        $tarea = $this->tareaModel->find($id);
        if (!$tarea || !in_array($tarea['tipo'], SiloTareaModel::TIPOS_REUBICACION, true)) {
            throw PageNotFoundException::forPageNotFound('Tarea no encontrada');
        }

        $datos     = json_decode((string) $tarea['payload'], true) ?: [];
        $ubicacion = $this->ubicacionModel->find((int) ($datos['ubicacion_id'] ?? 0));
        $destinoId = (int) ($datos['unidad_destino_id'] ?? 0);

        if (!$ubicacion || !in_array($tarea['estado'], ['pendiente', 'en_curso'], true)) {
            return redirect()->back()->with('success', 'Esa corrección ya no está pendiente.');
        }
        if (!$destinoId) {
            return redirect()->back()->with('success', 'No hay unidad de destino con sitio todavía: da de alta una y vuelve a escanear.');
        }

        $this->ubicacionModel->update($ubicacion['id'], [
            'unidad_id'     => $destinoId,
            'ruta_relativa' => $datos['hasta'],
        ]);
        $this->tareaModel->update($id, ['estado' => 'hecha']);

        return redirect()->back()->with('success', 'Copia actualizada.');
    }

    public function vocabulario()
    {
        $tipos = ['categoria', 'evento', 'lugar', 'persona', 'tema'];
        $porTipo = [];
        foreach ($tipos as $tipo) {
            $porTipo[$tipo] = $this->vocabularioModel->porTipoConUsos($tipo);
        }

        return view('silo/vocabulario', ['porTipo' => $porTipo]);
    }

    public function renombrarVocabulario(int $id)
    {
        $item   = $this->vocabularioModel->find($id);
        $nombre = $item ? $this->silo->nombreVocabulario($item['tipo'], (string) $this->request->getPost('nombre')) : '';
        if ($nombre !== '') {
            $descripcion = trim((string) $this->request->getPost('descripcion'));
            $this->vocabularioModel->update($id, [
                'nombre'      => $nombre,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
            ]);
        }

        return redirect()->to(site_url('silo/vocabulario'))->with('success', 'Vocabulario actualizado.');
    }

    /**
     * Borra un término de vocabulario sin ninguna pieza que lo use ("sin
     * uso" en /silo/vocabulario). Nunca se borra solo (get-or-create no
     * limpia huérfanos) — esto es el botón manual; si en el momento de
     * pulsarlo ya tiene uso (otra pestaña lo acaba de usar), se rechaza en
     * vez de desengancharlo de piezas reales.
     */
    public function borrarVocabulario(int $id)
    {
        $item = $this->vocabularioModel->find($id);
        if (!$item) {
            throw PageNotFoundException::forPageNotFound('Término de vocabulario no encontrado');
        }

        $usos = $this->vocabularioModel->conteoUsos([$id]);
        if (($usos[$id] ?? 0) > 0) {
            return redirect()->to(site_url('silo/vocabulario'))->with('error', '«' . $item['nombre'] . '» ya no está sin uso, no se ha borrado.');
        }

        $this->vocabularioModel->delete($id);

        return redirect()->to(site_url('silo/vocabulario'))->with('success', '«' . $item['nombre'] . '» borrado.');
    }

    public function unidades()
    {
        $porNivel = [
            1 => $this->unidadModel->porNivel(1),
            2 => $this->unidadModel->porNivel(2),
            3 => $this->unidadModel->porNivel(3),
        ];

        // Solo para reforzar la confirmación de borrado si la unidad tiene
        // contenido registrado; `excedePorUnidad` avisa cuando lo que ya
        // pesa la unidad supera su capacidad declarada — con años que no
        // se pueden fragmentar (SiloPropagacionService::calcularPlanNivel2()),
        // "cabe un año entero o no cabe" es una posibilidad real que hay que
        // ver en la propia tarjeta, no solo en la salida del comando.
        $piezasPorUnidad = [];
        $usadoPorUnidad  = [];
        $excedePorUnidad = [];
        foreach ($porNivel as $unidadesNivel) {
            foreach ($unidadesNivel as $u) {
                $piezasPorUnidad[$u['id']] = $this->ubicacionModel->contarPorUnidad($u['id']);

                $usado = $this->ubicacionModel->sumaTamanoPorUnidad($u['id']);
                $usadoPorUnidad[$u['id']]  = $usado;
                $excedePorUnidad[$u['id']] = $u['capacidad_bytes'] !== null && $usado > (int) $u['capacidad_bytes'];
            }
        }

        // Estado del último escaneo pedido a cada unidad Maestro (nivel 1):
        // el resto de niveles no se escanean (no son Maestro, plan Silo §2).
        // Las de copia (nivel 2/3 y espejos) enseñan en su lugar lo que les
        // falta por recibir con `silo --copiar`.
        $tareasPorUnidad = [];
        $copiaPorUnidad  = [];
        $copia           = new SiloCopiaService();
        foreach ($porNivel as $unidadesNivel) {
            foreach ($unidadesNivel as $u) {
                if ($copia->esDestino($u)) {
                    $copiaPorUnidad[$u['id']] = $copia->pendiente($u);
                } else {
                    $tareasPorUnidad[$u['id']] = $this->tareaModel->ultimaDeUnidad((int) $u['id'], 'escaneo_maestro');
                }
            }
        }

        // Lo que ya está en el Maestro pero aún no cabe en ninguna unidad de
        // Copia 2 (año) / Copia 3 (categoría) — el reparto no crea unidades,
        // así que esto se enseña en una tarjeta "pendiente de almacenar".
        $pendientePorCopia = [
            2 => $this->ubicacionModel->pendienteDeCopia(2),
            3 => $this->ubicacionModel->pendienteDeCopia(3),
        ];

        return view('silo/unidades', [
            'porNivel'          => $porNivel,
            'piezasPorUnidad'   => $piezasPorUnidad,
            'usadoPorUnidad'    => $usadoPorUnidad,
            'excedePorUnidad'   => $excedePorUnidad,
            'tareasPorUnidad'   => $tareasPorUnidad,
            'copiaPorUnidad'    => $copiaPorUnidad,
            'pendientePorCopia' => $pendientePorCopia,
            'bucketsPorUnidad'  => $this->bucketsPorNivel($porNivel),
        ]);
    }

    /**
     * Encola un escaneo_maestro para que el agente `.py` de esa máquina lo
     * recoja (modo `--daemon`, sondeo periódico, o la próxima vez que se
     * lance a mano — ver silo-agente/agente.py). La web nunca toca disco:
     * solo dejar la petición en `silo_tareas`, aprobada porque quien la pide
     * es el dueño de la unidad, no un tercero.
     */
    public function solicitarEscaneo(int $id)
    {
        $unidad = $this->unidadModel->find($id);
        if (!$unidad) {
            throw PageNotFoundException::forPageNotFound('Unidad no encontrada');
        }

        if ((int) $unidad['nivel'] !== 1 || $unidad['espejo_de'] !== null) {
            return redirect()->to(site_url('silo/unidades'))->with('error', 'Solo las unidades Maestro (nivel 1, no espejos) se escanean.');
        }

        if ($this->tareaModel->pendienteDeUnidad($id, 'escaneo_maestro')) {
            return redirect()->to(site_url('silo/unidades'))->with('success', 'Ya había un escaneo pendiente para esta unidad: se ejecutará en cuanto el agente de esa máquina conecte.');
        }

        $this->tareaModel->crear($id, 'escaneo_maestro');

        return redirect()->to(site_url('silo/unidades'))->with('success', 'Escaneo solicitado: se ejecutará en cuanto el agente de esa máquina conecte.');
    }

    /** Contenido de una unidad, estilo "abrir esta carpeta en el explorador". */
    public function verUnidad(int $id)
    {
        $unidad = $this->unidadModel->find($id);
        if (!$unidad) {
            throw PageNotFoundException::forPageNotFound('Unidad no encontrada');
        }

        $orden = $this->request->getGet('orden') === 'fecha' ? 'fecha' : 'nombre';

        $piezas = $this->piezaModel->deLaUnidad($id, $orden);
        $vista  = $this->vistaSolicitada();
        $ids    = array_column($piezas, 'id');
        $copia  = new SiloCopiaService();
        $copia  = $copia->esDestino($unidad) ? $copia->pendiente($unidad) : null;
        $tarea  = $copia === null ? $this->tareaModel->ultimaDeUnidad($id, 'escaneo_maestro') : null;

        return view('silo/unidad', [
            'unidad'          => $unidad,
            'piezas'          => $piezas,
            // Igual que en el catálogo: el mosaico lleva varias miniaturas; lo demás, una.
            'proxiesPorPieza' => $vista === 'miniaturas' ? $this->proxyModel->dePiezas($ids) : $this->proxyModel->primeras($ids),
            'vista'           => $vista,
            'orden'           => $orden,
            'filtros'         => ['orden' => $orden === 'fecha' ? 'anio' : 'nombre'],
            'guarda'          => (int) $unidad['nivel'] !== 1
                ? ($this->bucketsPorNivel([(int) $unidad['nivel'] => [$unidad]])[$unidad['id']] ?: (string) ($unidad['agrupador'] ?? ''))
                : '',
            'estado'          => silo_unidad_estado($unidad, $copia, $tarea, count($piezas)),
        ]);
    }

    /**
     * Borra la unidad. Sin contenido es una baja directa; con contenido la
     * confirmación reforzada la hace la vista (JS) antes de enviar — al
     * borrar, sus ubicaciones caen con ella (ON DELETE CASCADE), las
     * piezas en sí no se tocan (pueden seguir vivas en otras unidades).
     */
    public function borrarUnidad(int $id)
    {
        $unidad = $this->unidadModel->find($id);
        if (!$unidad) {
            throw PageNotFoundException::forPageNotFound('Unidad no encontrada');
        }

        $this->unidadModel->delete($id);

        return redirect()->to(site_url('silo/unidades'))->with('success', 'Unidad eliminada.');
    }

    public function crearUnidad()
    {
        $nivel = (int) $this->request->getPost('nivel');
        if (!in_array($nivel, [1, 2, 3], true)) {
            return redirect()->to(site_url('silo/unidades'))->with('error', 'Nivel inválido.');
        }
        // Un USB de copia se da de alta con el disco delante (silo --alta):
        // así nace ya vinculado y con su capacidad real medida.
        if ($nivel !== 1 || (int) $this->request->getPost('espejo_de') > 0) {
            return redirect()->to(site_url('silo/unidades'))->with('error', 'Las unidades de copia se dan de alta conectando el disco y ejecutando «silo --alta».');
        }

        $datos = $this->datosUnidadDesdePost($nivel);

        $unidad = $this->silo->crearUnidad(
            $nivel,
            $datos['etiqueta'],
            $datos['agrupador'],
            $datos['capacidad_bytes'],
            $datos['ruta_montaje'],
            $datos['tipo_fisico']
        );
        if ($datos['espejo_de'] !== null) {
            $this->unidadModel->update($unidad['id'], ['espejo_de' => $datos['espejo_de']]);
        }

        return redirect()->to(site_url('silo/unidades'))->with('success', "Unidad creada: nivel {$unidad['nivel']} #{$unidad['numero']}.");
    }

    /**
     * Guarda de una sola vez todos los campos editables de la tarjeta
     * (etiqueta, identificación física, tipo físico, ruta de montaje,
     * capacidad, agrupador) — un único endpoint para el modal de edición
     * en vez de un POST suelto por campo.
     */
    public function actualizarUnidad(int $id)
    {
        $unidad = $this->unidadModel->find($id);
        if (!$unidad) {
            throw PageNotFoundException::forPageNotFound('Unidad no encontrada');
        }

        $datos = $this->datosUnidadDesdePost((int) $unidad['nivel'], $id);
        $datos['identificacion_fisica'] = trim((string) $this->request->getPost('identificacion_fisica')) ?: null;

        // La capacidad medida por el agente (silo --alta) manda: el
        // campo sale bloqueado en el modal y no se pisa con la cifra
        // redondeada del formulario. La ruta de montaje ya no se edita en
        // la web (la letra cambia en cada conexión): se conserva la que hay.
        if ($unidad['vinculada_en'] !== null) {
            unset($datos['capacidad_bytes']);
        }
        unset($datos['ruta_montaje']);

        $this->unidadModel->update($id, $datos);

        // Nivel 3 con otra categoría: el reparto va por silo_unidad_buckets,
        // no por `agrupador`, así que hay que rehacerlo para esta unidad.
        if ((int) $unidad['nivel'] === 3 && ($unidad['agrupador'] ?? null) !== $datos['agrupador']) {
            $copia3 = $this->propagacion->cambiarCategoriaNivel3($id, $datos['agrupador']);

            return redirect()->to(site_url('silo/unidades'))->with('success',
                'Unidad actualizada. Categoría cambiada: ' . $copia3['colocadas'] . ' carpeta(s) colocada(s) en Nivel 3'
                . ($copia3['pendientes'] > 0 ? ", {$copia3['pendientes']} pendiente(s)" : '')
                . '. Lo que ya estaba copiado de la categoría anterior queda como sobrante en el USB (silo --copiar --purgar).');
        }

        return redirect()->to(site_url('silo/unidades'))->with('success', 'Unidad actualizada.');
    }

    /**
     * Campos comunes a alta y edición, leídos del POST.
     * `identificacion_fisica` no vive aquí: crearUnidad() no la usa (unidad
     * recién nacida) y actualizarUnidad() la sobrescribe después de
     * llamar a este método.
     *
     * @return array{etiqueta: ?string, identificacion_fisica: null, tipo_fisico: ?string, agrupador: ?string, capacidad_bytes: ?int, ruta_montaje: ?string, espejo_de: ?int}
     */
    private function datosUnidadDesdePost(int $nivel, ?int $unidadId = null): array
    {
        // Espejo: solo en nivel 1, y de un Maestro de verdad (no de otro
        // espejo ni de sí misma).
        $espejoDe = (int) $this->request->getPost('espejo_de') ?: null;
        if ($espejoDe !== null) {
            $maestro = $this->unidadModel->find($espejoDe);
            if ($nivel !== 1 || !$maestro || (int) $maestro['nivel'] !== 1 || $maestro['espejo_de'] !== null || $espejoDe === $unidadId) {
                $espejoDe = null;
            }
        }

        $etiqueta = trim((string) $this->request->getPost('etiqueta'));

        $tipoFisico = (string) $this->request->getPost('tipo_fisico');
        if (!in_array($tipoFisico, ['usb', 'hdd_interno', 'hdd_externo'], true)) {
            $tipoFisico = null;
        }

        // Agrupador: solo tiene sentido en nivel 2/3 (año o categoría),
        // para que la propagación reutilice esta unidad si la das de alta
        // tú antes de que le toque su turno (plan Silo §2).
        $agrupador = trim((string) $this->request->getPost('agrupador'));
        if ($nivel === 3 && $agrupador !== '') {
            $agrupador = $this->silo->slugify($agrupador);
        }

        // GB o TB (no solo TB, plan Silo §7: un USB de 64GB en TB sería
        // 0.064 — inutilizable con el mínimo de 0.5 que tenía el campo
        // antes de la corrección 2026-09-05).
        $capacidadValor  = $this->request->getPost('capacidad_valor');
        $capacidadUnidad = $this->request->getPost('capacidad_unidad') === 'tb' ? 'tb' : 'gb';
        $capacidadBytes  = ($capacidadValor !== null && $capacidadValor !== '')
            ? (int) round((float) str_replace(',', '.', $capacidadValor) * ($capacidadUnidad === 'tb' ? 1_000_000_000_000 : 1_000_000_000))
            : null;

        return [
            'etiqueta'               => $etiqueta !== '' ? $etiqueta : null,
            'identificacion_fisica'  => null, // lo rellena actualizarUnidad(); crearUnidad() no lo usa (unidad recién nacida, sin datos aún)
            'tipo_fisico'            => $tipoFisico,
            'agrupador'              => $nivel !== 1 && $agrupador !== '' ? $agrupador : null,
            'capacidad_bytes'        => $capacidadBytes,
            'ruta_montaje'           => null, // ya no se pide: los discos se reconocen por su .silo_unit.json, no por la letra
            'espejo_de'              => $espejoDe,
        ];
    }

    /** Descarga el .silo_unit.json que se copiaría en la raíz de la unidad física (plan Silo §7.1). */
    public function ficheroControlUnidad(int $id)
    {
        $unidad = $this->unidadModel->find($id);
        if (!$unidad) {
            throw PageNotFoundException::forPageNotFound('Unidad no encontrada');
        }

        return $this->response
            ->setContentType('application/json')
            ->setHeader('Content-Disposition', 'attachment; filename=".silo_unit.json"')
            ->setBody($unidad['fichero_control']);
    }

    /**
     * Resuelve el bloque semántico a categoría + atributos. Si el usuario
     * clasificó cada trozo a mano con "Analizar" (elementos_texto/tipo ya
     * rellenos), se respeta esa clasificación. Si no, se parsea el texto
     * crudo del textarea directamente: primer trozo = categoría, el resto
     * = tema por defecto — el diseño de Silo nunca bloquea el alta por
     * falta de clasificación (regla de "bloqueo cero", plan Silo §4).
     */
    private function resolverBloque(array $textos, array $tipos, string $bloqueCrudo): array
    {
        if (empty($textos)) {
            $trozos = array_values(array_filter(array_map('trim', explode(',', $bloqueCrudo)), fn ($t) => $t !== ''));
            $textos = $trozos;
            $tipos  = [];
            foreach ($textos as $i => $t) {
                $tipos[$i] = $i === 0 ? 'categoria' : 'tema';
            }
        }

        $categoria = null;
        $atributos = [];

        foreach ($textos as $i => $texto) {
            $texto = trim((string) $texto);
            if ($texto === '') {
                continue;
            }
            $tipo = $tipos[$i] ?? 'tema';

            if ($tipo === 'categoria') {
                if ($categoria === null) {
                    $categoria = $this->silo->getOrCreateVocabulario('categoria', $texto);
                } else {
                    // Ya hay una categoría (solo cabe una): esta segunda no
                    // se descarta, cae a tema en vez de perderse.
                    $atributos[] = $this->silo->getOrCreateVocabulario('tema', $texto);
                }
                continue;
            }

            if (!in_array($tipo, ['evento', 'lugar', 'persona', 'tema'], true)) {
                $tipo = 'tema';
            }
            $atributos[] = $this->silo->getOrCreateVocabulario($tipo, $texto);
        }

        return ['categoria' => $categoria, 'atributos' => $atributos];
    }
}
