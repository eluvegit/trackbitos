<?php

namespace App\Controllers\Piezas;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\PiezaCategoriaModel;
use App\Models\PiezaComposicionModel;
use App\Models\PiezaConfigModel;
use App\Models\PiezaEstucheModel;
use App\Models\PiezaFamiliaModel;
use App\Models\PiezaHuecoModel;
use App\Models\PiezaMaquinaModel;
use App\Models\PiezaPedidoLineaModel;
use App\Models\PiezaPedidoModel;
use App\Models\PiezaPlacaEnlaceModel;
use App\Models\PiezaPedidoImagenModel;
use App\Models\PiezaPlacaImagenModel;
use App\Models\PiezaPlacaModel;
use App\Models\PiezaPlacaPruebaModel;
use App\Models\PiezaPlacaVersionImagenModel;
use App\Models\PiezaPlacaVersionModel;
use App\Models\PiezaRamaModel;
use App\Models\PiezaReferenciaModel;
use App\Models\PiezaRenderModel;
use App\Models\PiezaSesionModel;
use App\Models\PiezaSubidaModel;
use App\Models\PiezaVarianteModel;
use App\Models\PiezaVersionModel;
use App\Models\SubtaskModel;
use App\Services\PiezaReceta;
use App\Services\PiezaAlmacen;
use App\Services\PiezaEmpaquetadoService;
use App\Services\PiezaImagenesPublicas;
use App\Services\PiezaInventario;
use App\Services\PiezaRenders;
use App\Services\PiezaService;
use App\Services\PiezaSyncService;
use RuntimeException;
use Throwable;

/**
 * La cara de navegador del módulo Piezas (spec sección 7). Sobria y
 * orientada al estado: lo que debe responder de un vistazo es cuál es la
 * versión buena y dónde está el trabajo en curso.
 *
 * Lo que esta interfaz NO hace, a propósito: mover ficheros de TRABAJO —
 * el .blend de una sesión, en cualquier sentido. La identidad de máquina
 * la declara el script, nunca el navegador (spec 4.5) — la web puede
 * abrirse desde el móvil, donde no hay ningún disco que registrar. Así que
 * para el trabajo en curso aquí se muestra el hash de la nube y el comando
 * exacto a ejecutar, y quien toca esos ficheros sigue siendo trackbitos.py.
 *
 * Excepción deliberada, y una sola razón para las tres: nada de lo que se
 * mueve desde el navegador tiene que volver. Las imágenes (referencias y
 * renders) y el STL solo se suben una vez o se miran; y el .blend de una
 * versión ya promocionada es inmutable (invariante 4) y está cerrado, así
 * que descargarlo no abre ningún asiento que cuadrar. Lo que exige
 * declarar máquina no es el formato del fichero: es que haya trabajo que
 * deba regresar.
 */
class Web extends BaseController
{
    /** Días en borrador/impresa a partir de los cuales se marca como olvidada (spec 7.2). */
    private const DIAS_PENDIENTE_DE_JUICIO = 14;

    /**
     * La "placa" de piezas para imprimir juntas: un carrito de versiones
     * validadas con STL, guardado en la sesión de navegador. No es una
     * tabla — no hace falta persistirlo entre sesiones, es de usar y
     * vaciar en cada tanda de impresión.
     */
    private const SESION_CARRITO = 'piezas_carrito';

    /**
     * De qué placa del histórico salió lo que hay ahora en la placa actual,
     * cuando se cargó desde "Cargar en la placa actual" (fase 39). Vive en la
     * sesión y no en el carrito porque no es contenido: es la procedencia, y
     * solo sirve para que la placa que se registre luego sepa a cuál repite y
     * pueda heredar sus preguntas sin responder.
     */
    private const SESION_CARRITO_ORIGEN = 'piezas_carrito_origen';

    /**
     * De qué pedidos de sterclicks salió lo que hay ahora en la placa actual,
     * cargados con "Cargar a la placa" desde la ficha de cada pedido — una
     * lista, porque cargar un pedido se suma a lo que ya hubiera. Mismo
     * espíritu que SESION_CARRITO_ORIGEN: no es contenido, es procedencia, y
     * solo sirve para que la placa que se registre a continuación quede
     * enlazada a esos pedidos — sin ningún cálculo de cuánto de cada pedido
     * cubre, eso se sigue juzgando a mano.
     */
    private const SESION_CARRITO_PEDIDOS_ORIGEN = 'piezas_carrito_pedidos_origen';

    /**
     * Un año y `immutable`: el navegador no vuelve a preguntar por una imagen
     * que ya tiene. `private` porque estas imágenes van detrás del filtro de
     * login — puede guardarlas quien las ve, nunca un proxy por el camino.
     */
    private const CACHE_IMAGENES = 'private, max-age=31536000, immutable';

    /**
     * El Content-Type sale de la extensión y no de `mime_content_type()`
     * porque esa función vive en la extensión `fileinfo`, que no está en todos
     * los PHP (falta en este equipo). La extensión la puso el propio módulo al
     * guardar, ya validada contra el mime real en `validarImagen()`, así que
     * es de fiar: no es lo que dijo el navegador que subía.
     */
    private const TIPOS_POR_EXTENSION = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /** Mimes aceptados para referencias/renders → extensión con la que se guardan. */
    private const MIMES_IMAGEN = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    private const TAMANO_MAX_IMAGEN = 20 * 1024 * 1024; // 20 MB: fotos de móvil, no hace falta más.
    private const TAMANO_MAX_STL    = 50 * 1024 * 1024; // 50 MB: piezas pequeñas, pero con margen.

    private PiezaCategoriaModel $categoriaModel;
    private PiezaMaquinaModel $maquinaModel;
    private PiezaFamiliaModel $familiaModel;
    private PiezaVarianteModel $varianteModel;
    private PiezaVersionModel $versionModel;
    private PiezaRamaModel $ramaModel;
    private PiezaSesionModel $sesionModel;
    private PiezaSubidaModel $subidaModel;
    private PiezaReferenciaModel $referenciaModel;
    private PiezaRenderModel $renderModel;
    private PiezaComposicionModel $composicionModel;
    private PiezaPlacaModel $placaModel;
    private PiezaPlacaVersionModel $placaVersionModel;
    private PiezaPlacaPruebaModel $placaPruebaModel;
    private PiezaPlacaEnlaceModel $placaEnlaceModel;
    private PiezaPlacaImagenModel $placaImagenModel;
    private PiezaPedidoImagenModel $pedidoImagenModel;
    private PiezaPlacaVersionImagenModel $placaVersionImagenModel;
    private PiezaService $servicio;
    private PiezaSyncService $sync;
    private PiezaAlmacen $almacen;
    private PiezaImagenesPublicas $publicas;
    private PiezaRenders $renders;
    private PiezaEmpaquetadoService $empaquetado;

    /**
     * Las vistas del módulo pintan las imágenes con `imagen_pieza()`, que
     * decide entre el fichero estático y el controlador.
     *
     * @var list<string>
     */
    protected $helpers = ['url', 'form', 'auth', 'comidas_parse', 'piezas_imagenes'];

    public function __construct()
    {
        $this->categoriaModel   = new PiezaCategoriaModel();
        $this->maquinaModel     = new PiezaMaquinaModel();
        $this->familiaModel     = new PiezaFamiliaModel();
        $this->varianteModel    = new PiezaVarianteModel();
        $this->versionModel     = new PiezaVersionModel();
        $this->ramaModel        = new PiezaRamaModel();
        $this->sesionModel      = new PiezaSesionModel();
        $this->subidaModel      = new PiezaSubidaModel();
        $this->referenciaModel  = new PiezaReferenciaModel();
        $this->renderModel      = new PiezaRenderModel();
        $this->composicionModel = new PiezaComposicionModel();
        $this->placaModel       = new PiezaPlacaModel();
        $this->placaVersionModel = new PiezaPlacaVersionModel();
        $this->placaPruebaModel = new PiezaPlacaPruebaModel();
        $this->placaEnlaceModel = new PiezaPlacaEnlaceModel();
        $this->placaImagenModel = new PiezaPlacaImagenModel();
        $this->pedidoImagenModel = new PiezaPedidoImagenModel();
        $this->placaVersionImagenModel = new PiezaPlacaVersionImagenModel();
        $this->servicio         = new PiezaService();
        $this->sync             = new PiezaSyncService();
        $this->almacen          = new PiezaAlmacen();
        $this->publicas         = new PiezaImagenesPublicas();
        $this->renders          = new PiezaRenders();
        $this->empaquetado      = new PiezaEmpaquetadoService();
    }

    /**
     * Índice: un listado denso agrupado por categoría (spec 11.1). Cada
     * pieza resumida a lo único que importa de lejos — cuál es la versión
     * buena y si hay algo en marcha.
     *
     * Listado y no las tarjetas grandes de antes: con quince piezas se
     * trata de barrerlas de un vistazo, no de lucir cada una. Las fotos de
     * referencia, que vivían en esas tarjetas, se miran ahora en la ficha,
     * que es donde de verdad se usan (mientras modelas).
     */
    public function index()
    {
        // Las borradas no aparecen aquí (invariante 6): viven aparte, en
        // /piezas/papelera, mientras dura su plazo de gracia.
        $familias = $this->familiaModel->where('borrado_en', null)->orderBy('nombre', 'ASC')->findAll();

        foreach ($familias as $idFamilia => &$familia) {
            $vivas = $this->varianteModel->where('familia_id', $familia['id'])->where('borrado_en', null)
                ->orderBy('nombre', 'ASC')->findAll();

            // Congeladas (la nevera): hechas pero incompletas o que no
            // funcionan bien, aparcadas fuera del listado sin borrarlas.
            // Si TODAS las de la pieza están en la nevera, la fila entera
            // desaparece del índice — no tiene sentido dejar una fila vacía
            // que además confundiría con "sin variantes" de la papelera.
            $variantes = array_map(
                fn($v) => $this->resumen($v),
                array_filter($vivas, static fn($v) => $v['congelado_en'] === null)
            );
            if ($variantes === [] && $vivas !== []) {
                unset($familias[$idFamilia]);
                continue;
            }
            // Mismo orden que las piezas dentro de su categoría: sin empezar,
            // modificándose, descartadas, consolidadas y el resto. Estable,
            // así que a igual tramo se mantiene el orden alfabético.
            usort(
                $variantes,
                fn(array $a, array $b) => $this->rangoMadurezVariante($a) <=> $this->rangoMadurezVariante($b)
            );
            $familia['variantes'] = array_values($variantes);
        }
        unset($familia);
        $familias = array_values($familias);

        // Existencias por variante (fase 60): el número de unidades físicas,
        // al lado del SKU en el listado. Una sola consulta para todas.
        $inventario = new PiezaInventario();
        $stockPorVariante = $inventario->stockPorVariante();
        foreach ($familias as &$familia) {
            foreach ($familia['variantes'] as &$v) {
                $v['unidades'] = $stockPorVariante[(int) $v['id']] ?? 0;
            }
            unset($v);
        }
        unset($familia);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_index_nueva', $nueva === '1');
        }

        return view(session('piezas_index_nueva') !== false ? 'piezas/index_nueva' : 'piezas/index', [
            'categorias'       => $this->categoriaModel->ordenadas(),
            'grupos'           => $this->agruparPorCategoria($familias),
            'familias'         => $familias,
            'carritoCount'     => count($this->carritoActual()),
            // Todo lo que existe, también lo de la nevera (que este listado no pinta).
            'stockTotal'       => $inventario->totalGlobal(),
            'papeleraCount'    => $this->familiaModel->where('borrado_en IS NOT NULL')->countAllResults()
                + $this->varianteModel->where('borrado_en IS NOT NULL')->countAllResults(),
            'neveraCount'      => $this->varianteModel->where('congelado_en IS NOT NULL')->countAllResults(),
            'sesionesActivas'  => $this->calcularSesionesActivas(),
            'ultimoPedido'     => $this->ultimoPedidoEntrante(),
            'pendientesResumen' => $this->pendientesResumen(),
            // Para el textarea del desplegable "Pautas": el texto tal cual
            // se guardó, no la lista ya filtrada de pautasPromocion().
            'pautasTexto'      => (new PiezaConfigModel())->find(1)['pautas_promocion'] ?? '',
            // Referencia (capas/minutos) y minutos de preparación de la
            // calculadora de tiempo del modal; el minuto/capa ya viene
            // derivado.
            'calcTiempo'       => (new PiezaConfigModel())->calculadoraTiempo(),
            'reglasTiempo'     => $this->placaModel->reglasTiempo(),
            // Precio por litro y densidad de la resina, para el modal de
            // ajustes de resina del desplegable.
            'resinaConfig'     => (new PiezaConfigModel())->resina(),
        ]);
    }

    /**
     * Las subtareas sin marcar de la tarea de Journal enlazada (mismo
     * cálculo que PendientesController::index()), para el vistazo rápido
     * desde el índice (modal junto al botón "Pendientes") sin entrar a
     * /piezas/pendientes. Solo el título de cada una — nada de adjuntos ni
     * de los dos verbos ("Ya existe" / "Crear pieza"): para eso está la
     * pantalla completa, a la que lleva "Ir a pendientes".
     */
    private function volverDelMenu(): string
    {
        $volver = (string) $this->request->getPost('volver');

        return $volver !== '' && str_starts_with($volver, site_url('piezas')) ? $volver : site_url('piezas');
    }

    public function modalesBarra()
    {
        $config = new PiezaConfigModel();

        return view('piezas/_modales_barra', [
            'categorias'        => $this->categoriaModel->ordenadas(),
            'ultimoPedido'      => $this->ultimoPedidoEntrante(),
            'pendientesResumen' => $this->pendientesResumen(),
            'pautasTexto'       => $config->find(1)['pautas_promocion'] ?? '',
            'calcTiempo'        => $config->calculadoraTiempo(),
            'reglasTiempo'      => $this->placaModel->reglasTiempo(),
            'resinaConfig'      => $config->resina(),
        ]);
    }

    private function pendientesResumen(): array
    {
        $tareaId = (new PiezaConfigModel())->tareaJournalId();
        if (!$tareaId) {
            return [];
        }

        return array_values(array_filter(
            (new SubtaskModel())->getForTask($tareaId),
            static fn(array $s) => empty($s['is_done'])
        ));
    }

    /**
     * El pedido más reciente, para el vistazo rápido desde el índice (modal
     * junto al botón "Pedidos") sin tener que entrar a /piezas/pedidos.
     * Vista simple a propósito — solo qué pide y con qué notas, nada de
     * fotos ni de cambiar estado: para eso está la ficha del pedido.
     */
    private function ultimoPedidoEntrante(): ?array
    {
        $pedido = (new PiezaPedidoModel())->recientes(1)[0] ?? null;
        if (!$pedido) {
            return null;
        }

        $lineaModel = new PiezaPedidoLineaModel();
        $lineas = $lineaModel->where('pedido_id', $pedido['id'])->findAll();

        foreach ($lineas as &$linea) {
            $variante = $linea['variante_id'] ? $this->varianteModel->find($linea['variante_id']) : null;
            $linea['descripcionPieza'] = $variante
                ? (($this->familiaModel->find($variante['familia_id'])['nombre'] ?? '?') . ' · ' . $variante['nombre'])
                : ($linea['descripcion_libre'] ?: '(sin referencia)');
        }
        unset($linea);

        $pedido['lineas'] = $lineas;

        return $pedido;
    }

    /**
     * JSON de las sesiones abiertas ahora mismo, para el refresco parcial
     * del aviso del índice (cada 20s, spec: "arriba del todo si hay una
     * sesión activa"). Aparte de `index()` para que el JS pueda repintar
     * solo esa franja sin recargar la página entera — perdería el
     * buscador escrito o el modo "Organizar" encendido.
     */
    public function sesionesActivas()
    {
        return $this->response->setJSON(['sesiones' => $this->calcularSesionesActivas()]);
    }

    /**
     * Quién está trabajando en qué, ahora mismo, en toda la pieza. Puede
     * haber más de una a la vez (las dos máquinas en piezas distintas), así
     * que no vale con mirar una variante — hay que barrer todas las
     * sesiones abiertas y remontar de vuelta a su variante y familia.
     */
    private function calcularSesionesActivas(): array
    {
        $sesiones = $this->sesionModel->where('cerrada_en', null)->orderBy('abierta_en', 'ASC')->findAll();
        if ($sesiones === []) {
            return [];
        }

        $ramas           = $this->ramaModel->whereIn('id', array_column($sesiones, 'rama_id'))->findAll();
        $varianteDeRama  = array_column($ramas, 'variante_id', 'id');

        $variantes          = $this->varianteModel->whereIn('id', array_values($varianteDeRama))->findAll();
        $familiaDeVariante  = array_column($variantes, 'familia_id', 'id');
        $nombreDeVariante   = array_column($variantes, 'nombre', 'id');

        $nombreDeFamilia = array_column(
            $this->familiaModel->whereIn('id', array_values($familiaDeVariante))->findAll(),
            'nombre',
            'id'
        );

        $resultado = [];
        foreach ($sesiones as $sesion) {
            $varianteId = $varianteDeRama[$sesion['rama_id']] ?? null;
            // Datos huérfanos (rama o variante ya no existe) no deberían
            // pasar, pero si pasan, mejor omitir esa sesión que romper el
            // aviso entero por una fila suelta.
            if ($varianteId === null || !isset($nombreDeVariante[$varianteId])) {
                continue;
            }
            $familiaId = $familiaDeVariante[$varianteId];

            $resultado[] = [
                'variante_id' => $varianteId,
                'familia'     => $nombreDeFamilia[$familiaId] ?? '?',
                'variante'    => $nombreDeVariante[$varianteId],
                'maquina'     => $this->sync->nombreDeMaquina((int) $sesion['maquina_id']) ?? 'máquina desconocida',
                'desde'       => $sesion['abierta_en'],
                'dias'        => $this->diasDesde($sesion['abierta_en']),
            ];
        }

        return $resultado;
    }

    /**
     * Reparte las piezas en sus categorías, respetando el orden que el
     * usuario les dio. Las categorías vacías se quedan igualmente: son
     * carpetas, y una carpeta vacía sigue diciendo dónde va lo que llegue.
     * Las piezas sin clasificar van al final, en un grupo sin categoría que
     * solo aparece si hay alguna — no es una categoría más, es un "todavía
     * no colocadas".
     *
     * `$ordenarPorMadurez` solo tiene sentido para el índice, cuyas filas
     * son piezas con su lista de `variantes` dentro. La galería reutiliza
     * este reparto por categoría pero sus filas son de una variante suelta
     * (sin esa clave) y ya vienen ordenadas alfabéticamente: ahí se pasa
     * `false` y no se toca el orden.
     *
     * @return list<array{categoria: array|null, piezas: list<array>}>
     */
    private function agruparPorCategoria(array $familias, bool $ordenarPorMadurez = true): array
    {
        $grupos = [];
        foreach ($this->categoriaModel->ordenadas() as $categoria) {
            $grupos[(int) $categoria['id']] = ['categoria' => $categoria, 'piezas' => []];
        }

        $sinCategoria = [];
        foreach ($familias as $familia) {
            $categoriaId = $familia['categoria_id'] ?? null;
            if ($categoriaId !== null && isset($grupos[(int) $categoriaId])) {
                $grupos[(int) $categoriaId]['piezas'][] = $familia;
            } else {
                $sinCategoria[] = $familia;
            }
        }

        $grupos = array_values($grupos);
        if ($sinCategoria !== []) {
            $grupos[] = ['categoria' => null, 'piezas' => $sinCategoria];
        }

        // Dentro de cada categoría, por fase de madurez: sin empezar,
        // modificándose, descartadas y por último las consolidadas (con
        // versión validada). El resto ("para imprimir", "sin validar") cae
        // al final. usort es estable desde PHP 8.0, así que a igual rango se
        // conserva el orden alfabético que ya traía la consulta.
        if ($ordenarPorMadurez) {
            foreach ($grupos as &$grupo) {
                usort(
                    $grupo['piezas'],
                    fn(array $a, array $b) => $this->rangoDeMadurez($a) <=> $this->rangoDeMadurez($b)
                );
            }
            unset($grupo);
        }

        return $grupos;
    }

    /**
     * En qué tramo del listado va una pieza, mirando todas sus variantes.
     * Menor = más arriba. El orden lo pidió el usuario tal cual: primero lo
     * que ni se ha empezado, luego lo que se está tocando, después lo
     * descartado y al final lo que ya tiene una versión buena.
     */
    private function rangoDeMadurez(array $familia): int
    {
        $conVersion = false;
        $enCurso    = false;
        $validada   = false;
        $descartada = false;

        foreach ($familia['variantes'] ?? [] as $v) {
            if (!empty($v['validada'])) {
                $validada = true;
            }
            if (!empty($v['trabajo_en_curso'])) {
                $enCurso = true;
            }
            if (($v['ultima_version_estado'] ?? null) === 'descartada') {
                $descartada = true;
            }
            if (($v['ultima_version_estado'] ?? null) !== null || !empty($v['validada'])) {
                $conVersion = true;
            }
        }

        if (!$conVersion && !$enCurso) {
            return 0; // sin empezar
        }
        if ($enCurso) {
            return 1; // modificándose
        }
        if ($descartada && !$validada) {
            return 2; // la última no sirve
        }
        if ($validada) {
            return 3; // versión consolidada
        }

        return 4; // para imprimir, sin validar, sin versión...
    }

    /**
     * Lo mismo para una sola variante: en qué tramo cae por sí sola. Se usa
     * para ordenar las variantes dentro de su pieza con el mismo criterio
     * que las piezas dentro de su categoría.
     */
    private function rangoMadurezVariante(array $v): int
    {
        $estado    = $v['ultima_version_estado'] ?? null;
        $validada  = !empty($v['validada']);

        if ($estado === null && !$validada && empty($v['trabajo_en_curso'])) {
            return 0; // sin empezar
        }
        if (!empty($v['trabajo_en_curso'])) {
            return 1; // modificándose
        }
        if ($estado === 'descartada' && !$validada) {
            return 2; // la última no sirve
        }
        if ($validada) {
            return 3; // versión consolidada
        }

        return 4; // para imprimir, sin validar, sin versión...
    }

    // ---- Máquinas -------------------------------------------------------

    /**
     * Las máquinas que hablan con la API, con lo único editable de ellas:
     * el nombre (spec 4.5). Se da de alta sola con el hostname, que suele
     * ser ilegible ("DESKTOP-4F2K1"), y ese nombre es el que aparece en los
     * avisos de "sesión abierta en…" — que es justo donde tiene que
     * entenderse sin pensar.
     *
     * Pantalla aparte y no un trozo del índice: se entra aquí una vez por
     * equipo, el día que se estrena.
     */
    public function maquinas()
    {
        $maquinas = $this->maquinaModel->orderBy('ultima_vez', 'DESC')->findAll();

        foreach ($maquinas as &$maquina) {
            // Lo que tiene esta máquina en la mano ahora mismo: es el dato
            // que dice si puedes olvidarte de ella o tienes que ir a buscarla.
            $maquina['sesiones_abiertas'] = $this->sesionModel
                ->where('maquina_id', $maquina['id'])->where('cerrada_en', null)->countAllResults();
            $maquina['dias_sin_verse'] = $this->diasDesde($maquina['ultima_vez']);
        }
        unset($maquina);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_maquinas_nueva', $nueva === '1');
        }
        return view(session('piezas_maquinas_nueva') !== false ? 'piezas/maquinas_nueva' : 'piezas/maquinas', ['maquinas' => $maquinas]);
    }

    public function renombrarMaquina(int $id)
    {
        return $this->ejecutar(
            fn() => $this->servicio->renombrarMaquina($id, (string) $this->request->getPost('nombre')),
            fn() => site_url('piezas/maquinas'),
            fn($maquina) => 'Esta máquina se llama ahora "' . $maquina['nombre'] . '".'
        );
    }

    // ---- Estadísticas de almacenamiento ----------------------------------

    /**
     * Cuánto ocupa el módulo entero en disco, y qué piezas concretas pesan
     * más — para saber de un vistazo si hace falta purgar la papelera ya
     * (en vez de esperar a los 30 días) o aligerar alguna sesión suelta
     * (spec: `PiezaService::descartarFicheroSesion`). Recorre el disco de
     * verdad vía `PiezaAlmacen`, no columnas de la base de datos: ni las
     * referencias ni los renders guardan su tamaño en ninguna tabla, así
     * que una suma parcial no cuadraría con lo que `writable/piezas` ocupa
     * de verdad.
     */
    public function estadisticas()
    {
        // "Piezas que más pesan" en dos cortes: por variante (el fichero
        // concreto que aligerar) y por familia (la pieza entera, sumando
        // sus variantes). Los dos salen del mismo recorrido de disco.
        $pesanVariante = [];
        $pesanFamilia  = [];
        foreach ($this->familiaModel->where('borrado_en', null)->findAll() as $familia) {
            $variantes = $this->varianteModel->where('familia_id', $familia['id'])->findAll();
            $vivas     = array_values(array_filter($variantes, static fn($v) => $v['borrado_en'] === null));

            $bytesFamilia = 0;
            foreach ($variantes as $variante) {
                $bytesVariante = $this->pesoDeVariante((int) $variante['id'])['total'];
                $bytesFamilia += $bytesVariante;
                if ($bytesVariante <= 0) {
                    continue;
                }
                // El nombre de la variante solo se enseña si distingue algo
                // (misma regla que galería/índice) o si está en la papelera
                // —ahí conviene verla nombrada, es justo lo que hay que purgar.
                $mostrar = $variante['nombre'] !== \App\Services\PiezaService::VARIANTE_BASE
                    || count($vivas) > 1
                    || $variante['borrado_en'] !== null;
                $pesanVariante[] = [
                    'nombre' => $familia['nombre'] . ($mostrar ? ' · ' . $variante['nombre'] : '')
                        . ($variante['borrado_en'] !== null ? ' (en papelera)' : ''),
                    'url'    => site_url('piezas/variante/' . (int) $variante['id']),
                    'bytes'  => $bytesVariante,
                ];
            }

            if ($bytesFamilia > 0) {
                // Solo las variantes vivas deciden a dónde enlaza el nombre
                // (a la ficha si hay una, al índice anclado si hay varias);
                // el peso sí incluye las borradas que aún ocupan disco.
                $pesanFamilia[] = [
                    'nombre' => $familia['nombre'],
                    'url'    => match (count($vivas)) {
                        0       => site_url('piezas'),
                        1       => site_url('piezas/variante/' . (int) $vivas[0]['id']),
                        default => site_url('piezas') . '#familia-' . (int) $familia['id'],
                    },
                    'bytes'  => $bytesFamilia,
                ];
            }
        }
        $porPeso = static fn($a, $b) => $b['bytes'] <=> $a['bytes'];
        usort($pesanVariante, $porPeso);
        usort($pesanFamilia, $porPeso);

        $periodos = ['30' => '30 días', '90' => '90 días', '365' => '1 año', 'todo' => 'Todo'];
        $periodo  = (string) $this->request->getGet('periodo');
        if (!isset($periodos[$periodo])) {
            $periodo = 'todo';
        }
        $desde = $periodo === 'todo' ? null : date('Y-m-d 00:00:00', strtotime('-' . $periodo . ' days'));

        $impresas = $this->rankingUnidadesImpresas($desde);
        $gastadas = $this->rankingGastadas($desde);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_estadisticas_nueva', $nueva === '1');
        }
        return view(session('piezas_estadisticas_nueva') !== false ? 'piezas/estadisticas_nueva' : 'piezas/estadisticas', [
            'total'          => $this->almacen->tamanoTotal(),
            'totalPapelera'  => $this->almacen->tamanoPapelera(),
            'pesanVariante'  => array_slice($pesanVariante, 0, 20),
            'pesanFamilia'   => array_slice($pesanFamilia, 0, 20),
            'topImpresas'    => $impresas['filas'],
            'totalImpresas'  => $impresas['total'],
            'topFallos'      => $impresas['fallos'],
            'totalFallidas'  => $impresas['fallidas'],
            'topGastadas'    => $gastadas['filas'],
            'totalGastadas'  => $gastadas['gastadas'],
            'stockTotal'     => $gastadas['stock'],
            'periodos'       => $periodos,
            'periodo'        => $periodo,
            'evolucion'      => $this->evolucionImpresiones($desde),
            'sinInventario'  => $this->placasSinInventario(),
        ]);
    }

    private function placasSinInventario(): array
    {
        $placas = $this->placaModel->select('id, nombre, impresa_en')
            ->where('impresa_en IS NOT NULL')->where('inventario_sincronizado_en', null)->where('inventario_en_recuento', null)
            ->orderBy('impresa_en', 'DESC')->findAll();
        if ($placas === []) {
            return ['placas' => [], 'unidades' => 0];
        }

        $servibles = [];
        foreach ($this->placaVersionModel->whereIn('placa_id', array_column($placas, 'id'))->findAll() as $fila) {
            $servibles[$fila['placa_id']] = ($servibles[$fila['placa_id']] ?? 0) + max(0, (int) $fila['cantidad'] - (int) $fila['fallidas']);
        }

        $lista = [];
        foreach ($placas as $p) {
            if (($servibles[$p['id']] ?? 0) > 0) {
                $lista[] = $p + ['unidades' => $servibles[$p['id']]];
            }
        }

        return ['placas' => $lista, 'unidades' => array_sum(array_column($lista, 'unidades'))];
    }

    private function evolucionImpresiones(?string $desde): array
    {
        $q = $this->placaModel->select('id, impresa_en')->where('impresa_en IS NOT NULL');
        if ($desde !== null) {
            $q->where('impresa_en >=', $desde);
        }
        $fechaPlaca = array_column($q->orderBy('impresa_en')->findAll(), 'impresa_en', 'id');
        if ($fechaPlaca === []) {
            return ['agrupado' => null, 'etiquetas' => [], 'placas' => [], 'buenas' => [], 'fallidas' => []];
        }

        $inicio = strtotime($desde ?? reset($fechaPlaca));
        $dias   = (time() - $inicio) / 86400;
        $agrupado = $dias <= 45 ? 'dia' : ($dias <= 400 ? 'semana' : 'mes');
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

        $clave = static function (int $t) use ($agrupado): string {
            return match ($agrupado) {
                'dia'    => date('Y-m-d', $t),
                'semana' => date('Y-m-d', strtotime('monday this week', $t)),
                'mes'    => date('Y-m-01', $t),
            };
        };

        $cubos = [];
        $t = strtotime($clave($inicio));
        $paso = ['dia' => '+1 day', 'semana' => '+1 week', 'mes' => '+1 month'][$agrupado];
        while ($t <= time()) {
            $k = date('Y-m-d', $t);
            $cubos[$k] = ['placas' => 0, 'buenas' => 0, 'fallidas' => 0];
            $t = strtotime($paso, $t);
        }

        $cuboDePlaca = [];
        foreach ($fechaPlaca as $id => $fecha) {
            $k = $clave(strtotime($fecha));
            $cubos[$k] ??= ['placas' => 0, 'buenas' => 0, 'fallidas' => 0];
            $cubos[$k]['placas']++;
            $cuboDePlaca[$id] = $k;
        }

        foreach ($this->placaVersionModel->whereIn('placa_id', array_keys($fechaPlaca))->findAll() as $fila) {
            $k = $cuboDePlaca[$fila['placa_id']];
            $unidades = max(1, (int) $fila['cantidad']);
            $fallidas = min($unidades, (int) $fila['fallidas']);
            $cubos[$k]['buenas']   += $unidades - $fallidas;
            $cubos[$k]['fallidas'] += $fallidas;
        }
        ksort($cubos);

        $etiquetas = [];
        foreach (array_keys($cubos) as $k) {
            $t = strtotime($k);
            $etiquetas[] = match ($agrupado) {
                'dia', 'semana' => date('j', $t) . ' ' . $meses[(int) date('n', $t) - 1],
                'mes'           => $meses[(int) date('n', $t) - 1] . ' ' . date('y', $t),
            };
        }

        return [
            'agrupado'  => $agrupado,
            'etiquetas' => $etiquetas,
            'placas'    => array_column($cubos, 'placas'),
            'buenas'    => array_column($cubos, 'buenas'),
            'fallidas'  => array_column($cubos, 'fallidas'),
        ];
    }

    /**
     * Nombre visible de cada variante cuya pieza no está en la papelera. El
     * nombre de la variante solo se añade si distingue algo (misma regla que
     * la galería y el índice).
     *
     * @param list<int> $varianteIds
     * @return array<int,string>
     */
    private function nombresDeVariantes(array $varianteIds): array
    {
        if ($varianteIds === []) {
            return [];
        }
        $familias = array_column($this->familiaModel->where('borrado_en', null)->findAll(), 'nombre', 'id');

        $vivasPorFamilia = [];
        foreach ($this->varianteModel->where('borrado_en', null)->findAll() as $v) {
            $vivasPorFamilia[(int) $v['familia_id']] = ($vivasPorFamilia[(int) $v['familia_id']] ?? 0) + 1;
        }

        $nombres = [];
        foreach ($this->varianteModel->whereIn('id', $varianteIds)->findAll() as $v) {
            $familiaId = (int) $v['familia_id'];
            if (!isset($familias[$familiaId])) {
                continue;
            }
            $mostrar = $v['nombre'] !== PiezaService::VARIANTE_BASE || ($vivasPorFamilia[$familiaId] ?? 0) > 1;
            $nombres[(int) $v['id']] = $familias[$familiaId] . ($mostrar ? ' · ' . $v['nombre'] : '');
        }

        return $nombres;
    }

    /**
     * Lo que se gasta: bajas de existencias (delta < 0) por variante, frente
     * a lo que entró en el mismo periodo (impresiones servibles + altas a
     * mano) y el stock que queda hoy. Top 20 por unidades gastadas. Los
     * traslados (guardado / cambio_caja) son pares −n/+n y no cuentan.
     *
     * @return array{filas: list<array>, gastadas: int, stock: int}
     */
    private function rankingGastadas(?string $desde): array
    {
        $movimientos = new \App\Models\PiezaStockMovimientoModel();
        $stock = (new PiezaInventario())->stockPorVariante();

        $q = $movimientos->select('variante_id, delta, creado_en')
            ->groupStart()->whereNotIn('motivo', ['guardado', 'cambio_caja'])->orWhere('motivo', null)->groupEnd();
        if ($desde !== null) {
            $q->where('creado_en >=', $desde);
        }

        $acum = [];
        foreach ($q->findAll() as $m) {
            $id = (int) $m['variante_id'];
            $acum[$id] ??= ['gastadas' => 0, 'entradas' => 0, 'ultima' => null];
            if ((int) $m['delta'] < 0) {
                $acum[$id]['gastadas'] -= (int) $m['delta'];
                if ($acum[$id]['ultima'] === null || $m['creado_en'] > $acum[$id]['ultima']) {
                    $acum[$id]['ultima'] = $m['creado_en'];
                }
            } else {
                $acum[$id]['entradas'] += (int) $m['delta'];
            }
        }
        $acum = array_filter($acum, static fn($a) => $a['gastadas'] > 0);
        $nombres = $this->nombresDeVariantes(array_keys($acum));

        $filas = [];
        $totalGastadas = 0;
        foreach ($acum as $id => $datos) {
            if (!isset($nombres[$id])) {
                continue;
            }
            $totalGastadas += $datos['gastadas'];
            $filas[] = [
                'nombre'   => $nombres[$id],
                'url'      => site_url('piezas/existencias/' . $id),
                'gastadas' => $datos['gastadas'],
                'entradas' => $datos['entradas'],
                'stock'    => $stock[$id] ?? 0,
                'ultima'   => $datos['ultima'],
            ];
        }
        usort(
            $filas,
            static fn($a, $b) => ($b['gastadas'] <=> $a['gastadas'])
                ?: strcmp((string) $b['ultima'], (string) $a['ultima'])
        );

        return [
            'filas'    => array_slice($filas, 0, 20),
            'gastadas' => $totalGastadas,
            // Mismo total que el índice y Existencias: sin la papelera.
            'stock'    => (new PiezaInventario())->totalGlobal(),
        ];
    }

    /**
     * Ranking de variantes por copias físicas impresas: la suma de la
     * `cantidad` de cada versión que ha ido en una placa ya marcada como
     * impresa (`piezas_placas.impresa_en`), agrupada por variante. Cuenta lo
     * que se mandó a la impresora, no lo que se juzgó después. Una placa de
     * reparto lleva sus propias filas (se mueven, no se duplican). Top 20.
     *
     * También devuelve los fallos: las `fallidas` de esas mismas filas,
     * ordenadas por unidades fallidas y luego por tasa.
     *
     * @return array{filas: list<array>, total: int, fallos: list<array>, fallidas: int}
     */
    private function rankingUnidadesImpresas(?string $desde): array
    {
        $vacio = ['filas' => [], 'total' => 0, 'fallos' => [], 'fallidas' => 0];
        $q = $this->placaModel->where('impresa_en IS NOT NULL');
        if ($desde !== null) {
            $q->where('impresa_en >=', $desde);
        }
        $fechaPlaca = array_column($q->findAll(), 'impresa_en', 'id');
        if ($fechaPlaca === []) {
            return $vacio;
        }

        $filasVersion = $this->placaVersionModel
            ->whereIn('placa_id', array_keys($fechaPlaca))
            ->findAll();
        if ($filasVersion === []) {
            return $vacio;
        }

        $varianteDeVersion = array_column(
            $this->versionModel
                ->whereIn('id', array_values(array_unique(array_column($filasVersion, 'version_id'))))
                ->findAll(),
            'variante_id',
            'id'
        );
        $nombres = $this->nombresDeVariantes(array_values(array_unique(array_map('intval', $varianteDeVersion))));

        $acum = [];
        foreach ($filasVersion as $fila) {
            $varianteId = (int) ($varianteDeVersion[$fila['version_id']] ?? 0);
            // Versión huérfana o pieza en la papelera: fuera del ranking.
            if (!isset($nombres[$varianteId])) {
                continue;
            }

            $acum[$varianteId] ??= ['unidades' => 0, 'fallidas' => 0, 'placas' => [], 'placasFallo' => [], 'ultima' => null, 'ultimoFallo' => null];
            $acum[$varianteId]['unidades'] += max(1, (int) $fila['cantidad']);
            if ((int) $fila['fallidas'] > 0) {
                $acum[$varianteId]['fallidas'] += (int) $fila['fallidas'];
                $acum[$varianteId]['placasFallo'][(int) $fila['placa_id']] = true;
                $fechaFallo = $fechaPlaca[$fila['placa_id']] ?? null;
                if ($fechaFallo !== null && $fechaFallo > (string) $acum[$varianteId]['ultimoFallo']) {
                    $acum[$varianteId]['ultimoFallo'] = $fechaFallo;
                }
            }
            $acum[$varianteId]['placas'][(int) $fila['placa_id']] = true;

            $fecha = $fechaPlaca[$fila['placa_id']] ?? null;
            if ($fecha !== null && ($acum[$varianteId]['ultima'] === null || $fecha > $acum[$varianteId]['ultima'])) {
                $acum[$varianteId]['ultima'] = $fecha;
            }
        }

        $ranking = [];
        $fallos  = [];
        foreach ($acum as $varianteId => $datos) {
            if ($datos['fallidas'] > 0) {
                $fallos[] = [
                    'nombre'   => $nombres[$varianteId],
                    'url'      => site_url('piezas/variante/' . $varianteId),
                    'fallidas' => $datos['fallidas'],
                    'unidades' => $datos['unidades'],
                    'tasa'     => (int) round($datos['fallidas'] / $datos['unidades'] * 100),
                    'placas'   => count($datos['placasFallo']),
                    'ultima'   => $datos['ultimoFallo'],
                ];
            }
            $ranking[] = [
                'nombre'   => $nombres[$varianteId],
                'url'      => site_url('piezas/variante/' . $varianteId),
                'unidades' => $datos['unidades'],
                'placas'   => count($datos['placas']),
                'ultima'   => $datos['ultima'],
            ];
        }
        usort(
            $ranking,
            static fn($a, $b) => ($b['unidades'] <=> $a['unidades'])
                ?: strcmp((string) $b['ultima'], (string) $a['ultima'])
        );

        usort($fallos, static fn($a, $b) => ($b['fallidas'] <=> $a['fallidas']) ?: ($b['tasa'] <=> $a['tasa']));

        return [
            'filas'    => array_slice($ranking, 0, 20),
            'total'    => array_sum(array_column($ranking, 'unidades')),
            'fallos'   => array_slice($fallos, 0, 20),
            'fallidas' => array_sum(array_column($fallos, 'fallidas')),
        ];
    }

    /**
     * Fotografía de este instante, no un histórico completo: por variante,
     * el `.blend` de la versión validada (o si no hay, el de la más
     * reciente en el estado que sea) más una ficha en texto con el
     * historial entero. Ni STL ni renders/referencias — se pueden
     * regenerar o rehacer sin drama; lo que de verdad hay que salvar de un
     * desastre es el máster de 3D, porque perderlo es repetir el modelado
     * desde cero. Carpetas por categoría → pieza, igual que se ven en el
     * índice, para que la copia sea reconocible sin tener que abrir cada
     * ficha.
     */
    public function backupDescargar()
    {
        $carpetaTmp = WRITEPATH . 'piezas/tmp';
        if (!is_dir($carpetaTmp) && !mkdir($carpetaTmp, 0775, true) && !is_dir($carpetaTmp)) {
            throw new RuntimeException('No se pudo crear la carpeta temporal para la copia de seguridad.');
        }
        $rutaZip = $carpetaTmp . '/piezas-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($rutaZip, \ZipArchive::CREATE) !== true) {
            throw new RuntimeException('No se pudo crear el zip de la copia de seguridad.');
        }

        // Puede haber bastantes .blend que copiar: el límite por defecto de
        // PHP se queda corto para una colección grande. Si el hosting tiene
        // esta función deshabilitada, sigue con el límite que haya.
        @set_time_limit(300);

        $categorias = array_column($this->categoriaModel->ordenadas(), null, 'id');

        $lineasCategorias = ['Categorías (orden del índice):', ''];
        foreach ($categorias as $categoria) {
            $lineasCategorias[] = '- ' . $categoria['nombre'];
        }
        $zip->addFromString('categorias.txt', implode("\n", $lineasCategorias) . "\n");

        foreach ($this->familiaModel->where('borrado_en', null)->orderBy('nombre', 'ASC')->findAll() as $familia) {
            $carpetaCategoria = !empty($familia['categoria_id']) && isset($categorias[$familia['categoria_id']])
                ? $this->paraNombreDeArchivo($categorias[$familia['categoria_id']]['nombre'])
                : 'sin-categoria';
            $carpetaFamilia = $this->paraNombreDeArchivo($familia['nombre']) ?: ('pieza-' . $familia['id']);

            foreach ($this->varianteModel->where('familia_id', $familia['id'])->where('borrado_en', null)
                ->orderBy('nombre', 'ASC')->findAll() as $variante) {
                $this->empaquetarVarianteEnBackup($zip, $carpetaCategoria . '/' . $carpetaFamilia, $familia, $variante);
            }
        }

        $zip->close();

        // El fichero tiene que seguir existiendo cuando DownloadResponse lo
        // lea durante send(), que ocurre después de que este método
        // retorne — por eso el borrado va en un shutdown function, no aquí.
        register_shutdown_function(static function () use ($rutaZip) {
            @unlink($rutaZip);
        });

        return $this->response->download($rutaZip, null, true);
    }

    /**
     * Una variante = una carpeta con su ficha en texto y, si hay a qué
     * apuntar, el `.blend` de la versión de referencia. El nombre de fichero
     * lleva el número de versión para que quede claro de qué momento es la
     * fotografía si algún día se compara con una copia más reciente.
     */
    private function empaquetarVarianteEnBackup(\ZipArchive $zip, string $carpetaBase, array $familia, array $variante): void
    {
        $carpeta = $carpetaBase . '/' . ($this->paraNombreDeArchivo($variante['nombre']) ?: ('variante-' . $variante['id']));

        // Todas las validadas (nunca se sabe cuál hará falta consultar más
        // adelante) más, aparte, lo último conocido si hay trabajo posterior
        // sin consolidar: o bien una versión más nueva sin validar todavía,
        // o bien —cuando la validada SÍ es la última versión creada— una
        // sesión ya subida en la rama abierta que parte de ella. En los dos
        // casos se guarda aparte, con sufijo EN-DESARROLLO, sin sustituir a
        // la validada.
        $versiones = $this->versionModel->where('variante_id', $variante['id'])->orderBy('numero', 'DESC')->findAll();
        $incluidas = array_values(array_filter($versiones, static fn(array $v) => $v['estado'] === 'validada'));
        $ultima    = $versiones[0] ?? null;

        $sesionSinVersion = null;
        if ($ultima !== null && $ultima['estado'] !== 'validada') {
            // Ya hay una versión más nueva (sin validar) que la última
            // validada: eso ya es "lo último conocido", no hace falta mirar
            // la rama abierta.
            $incluidas[] = $ultima;
        } else {
            // O no hay ninguna versión todavía, o la última que hay ya está
            // validada: en los dos casos, lo que pueda haber en la rama
            // abierta (invariante 2/3: como mucho una) es lo único más nuevo
            // que puede existir.
            $rama = $this->ramaModel->abiertaDe((int) $variante['id']);
            $sesionSinVersion = $rama ? $this->sesionModel->ultimaSubida((int) $rama['id']) : null;
        }

        foreach ($incluidas as $version) {
            if ($this->almacen->existe($version['ruta_blend'])) {
                $esValidada = $version['estado'] === 'validada';
                $zip->addFile(
                    $this->almacen->absoluta($version['ruta_blend']),
                    $carpeta . '/' . $this->nombreArchivo($variante, $version, 'blend', $esValidada ? null : 'EN-DESARROLLO')
                );
            }
        }

        if ($sesionSinVersion && $this->almacen->existe($sesionSinVersion['ruta_blend'])) {
            // Con validada de por medio, el nombre lleva su "vNNN-" delante:
            // sin eso, el fichero EN-DESARROLLO no dice a partir de qué
            // versión se sigue trabajando, y esa referencia se pierde en
            // cuanto sale de esta carpeta.
            $prefijoVersion = ($ultima !== null && $ultima['estado'] === 'validada')
                ? sprintf('v%03d-', (int) $ultima['numero'])
                : '';
            // Mismas partes que nombreArchivo() (sku, familia, variante): sin
            // la familia, "base-v002-..." no distingue de qué pieza es en
            // cuanto hay dos variantes con el mismo nombre suelto.
            $partes = array_filter([
                $this->paraNombreDeArchivo($variante['sku'] ?? null),
                $this->paraNombreDeArchivo($familia['nombre'] ?? null),
                $this->paraNombreDeArchivo($variante['nombre'] ?? null) ?: 'variante-' . $variante['id'],
            ]);
            $nombre = implode('-', $partes)
                . sprintf('-%ssesion-%03d-EN-DESARROLLO.blend', $prefijoVersion, (int) $sesionSinVersion['numero']);
            $zip->addFile($this->almacen->absoluta($sesionSinVersion['ruta_blend']), $carpeta . '/' . $nombre);
        }

        $zip->addFromString(
            $carpeta . '/ficha.md',
            $this->fichaMarkdown($familia, $variante, $versiones, $incluidas, $sesionSinVersion)
        );
    }

    /**
     * @param array      $incluidas        versiones cuyo .blend viaja en esta copia (validadas + la última en curso, si aplica)
     * @param array|null $sesionSinVersion última sesión subida, solo cuando la variante aún no tiene ninguna versión promocionada
     */
    private function fichaMarkdown(array $familia, array $variante, array $versiones, array $incluidas, ?array $sesionSinVersion = null): string
    {
        $l = [];
        $l[] = '# ' . $familia['nombre'] . ' — ' . $variante['nombre'];
        $l[] = '';
        if (!empty($variante['sku'])) {
            $l[] = '- SKU: ' . $variante['sku'];
        }
        if (!empty($variante['enlace_original'])) {
            $l[] = '- Enlace al original: ' . $variante['enlace_original'];
        }
        if (!empty($familia['notas'])) {
            $l[] = '- Notas de la pieza: ' . $familia['notas'];
        }
        if (!empty($variante['notas'])) {
            $l[] = '- Notas de la variante: ' . $variante['notas'];
        }
        $l[] = '';

        $l[] = '## Versiones incluidas en esta copia';
        if (empty($incluidas) && !$sesionSinVersion) {
            $l[] = '';
            $l[] = 'Sin ninguna versión promocionada ni ninguna subida todavía: no hay `.blend` que incluir.';
        } else {
            foreach ($incluidas as $version) {
                $esValidada = $version['estado'] === 'validada';
                $l[] = '';
                $l[] = sprintf(
                    '**v%03d** · %s%s · %s',
                    (int) $version['numero'],
                    $version['estado'],
                    $esValidada ? ' (la buena)' : ' · **EN DESARROLLO — todavía sin validar**',
                    $version['promocionada_en']
                );
                if (!empty($version['cambio'])) {
                    $l[] = '';
                    $l[] = $version['cambio'];
                }
                if (!empty($version['medidas'])) {
                    $l[] = '';
                    $l[] = 'Medidas: ' . $version['medidas'];
                }
                if (!empty($version['resultado'])) {
                    $l[] = '';
                    $l[] = 'Resultado: ' . $version['resultado'];
                }
            }

            // Trabajo posterior a la última versión (validada o no) que
            // todavía no se ha promocionado: existe en paralelo, no sustituye
            // a ninguna de las de arriba. Si parte de una validada, se dice
            // de cuál — es la misma referencia que ya lleva el nombre del
            // fichero.
            if ($sesionSinVersion) {
                $baseValidada = $incluidas[0] ?? null;
                $l[] = '';
                $l[] = sprintf(
                    '**Sesión %d**%s · sin promocionar todavía · **EN DESARROLLO — todavía sin validar** · %s',
                    (int) $sesionSinVersion['numero'],
                    $baseValidada ? sprintf(' · a partir de v%03d', (int) $baseValidada['numero']) : '',
                    $sesionSinVersion['subida_en']
                );
                if (!empty($sesionSinVersion['log'])) {
                    $l[] = '';
                    $l[] = $sesionSinVersion['log'];
                }
            }
        }
        $l[] = '';

        $l[] = '## Historial completo';
        $l[] = '';
        if (empty($versiones)) {
            $l[] = 'Sin versiones.';
        } else {
            foreach ($versiones as $v) {
                $l[] = sprintf('- v%03d · %s · %s · %s', (int) $v['numero'], $v['estado'], $v['promocionada_en'], $v['cambio']);
            }
        }
        $l[] = '';

        $componentes = $this->componentesDe((int) $variante['id']);
        if (!empty($componentes)) {
            $l[] = '## Compuesta de';
            $l[] = '';
            foreach ($componentes as $c) {
                if (!$c['variante'] || !$c['familia']) {
                    continue;
                }
                $vig  = $c['vigente'];
                $orig = $c['version'];
                $ver  = $vig ? sprintf('v%03d (vigente)', (int) $vig['numero']) : 'sin versiones';
                if ($vig && $orig && (int) $orig['id'] !== (int) $vig['id']) {
                    $ver .= sprintf(', se añadió con v%03d', (int) $orig['numero']);
                }
                $l[] = sprintf(
                    '- %s / %s · %s%s',
                    $c['familia']['nombre'],
                    $c['variante']['nombre'],
                    $ver,
                    !empty($c['notas']) ? ' — ' . $c['notas'] : ''
                );
            }
            $l[] = '';
        }

        // Cuenta, no ficheros: esta copia es solo texto + el .blend de
        // referencia (ver cabecera de backupDescargar). Sirve para saber
        // qué se dejó fuera sin tener que adivinarlo.
        $nReferencias = count($this->referenciaModel->deVariante((int) $familia['id'], (int) $variante['id']));
        $nRenders     = $this->renderModel->where('variante_id', $variante['id'])->countAllResults();
        $nStl         = array_sum(array_map(fn(array $v) => count($this->servicio->stlsConFicheroDe((int) $v['id'])), $incluidas));
        $l[] = '## No incluido en esta copia';
        $l[] = '';
        $l[] = sprintf(
            '%d referencia(s) de esta variante, %d render(es) de esta variante, %d STL de las versiones incluidas.',
            $nReferencias,
            $nRenders,
            $nStl
        );

        return implode("\n", $l) . "\n";
    }

    /**
     * Cuánto pesa una variante en disco: sus versiones (.blend + .stl) y
     * TODAS sus sesiones, de cualquier rama, abierta o cerrada, purgada o
     * no — el fichero puede estar ya en la papelera de ficheros, pero sigue
     * siendo peso que le pertenece a esta variante hasta que se purgue de
     * verdad. Reutilizado por la ficha (tarjeta de estadísticas) y por
     * `/piezas/estadisticas` (ranking por pieza).
     *
     * @return array{versiones: int, sesiones: int, total: int} bytes
     */
    private function pesoDeVariante(int $varianteId): array
    {
        $bytesVersiones = 0;
        foreach ($this->versionModel->where('variante_id', $varianteId)->findAll() as $version) {
            $bytesVersiones += $this->almacen->tamano($version['ruta_blend']) ?? 0;
            foreach ($this->servicio->stlsDe((int) $version['id']) as $stl) {
                $bytesVersiones += $this->almacen->tamano($stl['ruta_stl']) ?? 0;
            }
        }

        $bytesSesiones = 0;
        foreach ($this->ramaModel->where('variante_id', $varianteId)->findAll() as $rama) {
            foreach ($this->sesionModel->where('rama_id', $rama['id'])->findAll() as $sesion) {
                $bytesSesiones += $this->almacen->tamano($sesion['ruta_blend']) ?? 0;
            }
        }

        return [
            'versiones' => $bytesVersiones,
            'sesiones'  => $bytesSesiones,
            'total'     => $bytesVersiones + $bytesSesiones,
        ];
    }

    // ---- Categorías -----------------------------------------------------

    /**
     * Pautas de promoción: se reescriben enteras cada vez (el textarea del
     * desplegable manda el texto completo, una pauta por línea), no hay
     * alta/borrado de una pauta suelta.
     */
    public function guardarPautas()
    {
        return $this->ejecutar(
            function () {
                (new PiezaConfigModel())->guardarPautas((string) $this->request->getPost('texto'));

                return true;
            },
            fn() => $this->volverDelMenu(),
            fn() => 'Pautas guardadas.'
        );
    }

    /**
     * Ajustes de la calculadora de tiempo del índice: la referencia medida a
     * mano (X capas tardaron Y minutos, de ahí sale el minuto/capa) y los
     * minutos fijos de preparación. Se reescriben enteros, como las pautas.
     */
    public function guardarCalculadoraTiempo()
    {
        return $this->ejecutar(
            function () {
                (new PiezaConfigModel())->guardarCalculadoraTiempo(
                    (int) $this->request->getPost('capas_referencia'),
                    (float) $this->request->getPost('minutos_referencia'),
                    (float) $this->request->getPost('minutos_preparacion')
                );

                return true;
            },
            fn() => $this->volverDelMenu(),
            fn() => 'Ajustes de la calculadora guardados.'
        );
    }

    /**
     * Ajuste global de resina (precio por litro + densidad g/mL), editable
     * desde el desplegable del índice. Con esto y el volumen con soportes de
     * cada trozo sale el coste de resina por pieza. Ambos campos en blanco
     * = sin precio: entonces solo se enseñan volumen y peso, sin coste.
     */
    public function guardarPrecioResina()
    {
        return $this->ejecutar(
            function () {
                $precio   = $this->aPeso($this->request->getPost('precio_resina_eur_litro'));
                $densidad = $this->aPeso($this->request->getPost('densidad_resina_g_ml'));
                (new PiezaConfigModel())->guardarResina(
                    $precio !== null ? (float) $precio : null,
                    $densidad !== null ? (float) $densidad : null
                );

                return true;
            },
            fn() => $this->volverDelMenu(),
            fn() => 'Ajustes de resina guardados.'
        );
    }

    public function crearCategoria()
    {
        return $this->ejecutar(
            fn() => $this->servicio->crearCategoria((string) $this->request->getPost('nombre')),
            fn() => $this->volverDelMenu(),
            fn($categoria) => 'Categoría "' . $categoria['nombre'] . '" creada.'
        );
    }

    /**
     * Ocultar/mostrar en el catálogo de sterclicks (SterclicksApi::catalogo()).
     * Ocultar una categoría o familia oculta también todo lo que cuelga de
     * ella, aunque la variante en sí siga marcada como visible.
     */
    public function toggleVisibilidadCategoria(int $id)
    {
        return $this->ejecutar(
            function () use ($id) {
                $categoria = $this->categoriaModel->find($id);
                if (!$categoria) {
                    throw new RuntimeException('Esa categoría no existe.');
                }
                $visible = empty($categoria['visible_sterclicks']) ? 1 : 0;
                $this->categoriaModel->update($id, ['visible_sterclicks' => $visible]);
                (new \App\Services\SterclicksClient())->sincronizarCatalogo();
                return ['nombre' => $categoria['nombre'], 'visible' => $visible];
            },
            fn() => site_url('piezas'),
            fn($r) => $r['visible']
                ? '"' . $r['nombre'] . '" vuelve a verse en sterclicks.'
                : '"' . $r['nombre'] . '" oculta de sterclicks (y todo lo de dentro).'
        );
    }

    public function toggleVisibilidadFamilia(int $id)
    {
        return $this->ejecutar(
            function () use ($id) {
                $familia = $this->familiaModel->find($id);
                if (!$familia) {
                    throw new RuntimeException('Esa pieza no existe.');
                }
                $visible = empty($familia['visible_sterclicks']) ? 1 : 0;
                $this->familiaModel->update($id, ['visible_sterclicks' => $visible]);
                (new \App\Services\SterclicksClient())->sincronizarCatalogo();
                return ['nombre' => $familia['nombre'], 'visible' => $visible];
            },
            fn() => site_url('piezas'),
            fn($r) => $r['visible']
                ? '"' . $r['nombre'] . '" vuelve a verse en sterclicks.'
                : '"' . $r['nombre'] . '" oculta de sterclicks (y todas sus variantes).'
        );
    }

    public function toggleVisibilidadVariante(int $id)
    {
        return $this->ejecutar(
            function () use ($id) {
                $variante = $this->varianteModel->find($id);
                if (!$variante) {
                    throw new RuntimeException('Esa variante no existe.');
                }
                $visible = empty($variante['visible_sterclicks']) ? 1 : 0;
                $this->varianteModel->update($id, ['visible_sterclicks' => $visible]);
                (new \App\Services\SterclicksClient())->sincronizarCatalogo();
                return ['id' => $id, 'nombre' => $variante['nombre'], 'visible' => $visible];
            },
            fn($r) => site_url('piezas/variante/' . $r['id']),
            fn($r) => $r['visible']
                ? '"' . $r['nombre'] . '" vuelve a verse en sterclicks.'
                : '"' . $r['nombre'] . '" oculta de sterclicks.'
        );
    }

    public function renombrarCategoria(int $id)
    {
        return $this->ejecutar(
            fn() => $this->servicio->renombrarCategoria($id, (string) $this->request->getPost('nombre')),
            fn() => $this->volverDelMenu(),
            fn($categoria) => 'Categoría renombrada a "' . $categoria['nombre'] . '".'
        );
    }

    public function borrarCategoria(int $id)
    {
        return $this->ejecutar(
            fn() => $this->servicio->borrarCategoria($id),
            fn() => $this->volverDelMenu(),
            // Decir cuántas piezas se han quedado sueltas evita el susto de
            // verlas aparecer de golpe al final del índice.
            fn($resultado) => sprintf(
                'Categoría "%s" borrada.%s',
                $resultado['categoria']['nombre'],
                $resultado['descolocadas'] > 0
                    ? sprintf(' %d pieza(s) quedan sin clasificar, al final del listado.', $resultado['descolocadas'])
                    : ''
            )
        );
    }

    public function moverCategoria(int $id, string $direccion)
    {
        return $this->ejecutar(
            fn() => $this->servicio->moverCategoria($id, $direccion === 'subir' ? -1 : 1),
            fn() => site_url('piezas'),
            fn($categoria) => 'Orden actualizado.'
        );
    }

    /** Orden de las categorías arrastrándolas en el modal (fetch, JSON). */
    public function ordenarCategorias()
    {
        try {
            $this->servicio->ordenarCategorias((array) $this->request->getPost('orden'));
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $e->getMessage()]);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Mueve una pieza de categoría desde el propio listado (el modo
     * "Organizar"): valor vacío = sacarla de todas, que es distinto de
     * borrarla y hay que poder hacerlo sin pasar por ningún formulario.
     */
    public function clasificarFamilia(int $familiaId)
    {
        $categoriaId = $this->request->getPost('categoria_id');

        return $this->ejecutar(
            fn() => $this->servicio->clasificarFamilia(
                $familiaId,
                ($categoriaId === null || $categoriaId === '') ? null : (int) $categoriaId
            ),
            fn() => site_url('piezas'),
            function ($familia) {
                if (empty($familia['categoria_id'])) {
                    return '"' . $familia['nombre'] . '" queda sin clasificar.';
                }
                $categoria = $this->categoriaModel->find($familia['categoria_id']);

                return '"' . $familia['nombre'] . '" movida a ' . ($categoria['nombre'] ?? 'su categoría') . '.';
            }
        );
    }

    /**
     * Ficha de variante: el aviso de trabajo vivo va ARRIBA, antes que nada
     * (spec 7.1). Es el que evita ponerse a trabajar desde el sobremesa
     * sobre algo que quedó a medias en el portátil.
     */
    public function variante(int $id)
    {
        $variante = $this->varianteModel->find($id);
        if (!$variante) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa variante no existe.');
        }

        $estado    = $this->sync->estadoDeSincronizacion($id);
        $versiones = $this->versionModel->where('variante_id', $id)->orderBy('numero', 'DESC')->findAll();

        // Sugerencia para "marcar impresa" (exposición, posición en la
        // placa...): la última vez que se imprimió ALGUNA versión de esta
        // variante es el mejor punto de partida para la próxima, en vez de
        // un textarea en blanco cada vez — sobre todo para la posición en
        // la placa, que rara vez cambia entre reimpresiones de la misma pieza.
        $sugerenciaImpresion = null;
        foreach ($versiones as $version) {
            if (!empty($version['params_impresion'])) {
                $sugerenciaImpresion = $version['params_impresion'];
                break;
            }
        }

        // Precio/densidad de resina una sola vez: el coste por versión sale
        // del volumen con soportes de sus trozos por este precio.
        $cfgResina = (new PiezaConfigModel())->resina();

        foreach ($versiones as &$version) {
            $version['pendiente_de_juicio'] = $this->llevaDemasiadoPendiente($version);
            $version['sesiones']            = $this->sesionesQueLlevaronA((int) $version['id']);
            // Por versión, no por familia (a diferencia de las referencias):
            // es el resultado visual de esa iteración concreta.
            $version['renders']             = $this->renderModel
                ->where('version_id', $version['id'])->orderBy('subida_en', 'DESC')->findAll();
            // Cuánto pesa esta versión en disco (spec: "qué ocupa cada
            // fichero"), junto a sus botones de descarga.
            $version['tamano_blend']        = $this->almacen->tamano($version['ruta_blend']);
            // Varios STL por versión (fase 21): la pieza entera, o cada
            // trozo si se imprime por partes y se monta.
            $version['stls'] = array_map(function (array $stl) {
                $stl['tamano'] = $this->almacen->tamano($stl['ruta_stl']);

                return $stl;
            }, $this->servicio->stlsDe((int) $version['id']));
            // Volumen, peso y coste de resina de la versión (suma de sus
            // trozos): se enseña junto a los STL en la ficha.
            $version['resina'] = $this->resinaDeStls($version['stls'], $cfgResina);
        }
        unset($version);

        // Tarjeta de estadísticas de la ficha: tamaño en disco (desglosado,
        // no solo el total, para saber si el peso está en las versiones que
        // importan o en sesiones intermedias que ya podrían aligerarse) más
        // un par de datos que solo tienen sentido mirados por pieza — no
        // caben en el listado principal sin abarrotarlo.
        $sesionesTotales = 0;
        foreach ($this->ramaModel->where('variante_id', $id)->findAll() as $rama) {
            $sesionesTotales += $this->sesionModel->where('rama_id', $rama['id'])->countAllResults();
        }
        $estadisticasPieza = [
            'peso'      => $this->pesoDeVariante($id),
            'intentos'  => count(array_filter($versiones, static fn($v) => $v['estado'] !== 'borrador')),
            'sesiones'  => $sesionesTotales,
            'dias_vida' => $this->diasDesde($variante['creado_en']),
        ];

        $historialPlacas = $this->placasDeLaVariante($id);

        // Misma fila que ya está en $versiones (con sus 'renders' ya cargados),
        // no una consulta aparte: así la cabecera puede mostrar la imagen de
        // la versión buena sin duplicar la carga de renders.
        $validada = null;
        foreach ($versiones as $v) {
            if ($v['estado'] === 'validada') {
                $validada = $v;
                break;
            }
        }

        // Botón "Añadir a la placa" de la cabecera: la misma versión que
        // ofrece la galería (validada, o la última para imprimir/sin juzgar),
        // y si en la placa ya va otra versión más vieja de esta variante, se
        // ofrece actualizarla en vez de meter la pieza dos veces.
        $carrito        = $this->carritoActual();
        $versionPlaca   = $this->versionParaImprimir($id);
        $versionPlacaVieja = null;
        if ($versionPlaca && $carrito !== [] && !in_array((int) $versionPlaca['id'], $carrito, true)) {
            $vieja = $this->versionModel->whereIn('id', $carrito)->where('variante_id', $id)->first();
            $versionPlacaVieja = $vieja ? (int) $vieja['id'] : null;
        }

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('ficha_variante_nueva', $nueva === '1');
        }

        return view(session('ficha_variante_nueva') !== false ? 'piezas/variante_nueva' : 'piezas/variante', [
            'variante'  => $variante,
            'familia'   => $this->familiaModel->find($variante['familia_id']),
            // Solo las de esta variante (más las de antes del cambio que
            // aún no distinguía variante, ver PiezaReferenciaModel).
            'referencias' => $this->referenciaModel->deVariante((int) $variante['familia_id'], $id),
            // Renders sueltos (fase 31): de esta variante pero sin versión
            // concreta todavía — antes de la primera promoción es la única
            // clase de render que puede existir. Los que sí tienen versión
            // ya se ven en su historial (arriba, dentro de $versiones).
            'rendersSueltos' => $this->renderModel
                ->where('variante_id', $id)->where('version_id', null)->orderBy('subida_en', 'DESC')->findAll(),
            'origen'    => $this->versionDeOrigen($variante),
            'versiones' => $versiones,
            'validada'  => $validada,
            'rama'      => $estado['rama'],
            'ramaNombre' => $estado['rama'] ? $this->ramaModel->nombre($estado['rama']) : null,
            'sesiones'  => $this->sesionesDeRama($estado['rama']),
            'estado'    => $estado,
            'bloqueo'   => $this->descripcionBloqueo($estado['sesion_abierta'], $estado['descargas_pendientes']),
            'pendientes' => $this->descripcionPendientes($estado['descargas_pendientes']),
            'acciones'  => $this->accionesDisponibles($estado, $versiones),
            // Checklist recordatorio antes de promocionar (spec: pautas de
            // promoción). Vacío cuando aún no se ha configurado ninguna.
            'pautas'    => (new PiezaConfigModel())->pautasPromocion(),
            'existencias' => $this->existenciasDeVariante($variante),
            'pedidosDeLaPieza' => db_connect()->table('piezas_pedidos_lineas l')
                ->select('p.id, p.estado, p.origen, p.referencia_externa, p.creado_en, l.cantidad, l.cantidad_completada')
                ->join('piezas_pedidos p', 'p.id = l.pedido_id')
                ->where('l.variante_id', $id)
                ->orderBy('p.creado_en', 'DESC')
                ->get()->getResultArray(),
            // Para el modal de referencia: imágenes de esos mismos pedidos,
            // que se pueden copiar como referencia sin volver a subirlas.
            'imagenesDePedidos' => $this->imagenesDePedidosDe($id),
            'familias'  => $this->familiaModel->orderBy('nombre', 'ASC')->findAll(),
            // Para el modal "Independizar": a dónde puede ir y qué se lleva.
            'categorias'    => $this->categoriaModel->ordenadas(),
            'descendientes' => $this->servicio->descendientesEnLaPieza($id),
            'hermanasVivas' => $this->varianteModel->where('familia_id', $variante['familia_id'])
                ->where('borrado_en', null)->where('id !=', $id)->countAllResults(),
            'carrito'   => $carrito,
            'versionPlaca'      => $versionPlaca,
            'versionPlacaVieja' => $versionPlacaVieja,
            // "Compuesta de" (spec 11.1 ampliado): qué otras piezas estaban
            // en la escena de esta variante. Puramente informativo.
            'componentes'           => $this->componentesDe($id),
            'versionesParaComponer' => $this->versionesParaComponer($id),
            'sugerenciaImpresion'   => $sugerenciaImpresion,
            'estadisticasPieza'     => $estadisticasPieza,
            // En qué placas ha ido esta pieza y cómo salió cada una (fase
            // 39): cierra el círculo del cuaderno — lo que se aprendió
            // imprimiéndola se consulta desde la pieza, que es donde uno
            // está cuando decide volver a mandarla a la impresora. Trae
            // también las capturas de cada fila y el conjunto entero, para
            // comparar posiciones (fase 44).
            'placasDeLaPieza'    => $historialPlacas['placas'],
            'capturasDeLaPieza'  => $historialPlacas['capturas'],
            // Precio/densidad de resina, para rotular el coste de cada
            // versión y enlazar a los ajustes si falta el precio.
            'resinaConfig'       => $cfgResina,
        ]);
    }

    /**
     * Las placas en las que se imprimió alguna versión de esta variante, de
     * la más reciente a la más vieja, con el veredicto de cada una, qué
     * versión llevaba y las capturas de cada fila (fase 44).
     *
     * @return array{placas: list<array>, capturas: list<array>}
     */
    private function placasDeLaVariante(int $varianteId): array
    {
        $versionIds = array_column(
            $this->versionModel->select('id')->where('variante_id', $varianteId)->findAll(),
            'id'
        );
        if ($versionIds === []) {
            return ['placas' => [], 'capturas' => []];
        }

        $filas = $this->placaVersionModel->whereIn('version_id', $versionIds)->findAll();
        if ($filas === []) {
            return ['placas' => [], 'capturas' => []];
        }

        $placas = $this->placaModel
            ->whereIn('id', array_unique(array_column($filas, 'placa_id')))
            ->orderBy('creado_en', 'DESC')
            ->findAll();

        // Una placa puede llevar dos versiones distintas de la misma pieza
        // (una prueba con dos alturas de capa, por ejemplo): se indexa por
        // placa y se guardan todas las versiones que puso. `fila_id` viaja
        // con cada una para poder colgarle capturas (fase 44): la gestión
        // de esas fotos vive aquí, en la ficha de la pieza, no en la placa.
        $porPlaca = [];
        $todasLasImagenes = [];
        foreach ($filas as $fila) {
            $version = $this->versionModel->find($fila['version_id']);
            if ($version) {
                $imagenes = $this->placaVersionImagenModel->where('placa_version_id', $fila['id'])
                    ->orderBy('orden')->orderBy('id')->findAll();

                $porPlaca[(int) $fila['placa_id']][] = [
                    'fila_id'  => (int) $fila['id'],
                    'numero'   => (int) $version['numero'],
                    'cantidad' => (int) $fila['cantidad'],
                    'notas'    => $fila['notas'],
                    'imagenes' => $imagenes,
                ];

                foreach ($imagenes as $imagen) {
                    $todasLasImagenes[] = $imagen + ['placa_id' => (int) $fila['placa_id']];
                }
            }
        }

        return [
            'placas'   => array_map(static fn(array $placa) => [
                'placa'     => $placa,
                'versiones' => $porPlaca[(int) $placa['id']] ?? [],
            ], $placas),
            // Todas las capturas juntas, para poder comparar de un vistazo
            // qué posición salió bien y cuál no repetir, sin tener que abrir
            // placa por placa.
            'capturas' => $todasLasImagenes,
        ];
    }

    /**
     * Revisar impresiones: un solo listado con todas las versiones sin
     * juzgar —borrador (para imprimir) e impresa (impresa y pendiente de
     * validar o descartar)— de cualquier pieza. Después de una tanda de
     * impresión hay que juzgar diez piezas de golpe, y entrar a la ficha de
     * cada una para pulsar un botón es un coñazo; aquí se hace la ronda
     * entera de un tirón.
     *
     * No tiene verbos propios (mismo criterio que "Pendientes de crear"): la
     * vista llama por fetch() a version/(:num)/impresa, /validar y
     * /descartar —los mismos que la ficha—, que ya devuelven JSON cuando la
     * petición es AJAX. Lo único propio es esta lectura.
     */
    public function revisarImpresiones()
    {
        $versiones = $this->versionModel
            ->whereIn('estado', ['borrador', 'impresa'])
            ->orderBy('promocionada_en', 'DESC')
            ->findAll();

        // Variantes y familias vivas: una versión de una pieza en la papelera
        // (invariante 6) no se juzga desde aquí — se cae de la lista, igual
        // que en el resto del módulo.
        $variantes = [];
        foreach ($this->varianteModel->where('borrado_en', null)->findAll() as $v) {
            $variantes[(int) $v['id']] = $v;
        }
        $familias = [];
        foreach ($this->familiaModel->where('borrado_en', null)->findAll() as $f) {
            $familias[(int) $f['id']] = $f;
        }

        $versiones = array_values(array_filter(
            $versiones,
            static fn(array $v) => isset($variantes[(int) $v['variante_id']])
                && isset($familias[(int) ($variantes[(int) $v['variante_id']]['familia_id'] ?? 0)])
        ));

        $ids = array_map(static fn(array $v) => (int) $v['id'], $versiones);

        // STL por versión: para un borrador, saber si de verdad hay algo que
        // imprimir antes de marcarlo impreso.
        $stlsPorVersion = (new \App\Models\PiezaVersionStlModel())->porVersiones($ids);

        // Un render con el que reconocer la pieza en su fila: el de esta
        // versión concreta si lo hay, si no cualquiera de la variante.
        $rendersPorVariante = [];
        $varianteIds = array_values(array_unique(array_map(
            static fn(array $v) => (int) $v['variante_id'],
            $versiones
        )));
        if ($varianteIds !== []) {
            foreach ($this->renderModel->whereIn('variante_id', $varianteIds)
                ->orderBy('subida_en', 'DESC')->findAll() as $r) {
                $rendersPorVariante[(int) $r['variante_id']][] = $r;
            }
        }

        // En qué placa(s) del histórico iba cada versión: el contexto de
        // "esto salió de la placa del martes".
        $placasPorVersion = [];
        if ($ids !== []) {
            $enlaces  = $this->placaVersionModel->whereIn('version_id', $ids)->findAll();
            $placaIds = array_values(array_unique(array_map(static fn($e) => (int) $e['placa_id'], $enlaces)));
            $placas   = [];
            if ($placaIds !== []) {
                foreach ($this->placaModel->select('id, nombre, creado_en')->whereIn('id', $placaIds)->findAll() as $p) {
                    $placas[(int) $p['id']] = $p;
                }
            }
            foreach ($enlaces as $e) {
                $p = $placas[(int) $e['placa_id']] ?? null;
                if ($p !== null) {
                    $placasPorVersion[(int) $e['version_id']][] = $p;
                }
            }
        }

        // La versión validada de cada variante, si la hay (invariante 1: como
        // mucho una). Sirve para avisar de una impresa que se quedó
        // descolgada: se siguió trabajando, otra iteración por encima ya es
        // la buena, y esta nunca se llegó a juzgar. El aviso deja
        // descartarla directa — la decisión sigue siendo del usuario.
        $validadaPorVariante = [];
        if ($varianteIds !== []) {
            foreach ($this->versionModel->select('variante_id, numero')
                ->whereIn('variante_id', $varianteIds)->where('estado', 'validada')->findAll() as $val) {
                $validadaPorVariante[(int) $val['variante_id']] = (int) $val['numero'];
            }
        }

        $ahora = time();
        $filas = array_map(function (array $v) use ($variantes, $familias, $stlsPorVersion, $rendersPorVariante, $placasPorVersion, $validadaPorVariante, $ahora) {
            $variante = $variantes[(int) $v['variante_id']];
            $familia  = $familias[(int) $variante['familia_id']];

            // Solo tiene sentido para una impresa sin juzgar: un borrador que
            // aún no se ha impreso no está "descolgado", está por hacer.
            $numeroValidada = $validadaPorVariante[(int) $v['variante_id']] ?? null;
            $superadaPorValidada = ($v['estado'] === 'impresa' && $numeroValidada !== null && $numeroValidada > (int) $v['numero'])
                ? $numeroValidada
                : null;

            $renders = $rendersPorVariante[(int) $v['variante_id']] ?? [];
            $render  = null;
            foreach ($renders as $r) {
                if ((int) ($r['version_id'] ?? 0) === (int) $v['id']) {
                    $render = $r;
                    break;
                }
            }
            $render ??= $renders[0] ?? null;

            $dias = (int) floor(($ahora - strtotime($v['promocionada_en'])) / 86400);

            return [
                'id'               => (int) $v['id'],
                'variante_id'      => (int) $v['variante_id'],
                'numero'           => (int) $v['numero'],
                'estado'           => $v['estado'],
                'cambio'           => $v['cambio'],
                'medidas'          => $v['medidas'],
                'params_impresion' => $v['params_impresion'],
                'resultado'        => $v['resultado'],
                'promocionada_en'  => $v['promocionada_en'],
                'dias'             => $dias,
                'olvidada'         => $dias >= self::DIAS_PENDIENTE_DE_JUICIO,
                'familia'          => $familia['nombre'],
                'variante'         => $variante['nombre'],
                // Tareas y advertencia de la pieza: se apuntan desde esta
                // misma pantalla al revisar la impresión y son las mismas que
                // salen en el modal del índice.
                'tareas'           => $variante['tareas'] ?? '',
                'advertencia'      => $variante['advertencia'] ?? '',
                'stls'             => count($stlsPorVersion[(int) $v['id']] ?? []),
                'render'           => $render,
                'placas'           => $placasPorVersion[(int) $v['id']] ?? [],
                // Número de la versión validada que la deja atrás (o null).
                'superada_por_validada' => $superadaPorValidada,
            ];
        }, $versiones);

        // impresa primero (bloquea el trabajo nuevo, invariante 9), luego
        // borrador; dentro de impresa, las que ya tienen una validada por
        // encima van arriba del todo (es justo lo que se cuela sin ver),
        // y a igualdad, por fecha desc.
        usort($filas, static function (array $a, array $b) {
            $orden = ['impresa' => 0, 'borrador' => 1];

            return ($orden[$a['estado']] <=> $orden[$b['estado']])
                ?: ((int) !empty($b['superada_por_validada']) <=> (int) !empty($a['superada_por_validada']))
                ?: (strtotime($b['promocionada_en']) <=> strtotime($a['promocionada_en']));
        });

        // Agrupadas por pieza: las versiones de una misma variante juntas, la
        // más nueva arriba. Se valida una (normalmente la última) y las demás
        // se descartan de paso. Los grupos heredan el orden de arriba (el de
        // su primera fila), y van a "impresas" si tienen alguna impresa.
        $grupos = [];
        foreach ($filas as $f) {
            $vid = $f['variante_id'];
            $grupos[$vid] ??= [
                'variante_id' => $vid,
                'familia'     => $f['familia'],
                'variante'    => $f['variante'],
                'tareas'      => $f['tareas'],
                'advertencia' => $f['advertencia'],
                'render'      => null,
                'estado'      => 'borrador',
                'versiones'   => [],
            ];
            $grupos[$vid]['versiones'][] = $f;
            if ($f['estado'] === 'impresa') {
                $grupos[$vid]['estado'] = 'impresa';
            }
        }
        foreach ($grupos as &$g) {
            usort($g['versiones'], static fn($a, $b) => $b['numero'] <=> $a['numero']);
            $g['render'] = $g['versiones'][0]['render'];
        }
        unset($g);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_revisar_nueva', $nueva === '1');
        }

        return view(session('piezas_revisar_nueva') !== false ? 'piezas/revisar_nueva' : 'piezas/revisar', [
            'filas'  => $filas,
            'grupos' => array_values($grupos),
            // variante_id => número de su versión validada. La vista lo lleva
            // a JS para volver a pintar el aviso de "ya hay una validada por
            // encima" en las filas hermanas cuando se valida una sin recargar.
            'validadasPorVariante' => $validadaPorVariante,
            // Borradores que se quedaron atrás antes de que promocionar los
            // descartara solo: el botón "Descartar atrasados" los barre con
            // el mismo criterio. Las etiquetas van en el confirm().
            'atrasados' => array_map(
                fn(array $b) => sprintf(
                    '%s / %s v%03d (→ v%03d)',
                    $familias[(int) $variantes[(int) $b['variante_id']]['familia_id']]['nombre'] ?? '?',
                    $variantes[(int) $b['variante_id']]['nombre'] ?? '?',
                    (int) $b['numero'],
                    (int) $b['ultima']
                ),
                $this->servicio->borradoresAtrasados()
            ),
        ]);
    }

    /**
     * Descarta de golpe los borradores atrasados de todas las piezas, con el
     * criterio de promocionar (PiezaService::borradoresAtrasados).
     */
    public function descartarBorradoresAtrasados()
    {
        return $this->ejecutar(
            fn() => $this->servicio->descartarBorradoresAtrasados(),
            fn() => site_url('piezas/revisar'),
            fn(int $n) => $n === 0
                ? 'No quedaba ningún borrador atrasado.'
                : sprintf('%d borrador(es) atrasado(s) descartado(s) como "superada en edición".', $n)
        );
    }

    /**
     * Galería: solo las piezas con versión validada — es la vista de "qué
     * tengo listo para imprimir", no el catálogo de trabajo en curso (para
     * eso está el índice). Miniatura: el render más reciente de la versión
     * validada y, si no hay, la referencia más reciente de la familia.
     */
    public function galeria()
    {
        $piezas = [];
        $stockPorSku = (new \App\Services\SterclicksClient())->stockPorSku();

        // Las piezas en la papelera no cuentan como "listas para imprimir",
        // aunque conserven una versión validada: siguen existiendo hasta que
        // se purguen, pero ya no aparecen en ningún sitio de cara al usuario.
        $activas = $this->familiaModel->where('borrado_en', null)->findAll();

        $nombresFamilia    = array_column($activas, 'nombre', 'id');
        $categoriaDeFamilia = array_column($activas, 'categoria_id', 'id');
        $activas            = array_column($activas, 'id');

        // Cuántas variantes tiene cada pieza: el nombre de la variante solo
        // se muestra si hay más de una (spec fase 12 — con una sola, que
        // siempre se llama "base", el nombre no dice nada). La tarjeta debe
        // leerse como la pieza, no como una variante suelta sin dueño.
        $conteoVariantes = [];
        foreach ($this->varianteModel->whereIn('familia_id', $activas)->where('borrado_en', null)->where('congelado_en', null)->select('familia_id')->findAll() as $v) {
            $fid = (int) $v['familia_id'];
            $conteoVariantes[$fid] = ($conteoVariantes[$fid] ?? 0) + 1;
        }

        // Las congeladas (la nevera) tampoco cuentan como "listas para
        // imprimir": es justo el sitio del que se las quiere sacar de en medio.
        foreach ($this->varianteModel->whereIn('familia_id', $activas)->where('borrado_en', null)->where('congelado_en', null)->findAll() as $variante) {
            // Validada si la hay; si no, la más reciente que siga siendo
            // "para imprimir" (borrador) o "impresa, pendiente de juzgar" —
            // este apartado es para meter STL en placas, y esas dos ya
            // pueden tener uno adjunto aunque el resultado físico no esté
            // juzgado. Ni "descartada" ni "superada" cuentan: de esas ya se
            // sabe que no sirven.
            $version = $this->versionParaImprimir((int) $variante['id']);

            if (!$version) {
                continue;
            }

            $fotos = $this->fotosDe($version, $variante);

            $familiaId = (int) $variante['familia_id'];

            $piezas[] = [
                'variante'        => $variante,
                'familiaNombre'   => $nombresFamilia[$familiaId] ?? '?',
                'variosVariantes' => ($conteoVariantes[$familiaId] ?? 0) > 1,
                // La versión que se ofrece para la placa: validada si la
                // hay, si no la más reciente "para imprimir"/"sin validar".
                'version'         => $version,
                // Cuántos trozos hay que imprimir (fase 21): la galería solo
                // necesita saber si hay alguno y cuántos, no cuáles. Solo los
                // que ya tienen fichero — un trozo apuntado solo con medidas
                // (fase 55) todavía no se puede imprimir.
                'stls'            => count($this->servicio->stlsConFicheroDe((int) $version['id'])),
                'miniatura'       => $fotos['miniatura'],
                // La misma foto en grande, para el ojo que la abre aparte.
                'foto'            => $fotos['vista'],
                // Mismo campo que espera agruparPorCategoria() para las
                // filas del índice: se reutiliza tal cual, sin duplicar la
                // lógica de reparto por categoría (spec 11.1).
                'categoria_id'    => $categoriaDeFamilia[$familiaId] ?? null,
                'stock'           => $variante['sku'] ? ($stockPorSku[$variante['sku']] ?? null) : null,
            ];
        }

        // Se ordena por pieza, no por variante: es lo que ahora encabeza la
        // tarjeta, y es lo que se busca de un vistazo en una parrilla.
        usort($piezas, fn($a, $b) => [$a['familiaNombre'], $a['variante']['nombre']] <=> [$b['familiaNombre'], $b['variante']['nombre']]);

        // Por variante, para que su tarjeta ofrezca "actualizar" en vez de
        // "añadir": la versión vieja está en la placa, la que enseña la
        // tarjeta (la nueva) no. variante_id => id de la versión vieja.
        $desfasadas = [];
        foreach ($this->carritoDesfasadas() as $viejaId => $nueva) {
            $desfasadas[(int) $nueva['variante_id']] = $viejaId;
        }

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_galeria_nueva', $nueva === '1');
        }

        return view(session('piezas_galeria_nueva') !== false ? 'piezas/galeria_nueva' : 'piezas/galeria', [
            // Filas de una variante suelta (no piezas con `variantes` dentro)
            // y ya ordenadas alfabéticamente: sin el reordenado por madurez,
            // que es cosa del índice.
            'grupos'  => $this->agruparPorCategoria($piezas, false),
            'carrito' => $this->carritoActual(),
            'desfasadas' => $desfasadas,
        ]);
    }

    /**
     * Foto representativa de una versión concreta: su propio render, y nada
     * más. Si la versión no tiene render subido —o ni siquiera hay versión
     * promocionada— la pieza se queda sin miniatura a propósito.
     *
     * Antes esto caía en cascada a un render suelto de la variante y, en
     * último recurso, a una foto de referencia del original. Pero esas dos
     * fuentes son material de trabajo (medidas de calibre, ángulos y
     * fotogramas de progreso del original), no el retrato de la pieza:
     * coladas en el índice y la galería enseñaban una imagen que no es la
     * pieza. La columna "Sin imagen" del índice sirve justo para encontrar
     * las que se han quedado sin render y ponerles uno de verdad.
     *
     * Devuelve las dos medidas de la misma foto en una sola pasada: la
     * miniatura para la cuadrícula y la vista para abrirla en grande.
     *
     * @return array{miniatura: ?string, vista: ?string}
     */
    private function fotosDe(?array $version, array $variante): array
    {
        $render = $version === null ? null : $this->renderModel
            ->where('version_id', $version['id'])->orderBy('subida_en', 'DESC')->first();

        if (!$render) {
            return ['miniatura' => null, 'vista' => null];
        }

        return [
            'miniatura' => imagen_pieza($render, 'render', PiezaImagenesPublicas::MINIATURA),
            'vista'     => imagen_pieza($render, 'render', PiezaImagenesPublicas::VISTA),
        ];
    }

    /**
     * La galería llama a estos tres por fetch() para no perder el filtro
     * en el que está trabajando (estado/STL, fase 29) con una recarga
     * completa — de ahí la rama AJAX en los tres. `variante.php` sigue
     * usando el formulario normal de toda la vida, que no tiene ese problema.
     */
    public function carritoAgregar(int $versionId)
    {
        // Una pieza sin STL todavía SÍ se puede meter en la placa: el flujo
        // es montar la placa aquí y generar los STL en local después, con
        // otra herramienta.
        $version = $this->versionModel->find($versionId);
        if (!$version) {
            $mensaje = 'Esa versión ya no existe.';
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje]);
            }

            return redirect()->back()->with('error', $mensaje);
        }

        $carrito = $this->carritoActual();
        if (!in_array($versionId, $carrito, true)) {
            $carrito[] = $versionId;
            $this->carritoGuardar($carrito);
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'enCarrito' => true, 'total' => count($this->carritoActual())]);
        }

        return redirect()->back()->with('success', 'Añadida a la placa.');
    }

    public function carritoQuitar(int $versionId)
    {
        $this->carritoGuardar(array_values(array_diff($this->carritoActual(), [$versionId])));

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'enCarrito' => false, 'total' => count($this->carritoActual())]);
        }

        return redirect()->back()->with('success', 'Quitada de la placa.');
    }

    public function carritoVaciar()
    {
        $this->carritoGuardar([]);
        // Vaciar es empezar de cero: lo que se monte a partir de ahora ya no
        // repite ninguna placa vieja ni sigue enlazado a un pedido anterior.
        session()->remove(self::SESION_CARRITO_ORIGEN);
        session()->remove(self::SESION_CARRITO_PEDIDOS_ORIGEN);

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'total' => 0]);
        }

        return redirect()->to(site_url('piezas/galeria'))->with('success', 'Placa vaciada.');
    }

    /**
     * Piezas de la placa actual que tienen una versión para imprimir más
     * nueva que la que se metió (se arregló tras verla fallar en el
     * laminador y se promocionó otra).
     *
     * @return array<int, array> id de la versión en la placa => versión nueva
     */
    private function carritoDesfasadas(): array
    {
        $carrito = $this->carritoActual();
        if ($carrito === []) {
            return [];
        }

        $nuevas = [];
        foreach ($this->versionModel->whereIn('id', $carrito)->findAll() as $version) {
            if ($nueva = $this->versionMasNuevaQue($version)) {
                $nuevas[(int) $version['id']] = $nueva;
            }
        }

        return $nuevas;
    }

    /** @param array<int, int> $cambios id viejo => id nuevo */
    private function carritoSustituir(array $cambios): void
    {
        $this->carritoGuardar(array_map(static fn(int $id) => $cambios[$id] ?? $id, $this->carritoActual()));
    }

    /** Cambia una pieza de la placa actual a su última versión para imprimir. */
    public function carritoActualizar(int $versionId)
    {
        $nueva = $this->carritoDesfasadas()[$versionId] ?? null;
        if ($nueva) {
            $this->carritoSustituir([$versionId => (int) $nueva['id']]);
        }

        // La ficha de la pieza lo llama con un formulario normal.
        if (!$this->request->isAJAX()) {
            return redirect()->back()->with('success', 'Actualizada en la placa a la última versión.');
        }

        return $this->response->setJSON([
            'ok'      => true,
            'nuevaId' => $nueva ? (int) $nueva['id'] : $versionId,
            'total'   => count($this->carritoActual()),
        ]);
    }

    /** Lo mismo que carritoActualizar(), con todas las piezas de la placa actual. */
    public function carritoActualizarTodas()
    {
        $cambios = array_map(static fn(array $v) => (int) $v['id'], $this->carritoDesfasadas());
        $this->carritoSustituir($cambios);

        return $this->response->setJSON([
            'ok'      => true,
            'cambios' => $cambios,
            'total'   => count($this->carritoActual()),
        ]);
    }

    /**
     * Crea la placa desde el carrito con el nombre que se le dé en el modal
     * (fase 57): antes esto empaquetaba los STL en un .zip para el
     * laminador, pero los STL se generan aparte (en local, con otra
     * herramienta), así que ya no hay ningún fichero que bajar aquí — solo
     * registra la placa en el histórico, con bitácora.
     */
    public function carritoCrearPlaca()
    {
        $carrito = $this->carritoActual();
        if (empty($carrito)) {
            return redirect()->to(site_url('piezas/galeria'))->with('error', 'La placa está vacía.');
        }

        $placa = $this->registrarPlacaDesdeCarrito($carrito, $this->request->getPost('nombre'));

        return redirect()->to(site_url('piezas/galeria'))
            ->with('success', 'Creada como "' . $placa['nombre'] . '". La puedes ver en Placas.');
    }

    /**
     * El comando de stl.py que baja los STL de lo que lleva el carrito sin
     * crear ninguna placa (`stl s`): lo copia al portapapeles el botón
     * "Solo STL". Se pide al servidor y no se monta en el navegador porque
     * el carrito vive en la sesión — puede llevar versiones que la galería
     * no pinta (filtradas, o ya no validadas).
     */
    public function carritoComandoStl()
    {
        $carrito = $this->carritoActual();

        return $this->response->setJSON([
            'ok'      => $carrito !== [],
            'comando' => $carrito === [] ? '' : 'stl s ' . implode(' ', $carrito),
            'total'   => count($carrito),
        ]);
    }

    /**
     * Queda registrada sola, con fecha y qué llevaba (fase 36): así hay
     * histórico sin depender de acordarse de guardar nada, y desde
     * /piezas/placas se puede volver a cargar la misma combinación o borrar
     * la entrada si solo era una prueba. El nombre es un punto de partida
     * editable, no definitivo: si no llega ninguno (el usuario no lo
     * escribió, o la acción no lo pregunta) se usa la fecha, que al menos
     * sitúa la tanda en el tiempo.
     *
     * `descargada_en` ya no se fija aquí (fase 57): distinguía "ya tienes el
     * zip" de "solo una idea apuntada", pero con los STL generándose fuera
     * de la web esa distinción dejó de significar nada real — ver la fusión
     * de los cajones Guardada/Lista en placas().
     */
    /**
     * El nombre de una placa empieza siempre por su id ("#48 Brazos, torso"),
     * para encontrarla y citarla sin ambigüedad. Si ya traía un "#N" delante
     * (lo escribió a mano, o viene de la placa de la que se reparte) se
     * sustituye por el bueno en vez de acumular dos.
     */
    private function nombreDePlaca(int $id, string $nombre): string
    {
        $nombre = trim(preg_replace('/^#\d+\s*/', '', trim($nombre)));

        return mb_substr('#' . $id . ($nombre === '' ? '' : ' ' . $nombre), 0, 150);
    }

    private function registrarPlacaDesdeCarrito(array $carrito, ?string $nombre = null): array
    {
        $nombre = trim((string) $nombre);
        if ($nombre === '') {
            $nombre = 'Placa ' . date('d/m/Y H:i');
        }
        // Mismo tope que la columna y que el formulario de renombrar.
        $nombre = mb_substr($nombre, 0, 150);

        $datos = ['nombre' => $nombre, 'descargada_en' => null]
            + $this->herenciaDeLaPlacaAnterior();

        $pedidoIds = (array) session(self::SESION_CARRITO_PEDIDOS_ORIGEN);
        session()->remove(self::SESION_CARRITO_PEDIDOS_ORIGEN);

        $placaId = $this->placaModel->insert($datos, true);
        if ($placaId) {
            $this->placaModel->update($placaId, ['nombre' => $this->nombreDePlaca((int) $placaId, $nombre)]);
            (new \App\Models\PiezaPlacaPedidoModel())->enlazar((int) $placaId, $pedidoIds);
            foreach ($carrito as $versionId) {
                $this->placaVersionModel->insert(['placa_id' => $placaId, 'version_id' => $versionId]);
            }
            $this->heredarPreguntasPendientes((int) $placaId);
        }

        return $this->placaModel->find($placaId) ?? ['id' => $placaId, 'nombre' => '?'];
    }

    /**
     * Lo que una placa nueva puede dar por sabido antes de que nadie escriba
     * nada (fase 39): la exposición, la resina y la temperatura salen de la
     * placa que se está repitiendo si la hay, y si no de la última — casi
     * nunca cambian de una tanda a la siguiente, y cuando cambian es justo
     * el dato que uno va a corregir a mano de todas formas.
     *
     * Son valores de partida, no un registro de lo que pasó: se sobreescriben
     * en cuanto se toca la bitácora.
     */
    private function herenciaDeLaPlacaAnterior(bool $delCarrito = true): array
    {
        $ultima = $this->placaModel->orderBy('creado_en', 'DESC')->orderBy('id', 'DESC')->first();
        if (!$ultima) {
            return [];
        }

        $origenId = $delCarrito ? (int) session(self::SESION_CARRITO_ORIGEN) : 0;
        $modelo = $origenId ? ($this->placaModel->find($origenId) ?? $ultima) : $ultima;

        return array_filter([
            'origen_placa_id' => $origenId ?: null,
            'exposicion'      => $modelo['exposicion'],
            'resina'          => $modelo['resina'],
            'resina_id'       => $modelo['resina_id'],
            'temperatura'     => $modelo['temperatura'],
        ] + PiezaReceta::de($modelo), static fn($v) => $v !== null);
    }

    /**
     * Las preguntas que quedaron sin responder en la placa que se repite se
     * copian a la nueva, en blanco. Si algo se preguntó y la impresión no
     * llegó a contestarlo, la razón para volver a imprimir suele ser
     * exactamente esa — y tenerla ya escrita evita que se pierda.
     */
    private function heredarPreguntasPendientes(int $placaId): void
    {
        $origenId = (int) session(self::SESION_CARRITO_ORIGEN);
        if (!$origenId) {
            return;
        }
        session()->remove(self::SESION_CARRITO_ORIGEN);

        $this->copiarPreguntasPendientes($origenId, $placaId);
    }

    private function copiarPreguntasPendientes(int $origenId, int $placaId): void
    {
        $orden = 0;
        foreach ($this->placaPruebaModel->where('placa_id', $origenId)->orderBy('orden')->orderBy('id')->findAll() as $prueba) {
            if (trim((string) $prueba['respuesta']) !== '') {
                continue;
            }

            $this->placaPruebaModel->insert([
                'placa_id'  => $placaId,
                'pregunta'  => $prueba['pregunta'],
                'respuesta' => null,
                'orden'     => $orden++,
            ]);
        }
    }

    // ---- Historial de placas ---------------------------------------------

    /**
     * Cada fila con sus piezas resueltas (nombre, estado, si el STL sigue
     * disponible) para poder decidir de un vistazo si merece la pena
     * "cargar en la placa actual".
     */
    public function ayuda()
    {
        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_ayuda_nueva', $nueva === '1');
        }
        return view(session('piezas_ayuda_nueva') !== false ? 'piezas/ayuda_nueva' : 'piezas/ayuda');
    }

    /** Guía del stock: de la impresora a las cajas, los huecos y los albaranes, situación por situación. */
    public function ayudaStock()
    {
        return view('piezas/ayuda_stock');
    }

    /** Cómo se hace una placa, de elegir las piezas al inventario. */
    public function ayudaPlaca()
    {
        return view('piezas/ayuda_placa');
    }

    public function ayudaBot()
    {
        return view('piezas/ayuda_bot');
    }

    public function placas()
    {
        $placas = $this->placaModel->orderBy('creado_en', 'DESC')->findAll();

        // Pruebas y enlaces de todas las placas de una vez: son dos consultas
        // para el histórico entero en vez de dos por tarjeta.
        $pruebasPorPlaca = [];
        foreach ($this->placaPruebaModel->findAll() as $prueba) {
            $pruebasPorPlaca[(int) $prueba['placa_id']][] = $prueba;
        }
        $enlacesPorPlaca = [];
        foreach ($this->placaEnlaceModel->findAll() as $enlace) {
            $enlacesPorPlaca[(int) $enlace['placa_id']] = ($enlacesPorPlaca[(int) $enlace['placa_id']] ?? 0) + 1;
        }

        // Nombre de la placa de origen, para las que vienen de "Repartir en
        // otra placa" o de "Cargar en la placa actual" — una consulta para
        // el histórico entero, no una por tarjeta.
        $origenIds = array_values(array_unique(array_filter(array_column($placas, 'origen_placa_id'))));
        $origenNombres = [];
        if ($origenIds !== []) {
            foreach ($this->placaModel->select('id, nombre')->whereIn('id', $origenIds)->findAll() as $o) {
                $origenNombres[(int) $o['id']] = $o['nombre'];
            }
        }

        $piezas = [];
        $resumenes = [];
        // Dos cajones, en el mismo orden en que avanza una placa por la vida
        // real: por imprimir (todavía no se ha montado) -> impresa (ya se
        // montó, con o sin veredicto). Antes "guardada" y "lista para
        // imprimir" eran cajones distintos según si ya se había bajado el
        // zip (descargada_en); con los STL generándose fuera de la web esa
        // distinción ya no significaba nada real, así que se fusionaron
        // (fase 56).
        $porImprimir = [];
        $impresas    = [];
        $cuadrosPorPlaca    = [];
        foreach ($placas as $placa) {
            $idPlaca = (int) $placa['id'];
            // Una versión purgada (variante borrada hace 30+ días, invariante
            // 6) se cae sola de la lista: el FK en cascada ya se habrá llevado
            // su fila, pero piezasDeLaPlaca() lo comprueba igual.
            $piezas[$idPlaca] = $this->piezasDeLaPlaca($idPlaca);
            $resumenes[$idPlaca] = $this->resumenConDatos(
                $placa,
                $pruebasPorPlaca[$idPlaca] ?? [],
                $enlacesPorPlaca[$idPlaca] ?? 0
            );

            // Cuánto ocupa lo que YA lleva esta placa concreta (no un
            // reparto hipotético): para no perder de vista, sobre todo en
            // una placa nacida de un reparto, cuánto le queda por llenar.
            $itemsInfo = $this->itemsParaEmpaquetar($piezas[$idPlaca]);
            $areaUsada = 0.0;
            foreach ($itemsInfo['items'] as $item) {
                $areaUsada += $item['ancho'] * $item['fondo'];
            }
            $areaPlaca = PiezaEmpaquetadoService::PLACA_ANCHO_MM * PiezaEmpaquetadoService::PLACA_FONDO_MM;
            $cuadrosPorPlaca[$idPlaca] = [
                'porcentajeUsado' => $areaPlaca > 0 ? min(100, $areaUsada / $areaPlaca * 100) : 0,
                'sinMedir'        => $itemsInfo['sinMedir'],
            ];

            if ($placa['impresa_en']) {
                $impresas[] = $placa;
            } else {
                $porImprimir[] = $placa;
            }
        }

        // Familias de reparto: qué placas nacieron de dividir cuál, para
        // poder mostrar en cada una un vínculo con sus hermanas ("de la
        // misma placa dividida") en vez de solo la flecha unidireccional
        // hacia el origen que ya se veía antes. La raíz de una placa es ella
        // misma si no viene de un reparto, o si no, la raíz de su origen.
        $porId = [];
        foreach ($placas as $p) {
            $porId[(int) $p['id']] = $p;
        }
        $raizCache = [];
        $raizDe = function (int $id) use (&$raizDe, &$raizCache, $porId): int {
            if (isset($raizCache[$id])) {
                return $raizCache[$id];
            }
            $p = $porId[$id] ?? null;
            if (!$p || !$p['es_reparto'] || !$p['origen_placa_id'] || !isset($porId[(int) $p['origen_placa_id']])) {
                return $raizCache[$id] = $id;
            }

            return $raizCache[$id] = $raizDe((int) $p['origen_placa_id']);
        };

        $miembrosPorRaiz = [];
        foreach ($placas as $p) {
            $idPlaca = (int) $p['id'];
            $miembrosPorRaiz[$raizDe($idPlaca)][] = $idPlaca;
        }

        $gruposReparto = [];
        $nombresPlacas = [];
        foreach ($placas as $p) {
            $idPlaca = (int) $p['id'];
            $nombresPlacas[$idPlaca] = $p['nombre'];
            $hermanas = array_values(array_diff($miembrosPorRaiz[$raizDe($idPlaca)] ?? [], [$idPlaca]));
            if ($hermanas !== []) {
                $gruposReparto[$idPlaca] = ['raiz' => $raizDe($idPlaca), 'hermanas' => $hermanas];
            }
        }

        // Las impresas se ordenan y agrupan por cuándo se montaron de
        // verdad, no por cuándo se bajó el zip: es la fecha que responde
        // "qué hice y cuándo", el resto de la fila ya viene en orden de
        // creado_en por el orderBy de arriba.
        usort($impresas, static fn($a, $b) => strcmp((string) $b['impresa_en'], (string) $a['impresa_en']));

        // Cuántas placas se llevan desde siempre: el mayor id visto, no el
        // recuento actual, para que borrar una del histórico no baje la cuenta.
        $totalPlacasSiempre = max(
            count($placas),
            (int) ($this->placaModel->selectMax('id', 'maxId')->first()['maxId'] ?? 0)
        );

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_placas_nueva', $nueva === '1');
        }

        return view(session('piezas_placas_nueva') !== false ? 'piezas/placas_nueva' : 'piezas/placas', [
            'piezas'             => $piezas,
            'resumenes'          => $resumenes,
            'origenNombres'      => $origenNombres,
            'pedidosPorPlaca'    => (new \App\Models\PiezaPlacaPedidoModel())->porPlaca(),
            'cuadrosPorPlaca'    => $cuadrosPorPlaca,
            'gruposReparto'      => $gruposReparto,
            'nombresPlacas'      => $nombresPlacas,
            'bloques'       => [
                'porImprimir' => ['titulo' => 'Por imprimir', 'grupos' => $this->agruparPorPeriodo($porImprimir, 'creado_en')],
                'impresa'     => ['titulo' => 'Impresas', 'grupos' => $this->agruparPorPeriodo($impresas, 'impresa_en')],
            ],
            'hayPlacas' => $placas !== [],
            'totalPlacasSiempre' => $totalPlacasSiempre,
        ]);
    }

    /**
     * Reparte una lista de placas (ya ordenadas por la fecha que toque) en
     * grupos "Hoy / Ayer / Esta semana / Semana pasada / Este mes / <Mes
     * Año>" — el vistazo de actividad que se ve en cualquier app de tareas.
     * No hace falta ordenar los grupos aparte: como la lista de entrada ya
     * viene de más reciente a más antigua, cada etiqueta aparece por primera
     * vez en el orden correcto y los arrays asociativos de PHP conservan el
     * orden de inserción.
     *
     * @return array<string, list<array>> etiqueta => placas de ese grupo
     */
    private function agruparPorPeriodo(array $placas, string $campoFecha): array
    {
        $hoy = new \DateTimeImmutable('today');

        $grupos = [];
        foreach ($placas as $placa) {
            $fechaTexto = $placa[$campoFecha] ?? $placa['creado_en'];
            if (!$fechaTexto) {
                continue;
            }

            $grupos[$this->etiquetaPeriodo(new \DateTimeImmutable($fechaTexto), $hoy)][] = $placa;
        }

        return $grupos;
    }

    /** A qué "cajón" temporal pertenece una fecha, visto desde hoy. */
    private function etiquetaPeriodo(\DateTimeImmutable $fecha, \DateTimeImmutable $hoy): string
    {
        $fecha = $fecha->setTime(0, 0);

        if ($fecha == $hoy) {
            return 'Hoy';
        }
        if ($fecha == $hoy->modify('-1 day')) {
            return 'Ayer';
        }

        $lunesEstaSemana = $hoy->modify('monday this week');
        if ($fecha >= $lunesEstaSemana) {
            return 'Esta semana';
        }

        $lunesSemanaPasada = $lunesEstaSemana->modify('-7 days');
        if ($fecha >= $lunesSemanaPasada) {
            return 'Semana pasada';
        }

        $inicioMes = $hoy->modify('first day of this month');
        if ($fecha >= $inicioMes) {
            return 'Este mes';
        }

        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
            'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $etiqueta = ucfirst($meses[(int) $fecha->format('n') - 1]);
        if ($fecha->format('Y') !== $hoy->format('Y')) {
            $etiqueta .= ' ' . $fecha->format('Y');
        }

        return $etiqueta;
    }

    /**
     * Sustituye la placa actual por esta — no la suma —, para no acabar con
     * piezas mezcladas de dos combinaciones distintas sin darse cuenta.
     */
    public function placaCargar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $versionIds = array_column($this->placaVersionModel->where('placa_id', $id)->findAll(), 'version_id');
        $this->carritoGuardar(array_map('intval', $versionIds));
        // Se recuerda de dónde viene: cuando esta tanda se registre como
        // placa nueva heredará de aquí los ajustes y las preguntas que se
        // quedaron sin responder, que es la razón habitual de repetirla.
        session()->set(self::SESION_CARRITO_ORIGEN, $id);
        // Repetir una placa entera es un ciclo aparte del de un pedido: si
        // había alguno pendiente de antes, ya no aplica a esta tanda.
        session()->remove(self::SESION_CARRITO_PEDIDOS_ORIGEN);

        $aviso = 'Cargada en la placa actual: "' . $placa['nombre'] . '".';
        if (trim((string) $placa['conclusiones']) !== '') {
            $aviso .= ' Sus conclusiones: ' . mb_substr(trim($placa['conclusiones']), 0, 300);
        }

        return redirect()->to(site_url('piezas/galeria'))->with('success', $aviso);
    }

    /**
     * Vuelca en la placa actual las piezas de un pedido de sterclicks: por
     * cada línea con variante viva busca la versión que se ofrece para
     * imprimir (validada; si no, la más reciente en borrador/impresa —
     * misma cascada que galeria()) y la añade, tenga STL o no: el flujo es
     * montar la placa y generar los STL que falten en local después. Se
     * cuentan aparte las que van sin STL para avisar. Se SUMA a lo que ya
     * hubiera en la placa (lo elegido en galería, otros pedidos): una tanda
     * suele juntar piezas de varios sitios. Al contrario que placaCargar(),
     * que repite una placa tal cual y por eso sí sustituye.
     */
    public function pedidoCargarACarrito(int $pedidoId)
    {
        $pedido = (new \App\Models\PiezaPedidoModel())->find($pedidoId);
        if (!$pedido) {
            return redirect()->to(site_url('piezas/pedidos'))->with('error', 'Ese pedido ya no existe.');
        }

        $aviso = $this->cargarPedidosEnCarrito([$pedidoId], false);
        if ($aviso === null) {
            return redirect()->to(site_url('piezas/pedido/' . $pedidoId))
                ->with('error', 'Ninguna línea de este pedido tiene una versión para imprimir.');
        }

        return redirect()->to(site_url('piezas/galeria'))->with('success', $aviso);
    }

    /**
     * Lo mismo que pedidoCargarACarrito() pero con TODOS los pedidos de la
     * columna "Para impresión" de golpe, para no ir uno a uno. modo=faltan
     * se queda solo con las líneas a las que aún les faltan unidades
     * (cantidad_completada < cantidad); modo=todo, con todas.
     */
    public function pedidosParaImpresionACarrito()
    {
        $soloFaltan = $this->request->getPost('modo') === 'faltan';
        $pedidoIds = array_map('intval', array_column(
            (new \App\Models\PiezaPedidoModel())->select('id')->where('estado', 'para_impresion')->findAll(),
            'id'
        ));
        if ($pedidoIds === []) {
            return redirect()->to(site_url('piezas/pedidos'))->with('error', 'No hay pedidos en "Para impresión".');
        }

        $aviso = $this->cargarPedidosEnCarrito($pedidoIds, $soloFaltan);
        if ($aviso === null) {
            return redirect()->to(site_url('piezas/pedidos'))->with('error', $soloFaltan
                ? 'A ningún pedido de "Para impresión" le faltan piezas con versión para imprimir.'
                : 'Ninguna línea de los pedidos de "Para impresión" tiene una versión para imprimir.');
        }

        return redirect()->to(site_url('piezas/galeria'))->with('success', $aviso);
    }

    /**
     * Vuelca en la placa actual las piezas de unos pedidos: por cada línea
     * con variante viva busca la versión que se ofrece para imprimir
     * (versionParaImprimir) y la añade, tenga STL o no. Se SUMA a lo que ya
     * hubiera en la placa. Con $soloFaltan se saltan las líneas que ya
     * tienen todas sus unidades hechas, y los pedidos que no aporten nada
     * no se enlazan a la placa. Devuelve el aviso, o null si no se añadió
     * ninguna versión (ni nueva ni ya presente).
     */
    private function cargarPedidosEnCarrito(array $pedidoIds, bool $soloFaltan): ?string
    {
        $lineaModel = new \App\Models\PiezaPedidoLineaModel();

        $versionIds = [];
        $pedidosUsados = [];
        $sinVersion = 0;
        $sinStl     = 0;
        foreach ($pedidoIds as $pedidoId) {
            foreach ($lineaModel->where('pedido_id', $pedidoId)->findAll() as $linea) {
                if ($soloFaltan && (int) $linea['cantidad_completada'] >= (int) $linea['cantidad']) {
                    continue;
                }
                $version = $linea['variante_id'] ? $this->versionParaImprimir((int) $linea['variante_id']) : null;
                if (!$version) {
                    $sinVersion++;
                    continue;
                }
                if (!in_array((int) $version['id'], $versionIds, true)
                    && $this->servicio->stlsConFicheroDe((int) $version['id']) === []) {
                    $sinStl++;
                }
                $versionIds[] = (int) $version['id'];
                $pedidosUsados[] = (int) $pedidoId;
            }
        }

        if ($versionIds === []) {
            return null;
        }
        $versionIds = array_values(array_unique($versionIds));

        $carrito = $this->carritoActual();
        $pedidos = (array) session(self::SESION_CARRITO_PEDIDOS_ORIGEN);
        if ($carrito === []) {
            // Placa vacía (aunque no se pulsara "Vaciar", p. ej. quitando una
            // a una): lo que quedara apuntado de antes ya no es de esta tanda.
            session()->remove(self::SESION_CARRITO_ORIGEN);
            $pedidos = [];
        }

        $nuevas = array_values(array_diff($versionIds, $carrito));
        $this->carritoGuardar(array_merge($carrito, $nuevas));
        // Igual que placaCargar() con SESION_CARRITO_ORIGEN: se recuerda de
        // qué pedidos sale esto para que la placa que se registre a
        // continuación quede enlazada a todos, sin ningún cálculo de cobertura.
        $pedidos = array_merge($pedidos, $pedidosUsados);
        session()->set(self::SESION_CARRITO_PEDIDOS_ORIGEN, array_values(array_unique(array_map('intval', $pedidos))));

        $yaEstaban = count($versionIds) - count($nuevas);
        $numPedidos = count(array_unique($pedidosUsados));
        $aviso = count($nuevas) . ' pieza(s) añadida(s) a la placa actual'
            . (count($pedidoIds) > 1 ? ' de ' . $numPedidos . ' pedido(s)' : '')
            . ($yaEstaban > 0 ? ' (' . $yaEstaban . ' ya estaban)' : '')
            . '. Ahora lleva ' . (count($carrito) + count($nuevas)) . '.';
        if ($sinStl > 0) {
            $aviso .= ' ' . $sinStl . ' sin STL todavía (genéralos en local).';
        }
        if ($sinVersion > 0) {
            $aviso .= ' ' . $sinVersion . ' línea(s) sin versión para imprimir.';
        }

        return $aviso;
    }

    /**
     * La versión que se ofrece para imprimir de una variante: la más
     * reciente que siga siendo imprimible. 'validada' es la buena
     * confirmada, pero si DESPUÉS se ha promocionado otra ('borrador' o
     * 'impresa'), esa es el modelo actual y es lo que se quiere imprimir —
     * antes se devolvía siempre la validada aunque hubiera una posterior.
     * 'descartada'/'superada' no cuentan: de esas ya se sabe que no sirven.
     * Misma cascada que usa galeria() para elegir la miniatura/STL de cada
     * tarjeta — aquí se reutiliza para que "cargar pedido en la placa" saque
     * exactamente la misma versión que el usuario ya ve ofrecida allí.
     */
    private function versionParaImprimir(int $varianteId): ?array
    {
        return $this->versionModel->where('variante_id', $varianteId)
            ->whereIn('estado', ['validada', 'borrador', 'impresa'])
            ->orderBy('numero', 'DESC')->first();
    }

    /**
     * La versión para imprimir de la misma variante, si es más nueva que
     * esta: lo que pasa cuando una pieza ya está en una placa, se ve en el
     * laminador que falla, se arregla y se promociona otra — la placa sigue
     * apuntando a la vieja. Null si ya es la última.
     */
    private function versionMasNuevaQue(array $version): ?array
    {
        $ultima = $this->versionParaImprimir((int) $version['variante_id']);

        return $ultima && (int) $ultima['numero'] > (int) $version['numero'] ? $ultima : null;
    }

    /**
     * La versión VIGENTE de una variante: aquella cuyos ficheros (.blend y
     * STL) son los que valen ahora mismo. Es la última promocionada que
     * sigue en juego — la de mayor `numero` que NO sea `superada`.
     *
     * Se diferencia de `versionParaImprimir` en que aquí SÍ cuenta una
     * `descartada` si es lo último que hay: mientras nadie promocione algo
     * por encima, sus ficheros siguen siendo el último estado consolidado
     * del modelo, y el índice debe reflejar en qué punto está la pieza, no
     * solo lo que está listo para mandar a la impresora. `superada` se
     * salta porque, por definición, ya tiene una `validada` más nueva
     * encima. Y a diferencia de "la validada si la hay", un `borrador`
     * posterior a la validada gana: es la iteración vigente.
     */
    private function versionVigente(int $varianteId): ?array
    {
        return $this->versionModel->where('variante_id', $varianteId)
            ->where('estado !=', 'superada')
            ->orderBy('numero', 'DESC')->first();
    }

    public function placaRenombrar(int $id)
    {
        return $this->ejecutar(
            fn() => $this->placaModel->update($id, ['nombre' => $this->nombreDePlaca($id, (string) $this->request->getPost('nombre'))])
                ? $this->placaModel->find($id)
                : throw new RuntimeException('No se pudo renombrar la placa: ' . implode(' ', $this->placaModel->errors())),
            fn() => site_url('piezas/placas'),
            fn($placa) => 'Renombrada a "' . $placa['nombre'] . '".'
        );
    }

    public function placaBorrar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        // Solo borra el registro del histórico — invariante 6 es para
        // ficheros; esto no destruye ningún STL ni versión, solo la
        // anotación de que un día se descargaron juntos.
        //
        // Las placas que decían repetir a esta se quedan sin antecedente en
        // vez de irse con ella: `origen_placa_id` no tiene clave ajena (CI4
        // no sabe añadirlas a una tabla ya creada), así que el SET NULL lo
        // hacemos aquí a mano.
        $this->placaModel->where('origen_placa_id', $id)->set(['origen_placa_id' => null])->update();

        // Las fotos de la plataforma sí son ficheros propios (a diferencia
        // del STL, que es de la versión): la fila se va con la placa por
        // cascada de FK, pero el fichero no se aparta solo.
        foreach ($this->placaImagenModel->where('placa_id', $id)->findAll() as $imagen) {
            if (!empty($imagen['ruta_imagen'])) {
                $this->almacen->aPapelera($imagen['ruta_imagen']);
            }
            $this->publicas->retirar($imagen['hash_imagen'] ?? null);
        }

        // Igual, pero con las capturas de cada pieza (piezas_placas_versiones
        // se va sola por cascada de FK; el fichero, no).
        foreach ($this->placaVersionModel->where('placa_id', $id)->findAll() as $filaVersion) {
            foreach ($this->placaVersionImagenModel->where('placa_version_id', $filaVersion['id'])->findAll() as $imagen) {
                if (!empty($imagen['ruta_imagen'])) {
                    $this->almacen->aPapelera($imagen['ruta_imagen']);
                }
                $this->publicas->retirar($imagen['hash_imagen'] ?? null);
            }
        }

        $quitadas = $placa['inventario_sincronizado_en'] !== null ? (new PiezaInventario())->desvincularPlaca($id) : 0;
        $this->placaModel->delete($id);

        return redirect()->to(site_url('piezas/placas'))->with('success', 'Placa "' . $placa['nombre'] . '" borrada del histórico.'
            . ($quitadas > 0 ? ' Sus piezas salen del inventario.' : ''));
    }

    /**
     * No cupo entera en la plataforma: mueve un subconjunto de sus piezas a
     * una placa nueva, enlazada a esta como origen (mismo `origen_placa_id`
     * que ya usa "Cargar en la placa actual", generalizado a un trozo en vez
     * de al total). Se mueven, no se copian, así entre las dos placas siguen
     * sumando exactamente lo que había antes. La nueva hereda el estado de
     * la original (descargada/guardada, pedido) y los ajustes de impresión:
     * es la misma tanda física partida en dos, no una tanda distinta.
     */
    /**
     * Reparte por CANTIDAD, no por fila entera: si de las 3 copias de una
     * pieza solo sobraban 2 según el cálculo, mover las 3 dejaría la placa
     * nueva con más cuadrículas de las que el reparto decía — justo el
     * error de cálculo que se cuela si "repartir" es un todo-o-nada. Cuando
     * se pide menos que el total de la fila, esta se parte en dos: la
     * original se queda con el resto y una fila nueva (mismo version_id,
     * mismas notas) nace ya en la placa nueva con la cantidad movida.
     */
    public function placaRepartir(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $cantidades = (array) $this->request->getPost('cantidades');
        $movidas = 0;
        $piezasMovidas = 0;
        $nuevaId = null;

        foreach ($cantidades as $filaId => $cantidad) {
            $cantidad = (int) $cantidad;
            if ($cantidad <= 0) {
                continue;
            }

            $fila = $this->placaVersionModel->where('placa_id', $id)->find((int) $filaId);
            if (!$fila) {
                continue; // ya no está en esta placa: no bloquea el resto del reparto
            }
            $cantidad = min($cantidad, (int) $fila['cantidad']);

            if ($nuevaId === null) {
                $nuevaId = $this->placaModel->insert([
                    'nombre'          => mb_substr($placa['nombre'] . ' (parte)', 0, 150),
                    'origen_placa_id' => $id,
                    'es_reparto'      => 1,
                    'descargada_en'   => $placa['descargada_en'],
                    'exposicion'      => $placa['exposicion'],
                    'resina'          => $placa['resina'],
                    'resina_id'       => $placa['resina_id'],
                    'temperatura'     => $placa['temperatura'],
                ] + PiezaReceta::de($placa), true);
                if ($nuevaId) {
                    $this->placaModel->update($nuevaId, ['nombre' => $this->nombreDePlaca((int) $nuevaId, $placa['nombre'] . ' (parte)')]);
                    $placaPedidos = new \App\Models\PiezaPlacaPedidoModel();
                    $placaPedidos->enlazar((int) $nuevaId, $placaPedidos->deLaPlaca($id));
                }
            }

            if ($cantidad >= (int) $fila['cantidad']) {
                $this->placaVersionModel->update((int) $fila['id'], ['placa_id' => $nuevaId]);
            } else {
                // Las fallidas se reparten también: la original se queda con
                // las que le quepan y el resto viaja. Si se quedaran todas en
                // la original, sus servibles bajarían a 0 y la nueva contaría
                // como buenas copias que fallaron (piezas de más en stock).
                $resto           = (int) $fila['cantidad'] - $cantidad;
                $fallidasOrigen  = min((int) $fila['fallidas'], $resto);
                $this->placaVersionModel->update((int) $fila['id'], ['cantidad' => $resto, 'fallidas' => $fallidasOrigen]);
                $this->placaVersionModel->insert([
                    'placa_id'   => $nuevaId,
                    'version_id' => $fila['version_id'],
                    'cantidad'   => $cantidad,
                    'fallidas'   => (int) $fila['fallidas'] - $fallidasOrigen,
                    'notas'      => $fila['notas'],
                ]);
            }

            $movidas++;
            $piezasMovidas += $cantidad;
        }

        if ($nuevaId === null) {
            return redirect()->back()->with('error', 'Elige al menos una pieza para repartir.');
        }

        if ($placa['inventario_sincronizado_en'] !== null) {
            $filasNuevas = array_column($this->placaVersionModel->where('placa_id', $nuevaId)->findAll(), 'id');
            (new \App\Models\PiezaStockMovimientoModel())->whereIn('placa_version_id', $filasNuevas)->set('placa_id', $nuevaId)->update();
            $inventario = new PiezaInventario();
            $caja = $inventario->cajaDePlaca($id);   // antes de sincronizar: la parte va a la misma caja que la original
            $inventario->sincronizarPlaca($id, $caja);
            $inventario->sincronizarPlaca((int) $nuevaId, $caja);
        }

        $nueva = $this->placaModel->find($nuevaId);

        return redirect()->to(site_url('piezas/placas'))
            ->with('success', $piezasMovidas . ' pieza(s) (' . $movidas . ' referencia(s)) repartidas en "' . $nueva['nombre'] . '".');
    }

    /**
     * "Duplicar placa": registra al momento una placa nueva con lo mismo que
     * llevaba esta — mismas versiones, cantidades y notas por pieza — para
     * volver a imprimirla sin montarla desde cero (lo normal tras un fallo)
     * y abre su bitácora, donde se quitan, añaden o actualizan las piezas
     * que haga falta. A diferencia de "Cargar" no pasa por el carrito.
     *
     * Hereda lo mismo que una placa repetida desde el carrito (ajustes de
     * impresión, preguntas sin responder, origen_placa_id → esta) más los
     * pedidos de los que salió y la estimación del laminador. Lo que es de
     * AQUELLA impresión se queda fuera: fecha, pesos, tiempos reales,
     * veredicto, fallidas, fotos, enlaces, envío e inventario — la copia
     * empieza sin imprimir.
     */
    public function placaDuplicar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $filas = $this->placaVersionModel->where('placa_id', $id)->orderBy('id')->findAll();
        if ($filas === []) {
            return redirect()->back()->with('error', 'Esta placa no lleva piezas: no hay nada que duplicar.');
        }

        // "#48 Brazos" → "Brazos (repetida)"; sin acumular "(repetida)" si
        // se duplica una que ya era copia.
        $base = trim(preg_replace('/^#\d+\s*/', '', (string) $placa['nombre']));
        $base = trim(preg_replace('/\s*\(repetida\)$/u', '', $base)) . ' (repetida)';

        $db = \Config\Database::connect();
        $db->transStart();

        $nuevaId = (int) $this->placaModel->insert(array_filter([
            'nombre'            => mb_substr($base, 0, 150),
            'origen_placa_id'   => $id,
            'exposicion'        => $placa['exposicion'],
            'resina'            => $placa['resina'],
            'resina_id'         => $placa['resina_id'],
            'temperatura'       => $placa['temperatura'],
            'numero_capas'      => $placa['numero_capas'],
            'minutos_estimados' => $placa['minutos_estimados'],
            'resina_estimada'   => $placa['resina_estimada'],
        ] + PiezaReceta::de($placa), static fn($v) => $v !== null), true);

        if ($nuevaId) {
            $this->placaModel->update($nuevaId, ['nombre' => $this->nombreDePlaca($nuevaId, $base)]);
            $placaPedidos = new \App\Models\PiezaPlacaPedidoModel();
            $placaPedidos->enlazar($nuevaId, $placaPedidos->deLaPlaca($id));
            foreach ($filas as $fila) {
                $this->placaVersionModel->insert([
                    'placa_id'   => $nuevaId,
                    'version_id' => $fila['version_id'],
                    'cantidad'   => $fila['cantidad'],
                    'notas'      => $fila['notas'],
                ]);
            }
            $this->copiarPreguntasPendientes($id, $nuevaId);
        }

        $db->transComplete();
        if (!$nuevaId || !$db->transStatus()) {
            return redirect()->back()->with('error', 'No se pudo duplicar la placa.');
        }

        $nueva = $this->placaModel->find($nuevaId);

        return redirect()->to(site_url('piezas/placa/' . $nuevaId . '/bitacora/editar'))
            ->with('success', 'Duplicada como "' . $nueva['nombre'] . '" (' . count($filas) . ' referencia(s)). Quita, añade o actualiza aquí las piezas que cambien.');
    }

    /**
     * Deshace un "Repartir en otra placa": junta de vuelta las filas de esta
     * placa con las de la placa origen (sumando cantidad si ya había una
     * fila igual, o si no volviendo a colgar la fila de la origen tal cual)
     * y borra esta. Hace falta porque un reparto calculado a ojo puede
     * resultar mal — a veces no se nota hasta montar la placa de verdad — y
     * entonces hay que poder deshacerlo, no solo repartir hacia delante.
     */
    public function placaDeshacerReparto(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }
        if (!$placa['es_reparto'] || !$placa['origen_placa_id']) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esta placa no viene de un reparto.');
        }

        $origen = $this->placaModel->find((int) $placa['origen_placa_id']);
        if (!$origen) {
            return redirect()->to(site_url('piezas/placas'))
                ->with('error', 'La placa de origen ya no existe: no se puede deshacer el reparto.');
        }

        // Al juntarlas, todo pasa a contar como cuente la origen. Si una está
        // dada de alta y la otra no (o contada en el recuento), juntarlas
        // metería en el stock piezas que no se han dado de alta o que ya se
        // contaron a mano. Primero hay que igualarlas.
        $estado = static fn (array $p): string => $p['inventario_sincronizado_en'] !== null ? 'dada de alta en el inventario'
            : ($p['inventario_en_recuento'] !== null ? 'contada en el recuento' : 'sin dar de alta');
        if ($estado($placa) !== $estado($origen)) {
            return redirect()->to(site_url('piezas/placas'))->with('error',
                'No se puede deshacer el reparto: "' . $placa['nombre'] . '" está ' . $estado($placa)
                . ' y "' . $origen['nombre'] . '" está ' . $estado($origen)
                . '. Ponlas igual antes (dar de alta, quitar del inventario o marcar en el recuento) para no contar piezas de más ni de menos.');
        }

        foreach ($this->placaVersionModel->where('placa_id', $id)->findAll() as $fila) {
            $gemela = $this->placaVersionModel->where('placa_id', $origen['id'])
                ->where('version_id', $fila['version_id'])
                ->where('notas', $fila['notas'])
                ->first();

            if ($gemela) {
                $this->placaVersionModel->update((int) $gemela['id'], [
                    'cantidad' => (int) $gemela['cantidad'] + (int) $fila['cantidad'],
                    'fallidas' => (int) $gemela['fallidas'] + (int) $fila['fallidas'],
                ]);
                // Las capturas de la fila que desaparece se quedan con la
                // gemela en la que se fusiona, igual que las fotos/preguntas
                // de la placa entera unas líneas más abajo.
                $this->placaVersionImagenModel->where('placa_version_id', $fila['id'])
                    ->set(['placa_version_id' => $gemela['id']])->update();
                $this->placaVersionModel->delete((int) $fila['id']);
            } else {
                $this->placaVersionModel->update((int) $fila['id'], ['placa_id' => $origen['id']]);
            }
        }

        // Fotos, preguntas y enlaces propios de esta placa vuelven con ella:
        // deshacer el reparto es volver a como estaba, no perder lo anotado.
        $this->placaImagenModel->where('placa_id', $id)->set(['placa_id' => $origen['id']])->update();
        $this->placaPruebaModel->where('placa_id', $id)->set(['placa_id' => $origen['id']])->update();
        $this->placaEnlaceModel->where('placa_id', $id)->set(['placa_id' => $origen['id']])->update();

        // Si de esta placa había salido a su vez otro reparto, ese trozo pasa
        // a colgar directamente de la origen en vez de quedarse huérfano.
        $this->placaModel->where('origen_placa_id', $id)->set(['origen_placa_id' => $origen['id']])->update();

        $inventario = new PiezaInventario();
        $antes      = array_merge($inventario->variantesDePlaca($id), $inventario->variantesDePlaca((int) $origen['id']));
        (new \App\Models\PiezaStockMovimientoModel())->where('placa_id', $id)->set('placa_id', $origen['id'])->update();
        $inventario->resincronizarSiDadaDeAlta((int) $origen['id'], array_values(array_unique($antes)));

        $this->placaModel->delete($id);

        return redirect()->to(site_url('piezas/placas'))
            ->with('success', 'Reparto deshecho: vuelto a juntar con "' . $origen['nombre'] . '".');
    }

    // ---- Bitácora de una placa (fase 38) ---------------------------------

    public function bitacoraEditar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_bitacora_nueva', $nueva === '1');
        }

        return view(session('piezas_bitacora_nueva') !== false ? 'piezas/bitacora_nueva' : 'piezas/bitacora_editar', $this->datosDeLaBitacora($placa) + ['vecinas' => $this->vecinasDePlaca($placa)]);
    }

    /**
     * Lo apuntado en esta placa y en las vecinas, para que el navegador lo
     * cruce con un .ctp de Chitubox. Solo lee. Sin placa (desde el listado),
     * las últimas, o las cercanas a ?cerca= si el fichero trae número.
     */
    public function placaChitubox(int $id = 0)
    {
        if ($id && !$this->placaModel->find($id)) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false]);
        }

        $placas  = [];
        $cerca   = $id ?: ((int) $this->request->getGet('cerca') ?: 4294967295);
        $vecinas = $this->placaModel->select('id, nombre, impresa_en, inventario_sincronizado_en')
            ->orderBy('ABS(CAST(id AS SIGNED) - ' . $cerca . ')', '', false)->findAll(15);
        foreach ($vecinas as $p) {
            $placas[(int) $p['id']] = [
                'id'     => (int) $p['id'],
                'nombre' => $p['nombre'],
                'alta'   => $p['inventario_sincronizado_en'] !== null,
                'impresa' => $p['impresa_en'] !== null,
                'lineas' => [],
            ];
        }
        krsort($placas);

        $hijos = [];
        foreach ($this->composicionModel->select('piezas_composiciones.variante_id, ve.variante_id AS componente_id')
            ->join('piezas_versiones ve', 've.id = piezas_composiciones.version_componente_id')->findAll() as $c) {
            $hijos[(int) $c['variante_id']][] = (int) $c['componente_id'];
        }
        $componentes = static function (int $vid, array $cadena = []) use (&$componentes, $hijos): array {
            $sal = [];
            foreach (array_diff($hijos[$vid] ?? [], $cadena, [$vid]) as $h) {
                $sal = array_merge($sal, isset($hijos[$h]) ? $componentes($h, [...$cadena, $vid]) : [$h]);
            }

            return array_values(array_unique($sal));
        };

        $lineas = $this->placaVersionModel->select('piezas_placas_versiones.placa_id, piezas_placas_versiones.cantidad, ve.variante_id, ve.numero')
            ->join('piezas_versiones ve', 've.id = piezas_placas_versiones.version_id')
            ->whereIn('piezas_placas_versiones.placa_id', array_keys($placas) ?: [0])->findAll();
        $usadas = [];
        foreach ($lineas as $l) {
            $vid  = (int) $l['variante_id'];
            $comp = $componentes($vid);
            $placas[(int) $l['placa_id']]['lineas'][] = ['variante_id' => $vid, 'version' => (int) $l['numero'], 'cantidad' => (int) $l['cantidad'], 'componentes' => $comp];
            array_push($usadas, $vid, ...$comp);
        }

        $catalogo = $this->varianteModel->select('piezas_variantes.id, piezas_variantes.sku, piezas_variantes.nombre AS variante, f.nombre AS familia')
            ->join('piezas_familias f', 'f.id = piezas_variantes.familia_id')
            ->groupStart()->groupStart()->where('piezas_variantes.borrado_en', null)->where('f.borrado_en', null)->groupEnd()
            ->orWhereIn('piezas_variantes.id', $usadas ?: [0])->groupEnd()->findAll();

        $numeros = [];
        foreach ($this->versionModel->select('variante_id, numero')->findAll() as $ve) {
            $numeros[(int) $ve['variante_id']][] = (int) $ve['numero'];
        }

        $fotos = [];
        foreach ($this->renderModel->select('id, variante_id, hash_imagen')->where('version_id IS NOT NULL', null, false)
            ->orderBy('subida_en', 'DESC')->orderBy('id', 'DESC')->findAll() as $r) {
            $fotos[(int) $r['variante_id']] ??= imagen_pieza($r, 'render', PiezaImagenesPublicas::MINIATURA);
        }

        return $this->response->setJSON([
            'ok'       => true,
            'placa_id' => $id,
            'placas'   => array_values($placas),
            'catalogo' => array_map(static fn (array $v) => [
                'id' => (int) $v['id'], 'foto' => $fotos[(int) $v['id']] ?? null, 'versiones' => $numeros[(int) $v['id']] ?? [],
            ] + $v, $catalogo),
        ]);
    }

    /**
     * Deja una o dos placas (proyecto doble) como dice el .ctp, que ya viene
     * leído del navegador. id 0 = placa nueva. Si ya estaba dada de alta, su
     * stock se recuadra, igual que al corregirla a mano.
     */
    public function placasPonerChitubox()
    {
        $pedidas = json_decode((string) $this->request->getPost('placas'), true);
        if (!is_array($pedidas) || $pedidas === [] || count($pedidas) > 2) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'No ha llegado ninguna placa.']);
        }
        foreach ($pedidas as $p) {
            if (!empty($p['id']) ? !$this->placaModel->find((int) $p['id']) : empty($p['lineas'])) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe, o no lleva ninguna pieza que conozca.']);
            }
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $fichero    = new \App\Services\PiezaPlacaFichero();
        $inventario = new PiezaInventario();
        $hechas     = [];
        foreach ($pedidas as $p) {
            $id    = (int) ($p['id'] ?? 0);
            $nueva = !$id;
            if ($nueva) {
                $nombre    = trim((string) ($p['nombre'] ?? '')) ?: 'Placa ' . date('d/m/Y H:i');
                $impresora = preg_match('/\b(OLD|NEW)\b/', $nombre, $m) ? $m[1] : null;
                $id        = (int) $this->placaModel->insert(
                    ['nombre' => mb_substr($nombre, 0, 150), 'impresora' => $impresora] + $this->herenciaDeLaPlacaAnterior(false), true);
                $this->placaModel->update($id, ['nombre' => $this->nombreConImpresora($id, $nombre, $impresora)]);
            }
            $antes = $inventario->variantesDePlaca($id);
            $hecho = $fichero->poner($id, (array) ($p['lineas'] ?? []), (array) ($p['quitar'] ?? []));
            $inventario->resincronizarSiDadaDeAlta($id, $antes);
            $hechas[] = $hecho + ['id' => $id, 'nueva' => $nueva, 'nombre' => $this->placaModel->find($id)['nombre']];
        }
        $db->transComplete();
        if (!$db->transStatus()) {
            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'mensaje' => 'No se ha podido guardar. No ha cambiado nada.']);
        }

        return $this->response->setJSON(['ok' => true, 'placas' => $hechas]);
    }

    /** Vuelve a las líneas que tenía la placa antes de ponerla como el fichero. */
    public function placaDeshacerChitubox(int $id)
    {
        $foto = json_decode((string) $this->request->getPost('antes'), true);
        if (!$this->placaModel->find($id) || !is_array($foto)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'No se ha podido deshacer.']);
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $inventario = new PiezaInventario();
        $antes      = $inventario->variantesDePlaca($id);
        (new \App\Services\PiezaPlacaFichero())->restaurar($id, $foto);
        $inventario->resincronizarSiDadaDeAlta($id, $antes);
        $db->transComplete();

        return $this->response->setStatusCode($db->transStatus() ? 200 : 500)
            ->setJSON(['ok' => $db->transStatus(), 'mensaje' => 'No se ha podido deshacer.']);
    }

    public function bitacoraDual(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $con  = $this->request->getGet('con');
        $otra = null;
        if ($con === null) {
            $otra = $this->parejaDelDia($placa);
        } elseif ((int) $con && (int) $con !== $id) {
            $otra = $this->placaModel->find((int) $con);
        }

        $placas = [$placa];
        if ($otra) {
            $placas[] = $otra;
            if ($placa['impresora'] === 'OLD' && $otra['impresora'] === 'NEW') {
                $placas = array_reverse($placas);
            }
        }

        return view('piezas/bitacora_dual', [
            'placa'      => $placa,
            'placas'     => $placas,
            'con'        => $otra ? (int) $otra['id'] : 0,
            'candidatas' => $this->placaModel->select('id, nombre, impresora, impresa_en, creado_en')
                ->where('id !=', $id)->orderBy('id', 'DESC')->findAll(80),
        ]);
    }

    // ---- Enviar placa por correo ------------------------------------------

    public function placaEnviarForm(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $con  = $this->request->getGet('con');
        $otra = null;
        if ($con === null) {
            $otra = $this->parejaDelDia($placa);
        } elseif ((int) $con && (int) $con !== $id) {
            $otra = $this->placaModel->find((int) $con);
        }

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_enviar_nueva', $nueva === '1');
        }

        $envios = [$this->datosEnvio($placa)];
        if ($otra) {
            $envios[] = $this->datosEnvio($otra);
            if ($placa['impresora'] === 'NEW' && $otra['impresora'] === 'OLD') {
                $envios = array_reverse($envios);
            }
        }

        return view(session('piezas_enviar_nueva') !== false ? 'piezas/placa_enviar_nueva' : 'piezas/placa_enviar', [
            'placa'      => $placa,
            'envios'     => $envios,
            'con'        => $otra ? (int) $otra['id'] : 0,
            'destino'    => (string) env('PIEZAS_PLACA_EMAIL', ''),
            'desfase'    => (new PiezaConfigModel())->desfaseImpresoras(),
            'vecinas'    => $this->vecinasDePlaca($placa),
            'candidatas' => $this->placaModel->select('id, nombre, impresora, poner_en')
                ->where('id !=', $id)
                ->groupStart()
                    ->where('impresa_en', null)
                    ->orWhere('poner_en >=', date('Y-m-d', strtotime('-2 days')))
                ->groupEnd()
                ->orderBy('id', 'DESC')->findAll(),
        ]);
    }

    /** La otra placa puesta ese mismo día, mejor si va a la otra impresora. */
    private function parejaDelDia(array $placa): ?array
    {
        if (!$placa['poner_en']) {
            return null;
        }

        $mismoDia = $this->placaModel->where('id !=', (int) $placa['id'])
            ->where('DATE(poner_en)', substr($placa['poner_en'], 0, 10))
            ->orderBy('poner_en')->findAll();
        foreach ($mismoDia as $p) {
            if ($p['impresora'] !== $placa['impresora']) {
                return $p;
            }
        }

        return $mismoDia[0] ?? null;
    }

    /**
     * La placa anterior (más antigua) y la siguiente (más reciente) del mismo
     * cajón que en el histórico: impresas por impresa_en, el resto por creado_en.
     *
     * @return array{anterior: ?array, siguiente: ?array}
     */
    private function vecinasDePlaca(array $placa): array
    {
        $campo = $placa['impresa_en'] ? 'impresa_en' : 'creado_en';
        $lista = $this->placaModel->select('id, nombre')
            ->where($placa['impresa_en'] ? 'impresa_en IS NOT NULL' : 'impresa_en IS NULL', null, false)
            ->orderBy($campo)->orderBy('id')->findAll();
        $i = array_search((int) $placa['id'], array_map('intval', array_column($lista, 'id')), true);

        return [
            'anterior'  => $i !== false && $i > 0 ? $lista[$i - 1] : null,
            'siguiente' => $i !== false && isset($lista[$i + 1]) ? $lista[$i + 1] : null,
        ];
    }

    /**
     * Calculadora de tiempo + `porCapaReal` y `fijo`: minutos por capa y
     * minutos fijos según la receta de ESTA placa (exposición y esperas) y lo
     * que la máquina tarda de verdad en moverse. Sin receta cae a la media de
     * las placas con tiempo real, y sin ellas a la referencia manual.
     */
    private function calcTiempoPlaca(array $placa): array
    {
        $calc = (new PiezaConfigModel())->calculadoraTiempo();
        $calc['modelo'] = (new PiezaReceta())->modelo();
        $receta = PiezaReceta::de($placa);
        $t = PiezaReceta::calcular(null, $receta, $calc['modelo'], $placa['impresora']);
        $calc['porMaquina'] = [];
        $calc['fijo'] = $t['fijo'];
        if ($t['segCapa'] !== null) {
            $calc['porCapaReal'] = $t['segCapa'] / 60;
            // Al enviar se elige la impresora en la propia pantalla.
            foreach (PiezaPlacaModel::IMPRESORAS as $imp) {
                $calc['porMaquina'][$imp] = PiezaReceta::calcular(null, $receta, $calc['modelo'], $imp)['segCapa'] / 60;
            }

            return $calc;
        }

        $real = $this->placaModel->reglasTiempo()['minutos_reales']['porCapa'] ?? null;
        $calc['porCapaReal'] = $real !== null && $real > 0 ? (float) $real : (float) $calc['minutosPorCapa'];

        return $calc;
    }

    private function datosEnvio(array $placa): array
    {
        $id   = (int) $placa['id'];
        $calc = $this->calcTiempoPlaca($placa);

        // Lo guardado con "Guardar" manda sobre lo calculado.
        if ($placa['poner_en']) {
            $ponerEn = strtotime($placa['poner_en']);
            $minutos = $placa['acaba_en'] ? intdiv(strtotime($placa['acaba_en']) - $ponerEn, 60) : null;

            // Guardada otro día y aún sin enviar: no se puede mandar al pasado,
            // así que se trae a hoy (misma hora si aún no ha pasado; si no, al
            // próximo cuarto de hora).
            if (!$placa['enviada_en'] && date('Y-m-d', $ponerEn) < date('Y-m-d')) {
                $ahora   = time();
                $ponerEn = strtotime(date('Y-m-d') . ' ' . date('H:i', $ponerEn));
                if ($ponerEn < $ahora) {
                    $ponerEn = $ahora + (15 - (int) date('i', $ahora) % 15) * 60;
                }
            }
        } else {
            $ahora = time();
            $ponerEn = $ahora + (15 - (int) date('i', $ahora) % 15) * 60;
            $minutos = $placa['numero_capas'] ? (int) round($placa['numero_capas'] * $calc['porCapaReal'] + $calc['fijo']) : null;
        }

        $enlaces = $this->placaEnlaceModel->where('placa_id', $id)->orderBy('orden')->orderBy('id')->findAll();
        $enlace = '';
        foreach ($enlaces as $e) {
            if (str_contains($e['url'], 'drive.google')) {
                $enlace = $e['url'];
                break;
            }
        }

        return [
            'placa'     => $placa,
            'calc'      => $calc,
            'imagenes'  => $this->placaImagenModel->where('placa_id', $id)->orderBy('orden')->orderBy('id')->findAll(),
            'minutos'   => $minutos,
            'enlace'    => $enlace ?: ($enlaces[0]['url'] ?? ''),
            'fecha'     => date('Y-m-d', $ponerEn),
            'hora'      => date('H:i', $ponerEn),
            'guardada'  => $placa['poner_en'] !== null,
            'enviadas'  => array_map(static fn($p) => [
                'id'        => (int) $p['id'],
                'impresora' => $p['impresora'],
                'fecha'     => substr($p['poner_en'], 0, 10),
                'hora'      => substr($p['poner_en'], 11, 5),
                'acaba'     => $p['acaba_en'] ? str_replace(' ', 'T', substr($p['acaba_en'], 0, 16)) : null,
                'enviada'   => $p['enviada_en'] !== null,
            ], $this->placaModel->select('id, impresora, poner_en, acaba_en, enviada_en')
                ->where('id !=', $id)
                ->where('impresora IS NOT NULL')
                ->where('poner_en >=', date('Y-m-d', strtotime('-2 days')))
                ->findAll()),
        ];
    }

    /** Tras guardar/enviar, volver a la misma pantalla (sola o en paralelo). */
    private function urlVueltaEnvio(int $id): string
    {
        $volver = (string) $this->request->getPost('volver');

        return str_starts_with($volver, site_url('piezas/placa/')) ? $volver : site_url('piezas/placa/' . $id . '/enviar');
    }

    /**
     * "Guardar" apunta lo que haya (sin exigir enlace) para volver luego;
     * "Enviar" exige todo y además manda el correo. Los dos dejan el nombre
     * de la placa con la impresora detrás del "#nº", que es el nombre del
     * fichero en Chitubox.
     */
    public function placaEnviar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        if ($placa['enviada_en'] && !$this->request->getPost('desbloqueado')) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['ok' => false, 'error' => 'Enviada: abre el candado para editarla.']);
            }

            return redirect()->back()->with('error', 'La placa ya está enviada: abre el candado para editarla.');
        }

        $enviar    = $this->request->getPost('accion') !== 'guardar';
        $fecha     = (string) $this->request->getPost('fecha');
        $hora      = (string) $this->request->getPost('hora');
        $minutos   = $this->aMinutos($this->request->getPost('duracion'));
        $enlace    = $this->aUrl($this->request->getPost('enlace'));
        $impresora = (string) $this->request->getPost('impresora');
        $capas     = (int) $this->request->getPost('numero_capas');
        $ponerEn   = preg_match('/^\d{1,2}:\d{2}$/', $hora) ? strtotime($fecha . ' ' . $hora) : false;
        if (!in_array($impresora, PiezaPlacaModel::IMPRESORAS, true)) {
            $impresora = null;
        }

        $nombre = $this->nombreConImpresora($id, (string) ($this->request->getPost('nombre') ?: $placa['nombre']), $impresora);

        $datos = ['nombre' => $nombre, 'impresora' => $impresora];
        if ($ponerEn) {
            $datos['poner_en'] = date('Y-m-d H:i:s', $ponerEn);
            $datos['acaba_en'] = $minutos ? date('Y-m-d H:i:s', $ponerEn + $minutos * 60) : null;
        }
        if ($capas > 0) {
            $datos['numero_capas'] = $capas;
        }

        if (!$enviar) {
            $this->placaModel->update($id, $datos);
            if ($enlace !== null) {
                $this->guardarEnlaceDePlaca($id, $enlace, $nombre);
            }
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['ok' => true, 'nombre' => $nombre]);
            }

            return redirect()->to($this->urlVueltaEnvio($id))
                ->with('success', 'Guardado sin enviar. Nombre de la placa: "' . $nombre . '".');
        }

        $destino = trim((string) env('PIEZAS_PLACA_EMAIL', ''));
        $config  = config('Email');
        if ($destino === '' || $config->protocol !== 'smtp' || $config->SMTPUser === '') {
            return redirect()->back()->withInput()
                ->with('error', 'Falta configurar el correo en .env (PIEZAS_PLACA_EMAIL y email.SMTP*).');
        }
        if (!$ponerEn || !$minutos || $enlace === null) {
            return redirect()->back()->withInput()->with('error', 'Faltan la fecha, la hora de ponerla, la duración o el enlace.');
        }
        if ($impresora === null) {
            return redirect()->back()->withInput()->with('error', 'Elige la impresora: OLD o NEW.');
        }
        if (date('Y-m-d', $ponerEn) < date('Y-m-d')) {
            return redirect()->back()->withInput()->with('error', 'La fecha de ponerla ya pasó: elige hoy o un día posterior.');
        }

        if (!$this->request->getPost('confirmado')) {
            $ocupada = $this->placaModel->where('id !=', $id)->where('impresora', $impresora)
                ->where('DATE(poner_en)', date('Y-m-d', $ponerEn))->first();
            if ($ocupada || $placa['enviada_en']) {
                return redirect()->back()->withInput()->with('error', $ocupada
                    ? 'Ese día ' . $impresora . ' ya tiene la placa #' . $ocupada['id'] . '. Mándala como ' . ($impresora === 'OLD' ? 'NEW' : 'OLD') . '.'
                    : 'Esta placa ya se envió. Confírmalo en el aviso antes de mandarla otra vez.');
            }
        }

        $imagen = null;
        $imagenId = (int) $this->request->getPost('imagen_id');
        if ($imagenId) {
            $imagen = $this->placaImagenModel->where('placa_id', $id)->find($imagenId);
            if (!$imagen || !$this->almacen->existe($imagen['ruta_imagen'])) {
                return redirect()->back()->withInput()->with('error', 'No se encuentra la imagen elegida.');
            }
        }

        $config->mailType = 'html';
        if ($config->fromEmail === '') {
            $config->fromEmail = $config->SMTPUser;
        }
        $email = \Config\Services::email($config, false);
        $email->setFrom($config->fromEmail, ($config->fromName ?: 'IMPRESION') . ' ' . $impresora);
        $email->setTo($destino);
        $email->setSubject('[' . $impresora . '] Ponerla a las ' . date('H:i', $ponerEn) . ' — Placa #' . $id);

        $cid = null;
        if ($imagen) {
            $ruta = $this->almacen->absoluta($imagen['ruta_imagen']);
            $email->attach($ruta, 'inline', 'placa-' . $id . '.' . pathinfo($ruta, PATHINFO_EXTENSION));
            $cid = $email->setAttachmentCID($ruta);
        }

        $email->setMessage(view('piezas/email_placa', $this->datosCorreo(
            $id, $impresora, $ponerEn, $minutos, $enlace, $nombre, $cid ? 'cid:' . $cid : null
        )));

        if (!$email->send(false)) {
            log_message('error', '[Piezas enviar placa] ' . $email->printDebugger(['headers']));

            return redirect()->back()->withInput()->with('error', 'No se pudo enviar el correo. Revisa la configuración SMTP (detalle en el log).');
        }

        $this->guardarEnlaceDePlaca($id, $enlace, $nombre);
        $this->placaModel->update($id, $datos + ['enviada_en' => date('Y-m-d H:i:s'), 'enviada_a' => $destino]);

        return redirect()->to($this->urlVueltaEnvio($id))
            ->with('success', 'Placa #' . $id . ' enviada para ' . $impresora . ' a ' . $destino . '.');
    }

    /** Desde la bitácora: elegir OLD/NEW al momento, sin guardar el resto del formulario. */
    public function placaImpresora(int $id)
    {
        return $this->ejecutar(
            function () use ($id) {
                $placa = $this->placaModel->find($id);
                if (!$placa) {
                    throw new RuntimeException('Esa placa ya no existe.');
                }
                if ($placa['enviada_en'] && !$this->request->getPost('desbloqueado')) {
                    throw new RuntimeException('La placa ya está enviada: abre el candado para cambiarla.');
                }
                $impresora = (string) $this->request->getPost('impresora');
                $impresora = in_array($impresora, PiezaPlacaModel::IMPRESORAS, true) ? $impresora : null;
                $nombre = $this->nombreConImpresora($id, (string) ($this->request->getPost('nombre') ?: $placa['nombre']), $impresora);
                $this->placaModel->update($id, ['impresora' => $impresora, 'nombre' => $nombre]);

                return ['nombre' => $nombre, 'impresora' => $impresora];
            },
            fn() => site_url('piezas/placa/' . $id . '/bitacora/editar'),
            fn($r) => $r['impresora'] ? 'Asignada a ' . $r['impresora'] . '.' : 'Sin impresora.'
        );
    }

    /** "#44 OLD Pareja…": la impresora justo detrás del número, una sola vez. */
    private function nombreConImpresora(int $id, string $nombre, ?string $impresora): string
    {
        $nombre = preg_replace('/\.goo$/i', '', trim($nombre));
        $nombre = trim(preg_replace('/^#\d+\s*/', '', $nombre));
        $nombre = trim(preg_replace('/\s*\b(OLD|NEW)\b\s*/', ' ', $nombre));

        return $this->nombreDePlaca($id, trim(($impresora ?? '') . ' ' . $nombre));
    }

    private function guardarEnlaceDePlaca(int $id, string $url, string $titulo): void
    {
        if ($this->placaEnlaceModel->where('placa_id', $id)->where('url', $url)->countAllResults() > 0) {
            return;
        }

        $this->placaEnlaceModel->insert([
            'placa_id' => $id,
            'url'      => $url,
            'titulo'   => mb_substr($titulo . '.goo', 0, 150),
            'orden'    => $this->placaEnlaceModel->where('placa_id', $id)->countAllResults(),
        ]);
    }

    public function guardarDesfaseImpresoras()
    {
        return $this->ejecutar(
            function () {
                (new PiezaConfigModel())->guardarDesfaseImpresoras((int) $this->request->getPost('desfase'));

                return true;
            },
            fn() => site_url('piezas/placas'),
            fn() => 'Desfase guardado.'
        );
    }

    /** La vista previa de la pantalla de envío: la misma plantilla que se manda. */
    public function placaPreviaCorreo(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $g = fn(string $k) => (string) $this->request->getGet($k);
        $impresora = in_array($g('impresora'), PiezaPlacaModel::IMPRESORAS, true) ? $g('impresora') : null;
        $ponerEn = strtotime($g('fecha') . ' ' . $g('hora')) ?: time();
        $imagen = null;
        if ((int) $g('imagen_id')) {
            $fila = $this->placaImagenModel->where('placa_id', $id)->find((int) $g('imagen_id'));
            $imagen = $fila ? imagen_pieza($fila, 'placa-imagen', 'v') : null;
        }

        return view('piezas/email_placa', $this->datosCorreo(
            $id,
            $impresora,
            $ponerEn,
            $this->aMinutos($g('duracion')),
            $this->aUrl($g('enlace')) ?? '',
            $this->nombreConImpresora($id, $g('nombre') ?: $placa['nombre'], $impresora),
            $imagen
        ));
    }

    private function datosCorreo(int $id, ?string $impresora, int $ponerEn, ?int $minutos, string $enlace, string $nombre, ?string $imagen): array
    {
        $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
            'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        $duracion = '—';
        if ($minutos) {
            $h = intdiv($minutos, 60);
            $m = $minutos % 60;
            $duracion = $h ? $h . ' h' . ($m ? ' ' . $m . ' min' : '') : $m . ' min';
        }

        return [
            'id'        => $id,
            'impresora' => $impresora,
            'dia'       => $dias[(int) date('w', $ponerEn)] . ' ' . date('j', $ponerEn) . ' de ' . $meses[(int) date('n', $ponerEn) - 1],
            'hora'      => date('H:i', $ponerEn),
            'fin'       => $minutos ? date('H:i', $ponerEn + $minutos * 60) : null,
            'duracion'  => $duracion,
            'enlace'    => $enlace,
            'fichero'   => $nombre . '.goo',
            'imagen'    => $imagen,
        ];
    }

    /**
     * En qué punto está el cuaderno de una placa, para poder verlo desde
     * fuera sin abrirla: si tiene algo apuntado, cuántas preguntas siguen sin
     * respuesta y cuántos enlaces cuelgan de ella. Las preguntas sin
     * responder son la lista de lo que queda por cerrar — se escriben antes
     * de imprimir y es fácil que la pieza acabe curada y nadie vuelva.
     */
    private function resumenConDatos(array $placa, array $pruebas, int $enlaces): array
    {
        $sinResponder = 0;
        foreach ($pruebas as $prueba) {
            if (trim((string) $prueba['respuesta']) === '') {
                $sinResponder++;
            }
        }

        // "Anotada" mira solo lo que no se puede saber hasta después de
        // imprimir: el nombre y la fecha de montaje los pone la propia app al
        // registrar la placa, así que contarlos daría por escrita una
        // bitácora en blanco.
        $anotada = $placa['impresa_en'] !== null
            || $placa['numero_capas'] !== null
            || $placa['minutos_reales'] !== null
            || $placa['veredicto'] !== null
            || trim((string) $placa['notas']) !== ''
            || trim((string) $placa['conclusiones']) !== ''
            || $pruebas !== []
            || $enlaces > 0;

        return [
            'anotada'      => $anotada,
            'sinResponder' => $sinResponder,
            'enlaces'      => $enlaces,
            'veredicto'    => $placa['veredicto'],
        ];
    }

    private function resumenDeBitacora(int $id, array $placa): array
    {
        return $this->resumenConDatos(
            $placa,
            $this->placaPruebaModel->where('placa_id', $id)->findAll(),
            $this->placaEnlaceModel->where('placa_id', $id)->countAllResults()
        );
    }

    /** Lo que necesitan las tres pantallas de la bitácora, resuelto una vez. */
    private function datosDeLaBitacora(array $placa): array
    {
        $id = (int) $placa['id'];
        $piezas = $this->piezasDeLaPlaca($id);
        $colocacion = $this->colocacionDePlaca($piezas);

        return [
            'placa'    => $placa,
            'piezas'   => $piezas,
            // Los tres números de la calculadora de tiempo del índice, para
            // estimar en vivo la duración de la placa a partir de su número
            // de capas — mismo criterio que el botón "stopwatch" del índice.
            'calcTiempo' => $this->calcTiempoPlaca($placa),
            'pruebas'  => $this->placaPruebaModel->where('placa_id', $id)->orderBy('orden')->orderBy('id')->findAll(),
            'enlaces'  => $this->placaEnlaceModel->where('placa_id', $id)->orderBy('orden')->orderBy('id')->findAll(),
            'imagenes' => $this->placaImagenModel->where('placa_id', $id)->orderBy('orden')->orderBy('id')->findAll(),
            // Con las cantidades de AHORA MISMO (spec: en Galería aún no se
            // sabe cuántas copias de cada una entran, así que el cálculo
            // solo tiene sentido aquí, una vez la placa ya existe y tiene
            // "Copias" que editar).
            'reparto'  => $this->repartoLegible($piezas),
            'sinMedir' => $this->itemsParaEmpaquetar($piezas)['sinMedir'],
            // Cuántas copias de cada fila sobran de la primera placa, para
            // preseleccionarlas en el formulario de "Repartir" (fase 47:
            // ahora también en el sidebar de la bitácora, no solo en el
            // desplegable del histórico).
            'sugerenciaReparto' => $this->filasFueraDeLaPrimeraPlaca($piezas),
            // Dónde va físicamente cada pieza servible de esta placa, para
            // el panel "Dónde colocar esto" — solo tiene sentido una vez
            // sincronizada, así que la vista lo enseña solo entonces.
            'colocacion'       => $colocacion['filas'],
            'colocacionHuecos' => $colocacion['huecosDisponibles'],
            'versionesNuevas'  => $this->versionesNuevasDeLaPlaca($placa, $piezas),
            'resinas'          => (new \App\Models\PiezaResinaModel())->paraSelector((int) $placa['resina_id'] ?: null),
            'resinasEnMaquina' => (new \App\Models\PiezaResinaModel())->enCadaImpresora(),
        ] + $this->partesDeLaBitacora($piezas);
    }

    private function partesDeLaBitacora(array $piezas): array
    {
        $vids = array_values(array_unique(array_filter(array_map(static fn ($p) => (int) ($p['variante']['id'] ?? 0), $piezas))));
        $partes = new \App\Services\PiezaPartes();
        $resumen = $vids === [] ? [] : $partes->resumenes($vids);

        return [
            'partesPieza' => $resumen,
            'partesFila'  => $resumen === [] ? [] : $partes->deFilas(array_map(static fn ($p) => (int) $p['fila']['id'], $piezas)),
        ];
    }

    /**
     * Qué filas de la placa tienen una versión para imprimir más nueva que la
     * que llevan, para ofrecer "actualizar". Vacío si ya está impresa: ahí no
     * se ofrece.
     *
     * @return array<int, array> fila_id => versión nueva
     */
    private function versionesNuevasDeLaPlaca(array $placa, array $piezas): array
    {
        if ($placa['impresa_en']) {
            return [];
        }

        $nuevas = [];
        foreach ($piezas as $p) {
            if ($nueva = $this->versionMasNuevaQue($p['version'])) {
                $nuevas[(int) $p['fila']['id']] = $nueva;
            }
        }

        return $nuevas;
    }

    /**
     * Para cada pieza servible de esta placa, cuál es su hueco
     * (piezas_variantes.hueco_predeterminado_id). Es solo para ENSEÑAR y, si
     * falta, dejar elegirlo desde aquí — quien de verdad coloca el
     * movimiento al sincronizar es PiezaInventario::sincronizarPlaca().
     *
     * @return array{filas: list<array>, huecosDisponibles: list<array>}
     */
    private function colocacionDePlaca(array $piezas): array
    {
        $estucheModel = new PiezaEstucheModel();
        $huecoModel   = new PiezaHuecoModel();
        $inventario   = new PiezaInventario();

        $huecosDisponibles = [];
        $codigoPorHuecoId  = [];
        $ocupados          = $inventario->huecosOcupados();
        foreach ($estucheModel->ordenados() as $est) {
            foreach ($huecoModel->deEstuche((int) $est['id']) as $h) {
                $codigo = PiezaHuecoModel::codigoCompleto($est, $h);
                $codigoPorHuecoId[(int) $h['id']] = $codigo;
                $huecosDisponibles[] = ['estuche' => $est, 'hueco' => $h, 'codigo' => $codigo, 'libre' => !isset($ocupados[(int) $h['id']])];
            }
        }

        $filas = [];
        foreach ($piezas as $p) {
            if (!$p['variante']) {
                continue;   // pieza borrada: nada que colocar
            }
            $servible = max(0, (int) $p['fila']['cantidad'] - (int) $p['fila']['fallidas']);
            if ($servible === 0) {
                continue;
            }

            $varianteId = (int) $p['variante']['id'];
            $huecoId    = isset($p['variante']['hueco_predeterminado_id']) ? (int) $p['variante']['hueco_predeterminado_id'] : null;

            $filas[] = [
                'varianteId' => $varianteId,
                'nombre'     => trim(($p['familia']['nombre'] ?? '') . ' ' . $p['variante']['nombre']),
                'miniatura'  => $p['miniatura'],
                'servible'   => $servible,
                'huecoId'    => $huecoId,
                'codigo'     => $huecoId ? ($codigoPorHuecoId[$huecoId] ?? '?') : null,
            ];
        }

        return ['filas' => $filas, 'huecosDisponibles' => $huecosDisponibles];
    }

    /**
     * Guarda la bitácora entera de una vez: los campos de la placa, las
     * cantidades y notas de cada pieza, y las pruebas. Las pruebas se
     * reescriben (borrar y volver a insertar) en vez de ir casando ids: la
     * lista es corta, se edita entera en un formulario, y así una fila
     * quitada en el navegador desaparece de verdad sin arrastrar el id.
     */
    public function bitacoraGuardar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $veredicto = (string) $this->request->getPost('veredicto');

        // Algunos campos venían pensados para poderse guardar sueltos desde
        // el modal (fase 44); ya no existe ese guardado parcial (fase 48: el
        // modal es de solo lectura), pero el guardián se queda porque sigue
        // siendo verdad que solo se toca lo que llega en el POST — así un
        // formulario a medio montar no borra ajustes, notas, etc.
        $tieneCampo = fn(string $clave) => $this->request->getPost($clave) !== null;

        // El peso antes/después se quitó de la bitácora (fase 51):
        // logísticamente casi nunca se llega a pesar el tanque, y cuando
        // hace falta contarlo ahora va como texto suelto en notas.
        $numeroCapas = trim((string) $this->request->getPost('numero_capas'));
        $impresora = $tieneCampo('impresora') ? (string) $this->request->getPost('impresora') : (string) $placa['impresora'];
        $impresora = in_array($impresora, PiezaPlacaModel::IMPRESORAS, true) ? $impresora : null;
        // Enviada = nombre e impresora bloqueados, salvo que se abra el candado.
        $bloqueada = $placa['enviada_en'] && !$this->request->getPost('desbloqueado');
        if ($bloqueada) {
            $impresora = $placa['impresora'];
        }

        $datos = [
            'nombre'       => $bloqueada ? $placa['nombre'] : $this->nombreConImpresora($id, trim((string) $this->request->getPost('nombre')) ?: $placa['nombre'], $impresora),
            'impresora'    => $impresora,
            'impresa_en'   => $this->request->getPost('impresa_en') ?: null,
            'minutos_reales'    => $this->aMinutos($this->request->getPost('minutos_reales')),
            'numero_capas' => $numeroCapas !== '' ? (int) $numeroCapas : null,
            'veredicto'   => isset(PiezaPlacaModel::VEREDICTOS[$veredicto]) ? $veredicto : null,

            'exposicion'   => $tieneCampo('exposicion') ? (trim((string) $this->request->getPost('exposicion')) ?: null) : $placa['exposicion'],
            'notas'        => $tieneCampo('notas') ? (trim((string) $this->request->getPost('notas')) ?: null) : $placa['notas'],
            'conclusiones' => $tieneCampo('conclusiones') ? (trim((string) $this->request->getPost('conclusiones')) ?: null) : $placa['conclusiones'],
            'temperatura' => $tieneCampo('temperatura') ? $this->aPeso($this->request->getPost('temperatura')) : $placa['temperatura'],

            'resina_estimada'   => $tieneCampo('resina_estimada') ? $this->aPeso($this->request->getPost('resina_estimada')) : $placa['resina_estimada'],
            'minutos_estimados' => $tieneCampo('minutos_estimados') ? $this->aMinutos($this->request->getPost('minutos_estimados')) : $placa['minutos_estimados'],
            'minutos_previstos' => $tieneCampo('minutos_previstos') ? $this->aMinutos($this->request->getPost('minutos_previstos')) : $placa['minutos_previstos'],
        ];

        // La vista nueva manda la receta por campos; la clásica, el texto. En
        // los dos casos se guardan ambas cosas, y el texto escrito a mano
        // (con sus rangos o apuntes) solo se rehace si cambia algún número.
        if ($tieneCampo('exp_capa')) {
            $receta = PiezaReceta::normalizar((array) $this->request->getPost());
            if ($receta != PiezaReceta::de($placa)) {
                $datos = array_merge($datos, $receta, ['exposicion' => PiezaReceta::aTexto($receta)]);
            }
        } elseif ($datos['exposicion'] !== $placa['exposicion']) {
            $datos = array_merge($datos, PiezaReceta::desdeTexto($datos['exposicion']));
        }

        if ($tieneCampo('resina_id')) {
            $resinaModel = new \App\Models\PiezaResinaModel();
            $resinaId = $this->request->getPost('resina_id') === 'nueva'
                ? $resinaModel->idPorNombre((string) $this->request->getPost('resina_nueva'))
                : ((int) $this->request->getPost('resina_id') ?: null);
            $resina = $resinaId ? $resinaModel->find($resinaId) : null;
            $datos['resina_id'] = $resina ? (int) $resina['id'] : null;
            $datos['resina']    = $resina['nombre'] ?? null;
            // Una resina recién creada desde la placa estrena su receta.
            if ($resina && $this->request->getPost('resina_id') === 'nueva' && $resina['exp_capa'] === null) {
                $resinaModel->update($resina['id'], PiezaReceta::de($datos + $placa));
            }
        }

        if (!$this->placaModel->update($id, $datos)) {
            $mensaje = implode(' ', $this->placaModel->errors());
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje]);
            }

            return redirect()->back()->withInput()->with('error', $mensaje);
        }

        // Cantidades y notas por pieza. Se recorre lo que hay en la base, no lo
        // que llega del formulario: así un id inventado en el POST no puede
        // tocar la fila de otra placa.
        $cantidades = (array) $this->request->getPost('cantidad');
        $notasPieza = (array) $this->request->getPost('nota_pieza');
        $fallidas   = (array) $this->request->getPost('fallidas');
        $partesPost = (array) $this->request->getPost('partes');
        $servPartes = new \App\Services\PiezaPartes();
        foreach ($this->placaVersionModel->where('placa_id', $id)->findAll() as $fila) {
            $filaId = (int) $fila['id'];
            $conPartes = false;
            if (isset($partesPost[$filaId]) && is_array($partesPost[$filaId])) {
                $version = $this->versionModel->find($fila['version_id']);
                if ($version) {
                    $servPartes->guardarFila($filaId, (int) $version['variante_id'], $partesPost[$filaId]);
                    $conPartes = true;
                }
            }
            if (!array_key_exists($filaId, $cantidades) && !array_key_exists($filaId, $notasPieza)
                && !array_key_exists($filaId, $fallidas)) {
                continue;
            }

            $cantidad = max($conPartes ? 0 : 1, (int) ($cantidades[$filaId] ?? $fila['cantidad']));

            $this->placaVersionModel->update($filaId, [
                'cantidad' => $cantidad,
                // Descartes de esta línea: nunca más que las copias impresas.
                'fallidas' => min($cantidad, max(0, (int) ($fallidas[$filaId] ?? $fila['fallidas']))),
                'notas'    => trim((string) ($notasPieza[$filaId] ?? '')) ?: null,
            ]);
        }
        (new PiezaInventario())->resincronizarSiDadaDeAlta($id);

        // Se reescriben enteros, pero solo si la sección venía en el POST:
        // el modal no la manda, y sin este guardián un guardado desde ahí
        // vaciaría las pruebas de la placa por no tener dónde volver a
        // escribirlas.
        if ($tieneCampo('pregunta') || $tieneCampo('respuesta')) {
            $this->placaPruebaModel->where('placa_id', $id)->delete();
            $preguntas  = (array) $this->request->getPost('pregunta');
            $respuestas = (array) $this->request->getPost('respuesta');
            $orden = 0;
            foreach ($preguntas as $i => $pregunta) {
                $pregunta = trim((string) $pregunta);
                if ($pregunta === '') {
                    continue;   // una fila en blanco es una fila que el usuario dejó sin usar
                }

                $this->placaPruebaModel->insert([
                    'placa_id'  => $id,
                    'pregunta'  => mb_substr($pregunta, 0, 255),
                    'respuesta' => trim((string) ($respuestas[$i] ?? '')) ?: null,
                    'orden'     => $orden++,
                ]);
            }
        }

        // Los enlaces, igual que las pruebas: se reescriben enteros, y solo
        // si venían en el POST. Una fila sin URL es una fila que el usuario
        // dejó a medias, no un enlace.
        if ($tieneCampo('enlace_url') || $tieneCampo('enlace_titulo')) {
            $this->placaEnlaceModel->where('placa_id', $id)->delete();
            $urls    = (array) $this->request->getPost('enlace_url');
            $titulos = (array) $this->request->getPost('enlace_titulo');
            $orden = 0;
            foreach ($urls as $i => $url) {
                $url = $this->aUrl($url);
                if ($url === null) {
                    continue;
                }

                $this->placaEnlaceModel->insert([
                    'placa_id' => $id,
                    'url'      => $url,
                    'titulo'   => mb_substr(trim((string) ($titulos[$i] ?? '')), 0, 150) ?: null,
                    'orden'    => $orden++,
                ]);
            }
        }

        if ($this->request->isAJAX()) {
            // El modal se queda donde está: lo que devuelve esto es lo justo
            // para repintar la tarjeta de detrás (nombre y veredicto) sin
            // recargar el histórico entero.
            $placa = $this->placaModel->find($id);
            $piezasActuales = $this->piezasDeLaPlaca($id);
            // Las cantidades acaban de cambiar (el "Copias" de cada fila),
            // así que el reparto de antes de guardar ya no vale.
            $reparto  = $this->repartoLegible($piezasActuales);
            $sinMedir = $this->itemsParaEmpaquetar($piezasActuales)['sinMedir'];

            return $this->response->setJSON([
                'ok'        => true,
                'nombre'    => $placa['nombre'],
                'veredicto' => $placa['veredicto'],
                'resumen'   => $this->resumenDeBitacora($id, $placa),
                'reparto'   => $reparto,
                'sinMedir'  => $sinMedir,
                // Repintado del sidebar de reparto en la pantalla completa de
                // edición (el modal no lo tiene, así que ignora esta clave).
                // Ver _bitacora_reparto.php y el submit en _bitacora_js.php.
                'repartoHtml' => view('piezas/_bitacora_reparto', [
                    'placa'             => $placa,
                    'piezas'            => $piezasActuales,
                    'reparto'           => $reparto,
                    'sinMedir'          => $sinMedir,
                    'sugerenciaReparto' => $this->filasFueraDeLaPrimeraPlaca($piezasActuales),
                ]),
            ]);
        }

        // Se queda en la misma pantalla (fase 49): guardar no es "terminar y
        // salir a ver el resultado", es una acción suelta más mientras se
        // sigue editando — igual que ya pasaba en el modal antes de que
        // pasara a ser de solo lectura.
        return redirect()->to(site_url('piezas/placa/' . $id . '/bitacora/editar'))
            ->with('success', 'Bitácora guardada.');
    }

    /**
     * Da de alta / recuadra en existencias todo lo servible de esta placa
     * (copias − fallidas de cada línea). Re-ejecutable: no apila movimientos
     * en el registro, reajusta los que ya hay (una fila por línea de placa)
     * y borra la que se quede a cero. Ver App\Services\PiezaInventario.
     */
    public function inventarioSincronizar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.'])
                : redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        if ($placa['inventario_en_recuento'] !== null) {
            $mensaje = 'Esta placa ya está contada en el recuento: desmárcala antes de darla de alta.';

            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje])
                : redirect()->back()->with('error', $mensaje);
        }

        $caja = (string) $this->request->getPost('caja');
        $caja = isset(PiezaInventario::CAJAS[$caja]) ? $caja : 'ultimas';
        $r = (new PiezaInventario())->sincronizarPlaca($id, $caja);

        $mensaje = sprintf(
            'Inventario actualizado: %d alta(s), %d ajuste(s), %d retirada(s) · %d unidades servibles.%s',
            $r['altas'],
            $r['ajustes'],
            $r['retiradas'],
            $r['unidades'],
            $r['altas'] > 0 ? ' Las nuevas van a «' . PiezaInventario::CAJAS[$caja] . '».' : ''
        );

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'ok'      => true,
                'mensaje' => $mensaje,
                'html'    => $this->panelInventarioHtml($this->placaModel->find($id)),
            ]);
        }

        return redirect()->back()->with('success', $mensaje);
    }

    /** Quita del inventario todo lo que aportaba esta placa. */
    public function inventarioDesvincular(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.'])
                : redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        $n = (new PiezaInventario())->desvincularPlaca($id);
        $mensaje = $n . ' movimiento(s) de esta placa quitados del inventario.';

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'ok'      => true,
                'mensaje' => $mensaje,
                'html'    => $this->panelInventarioHtml($this->placaModel->find($id)),
            ]);
        }

        return redirect()->back()->with('success', $mensaje);
    }

    /** Marca / desmarca una placa como ya contada en un recuento a mano. */
    public function inventarioRecuento(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.'])
                : redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }
        if ($placa['inventario_en_recuento'] === null && $placa['inventario_sincronizado_en'] !== null) {
            $mensaje = 'Esta placa ya está dada de alta: quítala del inventario antes de marcarla como contada.';

            return $this->request->isAJAX()
                ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje])
                : redirect()->back()->with('error', $mensaje);
        }

        $marcar = $placa['inventario_en_recuento'] === null;
        $this->placaModel->update($id, ['inventario_en_recuento' => $marcar ? date('Y-m-d H:i:s') : null]);
        $mensaje = $marcar ? 'Placa marcada como contada en el recuento.' : 'Placa desmarcada del recuento.';

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'ok'      => true,
                'mensaje' => $mensaje,
                'html'    => $this->panelInventarioHtml($this->placaModel->find($id)),
            ]);
        }

        return redirect()->back()->with('success', $mensaje);
    }

    public function recuentoPlacasSinInventario()
    {
        $ids = array_column($this->placasSinInventario()['placas'], 'id');
        if ($ids !== []) {
            $this->placaModel->whereIn('id', $ids)->set('inventario_en_recuento', date('Y-m-d H:i:s'))->update();
        }

        return redirect()->to(site_url('piezas/estadisticas'))
            ->with('success', count($ids) . ' placa(s) marcadas como contadas en el recuento.');
    }

    /** Repinta el panel de inventario/colocación de una placa (ver _bitacora_inventario.php). */
    private function panelInventarioHtml(array $placa): string
    {
        $piezas = $this->piezasDeLaPlaca((int) $placa['id']);
        $colocacion = $this->colocacionDePlaca($piezas);

        return view('piezas/_bitacora_inventario', [
            'placa'            => $placa,
            'colocacion'       => $colocacion['filas'],
            'colocacionHuecos' => $colocacion['huecosDisponibles'],
        ]);
    }

    /**
     * Piezas candidatas a añadir a una bitácora ya guardada: busca por
     * nombre de familia, nombre de variante o SKU, y para cada variante que
     * encaje ofrece la misma versión que ofrecería la Galería (validada, o
     * si no la más reciente para imprimir) — así lo que se añade aquí es
     * justo lo que se habría podido llevar desde allí.
     */
    public function piezaBuscar()
    {
        $q = trim((string) $this->request->getGet('q'));
        if (mb_strlen($q) < 2) {
            return $this->response->setJSON(['resultados' => []]);
        }

        $familiasQueEncajan = $this->familiaModel->where('borrado_en', null)->like('nombre', $q)->findAll();
        $idsFamilia = array_column($familiasQueEncajan, 'id') ?: [0];

        $variantes = $this->varianteModel->where('borrado_en', null)
            ->groupStart()
                ->like('nombre', $q)
                ->orLike('sku', $q)
                ->orWhereIn('familia_id', $idsFamilia)
            ->groupEnd()
            ->orderBy('nombre')
            ->findAll(30);

        $resultados = [];
        foreach ($variantes as $variante) {
            $version = $this->versionParaImprimir((int) $variante['id']);
            if (!$version) {
                continue;   // sin versión validada ni para imprimir, no hay STL que meter en la placa
            }

            $familia = $this->familiaModel->find($variante['familia_id']);
            $resultados[] = [
                'version_id' => (int) $version['id'],
                'texto'      => ($familia['nombre'] ?? '?') . ' - ' . $variante['nombre']
                    . ' · v' . sprintf('%03d', (int) $version['numero']),
                'miniatura'  => $this->fotosDe($version, $variante)['miniatura'],
            ];

            if (count($resultados) >= 15) {
                break;
            }
        }

        return $this->response->setJSON(['resultados' => $resultados]);
    }

    /**
     * Añade una pieza suelta a una placa ya guardada, sin pasar por el
     * carrito de la Galería: para corregir un olvido (spec: pedido del
     * usuario) sin tener que borrar la placa y volver a montarla entera. Si
     * esa versión ya estaba en la placa, suma cantidad en vez de duplicar la
     * fila — mismo criterio que ya usa deshacerReparto al juntar filas
     * gemelas.
     */
    public function bitacoraPiezaAgregar(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.']);
        }

        $versionId = (int) $this->request->getPost('version_id');
        $version = $versionId ? $this->versionModel->find($versionId) : null;
        if (!$version) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => 'Esa pieza ya no existe.']);
        }

        $cantidad = max(1, (int) $this->request->getPost('cantidad') ?: 1);

        $existente = $this->placaVersionModel->where('placa_id', $id)->where('version_id', $versionId)->first();
        if ($existente) {
            $this->placaVersionModel->update((int) $existente['id'], [
                'cantidad' => (int) $existente['cantidad'] + $cantidad,
            ]);
        } else {
            $this->placaVersionModel->insert([
                'placa_id'   => $id,
                'version_id' => $versionId,
                'cantidad'   => $cantidad,
            ]);
        }
        (new PiezaInventario())->resincronizarSiDadaDeAlta($id);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Quita una pieza de la bitácora: para cuando se metió por error y no
     * hace falta rehacer la placa entera para sacarla. Se comprueba que la
     * fila sea de esta placa antes de tocarla —igual que en
     * bitacoraGuardar— para que un id ajeno en la URL no pueda borrar la
     * fila de otra placa.
     */
    public function bitacoraPiezaQuitar(int $id, int $filaId)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.']);
        }

        $fila = $this->placaVersionModel->where('placa_id', $id)->find($filaId);
        if (!$fila) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa pieza ya no está en esta placa.']);
        }

        // La fila se va con sus capturas: cascada de FK para el registro,
        // pero el fichero de cada foto hay que apartarlo a mano.
        foreach ($this->placaVersionImagenModel->where('placa_version_id', $filaId)->findAll() as $imagen) {
            if (!empty($imagen['ruta_imagen'])) {
                $this->almacen->aPapelera($imagen['ruta_imagen']);
            }
            $this->publicas->retirar($imagen['hash_imagen'] ?? null);
        }

        $inventario = new PiezaInventario();
        $antes      = $inventario->variantesDePlaca($id);
        $this->placaVersionModel->delete($filaId);
        $inventario->resincronizarSiDadaDeAlta($id, $antes);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Pasa una pieza de la placa a la última versión para imprimir de su
     * variante. Solo en placas sin imprimir: en una impresa lo que salió fue
     * la versión vieja, y cambiarla falsearía el registro.
     */
    public function bitacoraPiezaActualizar(int $id, int $filaId)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.']);
        }
        if ($placa['impresa_en']) {
            return $this->response->setStatusCode(409)->setJSON(['ok' => false, 'mensaje' => 'Esta placa ya está impresa: sus versiones no se cambian.']);
        }

        $fila = $this->placaVersionModel->where('placa_id', $id)->find($filaId);
        if (!$fila) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa pieza ya no está en esta placa.']);
        }

        $cambio = $this->actualizarFilaDePlaca($fila);

        return $this->response->setJSON(['ok' => true, 'cambio' => $cambio]);
    }

    /** Lo mismo que bitacoraPiezaActualizar(), para todas las piezas de la placa a la vez. */
    public function bitacoraActualizarVersiones(int $id)
    {
        $placa = $this->placaModel->find($id);
        if (!$placa) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Esa placa ya no existe.']);
        }
        if ($placa['impresa_en']) {
            return $this->response->setStatusCode(409)->setJSON(['ok' => false, 'mensaje' => 'Esta placa ya está impresa: sus versiones no se cambian.']);
        }

        $cambios = [];
        foreach ($this->placaVersionModel->where('placa_id', $id)->orderBy('id')->findAll() as $fila) {
            // Releída: una fusión anterior en esta misma vuelta puede haberla borrado.
            $fila = $this->placaVersionModel->find((int) $fila['id']);
            if ($fila && ($cambio = $this->actualizarFilaDePlaca($fila)) !== null) {
                $cambios[] = $cambio;
            }
        }

        return $this->response->setJSON(['ok' => true, 'cambios' => $cambios]);
    }

    /**
     * Cambia la versión de una fila de placa a la última para imprimir. Se
     * cambia la fila en sitio, así conserva copias, fallidas, notas y
     * capturas. Si la versión nueva ya tenía su propia fila en la placa, se
     * juntan sumando — mismo criterio que placaDeshacerReparto().
     *
     * @return string|null "v003 → v004", o null si ya estaba al día
     */
    private function actualizarFilaDePlaca(array $fila): ?string
    {
        $version = $this->versionModel->find((int) $fila['version_id']);
        $nueva = $version ? $this->versionMasNuevaQue($version) : null;
        if (!$nueva) {
            return null;
        }

        $gemela = $this->placaVersionModel->where('placa_id', $fila['placa_id'])
            ->where('version_id', $nueva['id'])->first();

        if ($gemela) {
            $notas = array_filter([trim((string) $gemela['notas']), trim((string) $fila['notas'])], 'strlen');
            $this->placaVersionModel->update((int) $gemela['id'], [
                'cantidad' => (int) $gemela['cantidad'] + (int) $fila['cantidad'],
                'fallidas' => (int) ($gemela['fallidas'] ?? 0) + (int) ($fila['fallidas'] ?? 0),
                'notas'    => mb_substr(implode(' · ', array_unique($notas)), 0, 500) ?: null,
            ]);
            $this->placaVersionImagenModel->where('placa_version_id', $fila['id'])
                ->set(['placa_version_id' => $gemela['id']])->update();
            $this->placaVersionModel->delete((int) $fila['id']);
        } else {
            $this->placaVersionModel->update((int) $fila['id'], ['version_id' => $nueva['id']]);
        }

        return sprintf('v%03d → v%03d', (int) $version['numero'], (int) $nueva['numero']);
    }

    /**
     * Una URL tal y como se pega desde el navegador: a veces con esquema y a
     * veces sin él ("drive.google.com/..."). Se le pone https:// delante en
     * vez de rechazarla — lo contrario sería perder el enlace por una
     * formalidad. Null si no hay nada que guardar.
     */
    private function aUrl($valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        if (!preg_match('#^https?://#i', $valor)) {
            $valor = 'https://' . ltrim($valor, '/');
        }

        return mb_substr($valor, 0, 700);
    }

    /**
     * Un peso tal y como lo teclea una persona: vacío, "1234,56" o "1234.56".
     * La coma es lo que sale del teclado numérico en español y lo que muestra
     * la báscula, así que se acepta en vez de exigir punto.
     */
    private function aPeso($valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        return str_replace(',', '.', $valor);
    }

    /**
     * Una duración tal y como se lee de la pantalla del laminador o de la
     * impresora, a minutos: "2h 35", "2:35", "2h", "155" o "155 min" valen
     * todos. Se guarda en minutos porque el interés de estos tres campos
     * (estimado, previsto, real) está en restarlos entre sí, y para eso hay
     * que poder hacer cuentas — no en volver a enseñar el texto tal cual.
     */
    private function aMinutos($valor): ?int
    {
        $valor = strtolower(trim((string) $valor));
        if ($valor === '') {
            return null;
        }

        // "2:35" y "2h35" son la misma cosa escrita de dos maneras.
        if (preg_match('/^(\d+)\s*(?::|h)\s*(\d*)/', $valor, $m)) {
            return (int) $m[1] * 60 + (int) ($m[2] === '' ? 0 : $m[2]);
        }

        if (preg_match('/(\d+)/', $valor, $m)) {
            return (int) $m[1];   // un número suelto son minutos
        }

        return null;
    }

    /**
     * Las piezas de una placa ya resueltas (familia, variante, versión, si el
     * STL sigue estando, miniatura), compartido por el histórico y por las dos
     * pantallas de la bitácora.
     */
    private function piezasDeLaPlaca(int $placaId): array
    {
        $lista = [];
        foreach ($this->placaVersionModel->where('placa_id', $placaId)->orderBy('id')->findAll() as $fila) {
            $version = $this->versionModel->find($fila['version_id']);
            if (!$version) {
                continue;
            }

            $variante = $this->varianteModel->find($version['variante_id']);
            $lista[] = [
                'fila'       => $fila,
                'version'    => $version,
                'variante'   => $variante,
                'familia'    => $variante ? $this->familiaModel->find($variante['familia_id']) : null,
                'disponible' => $this->servicio->stlsConFicheroDe((int) $version['id']) !== [],
                'miniatura'  => $variante ? $this->fotosDe($version, $variante)['miniatura'] : null,
                'imagenes'   => $this->placaVersionImagenModel->where('placa_version_id', $fila['id'])
                    ->orderBy('orden')->orderBy('id')->findAll(),
            ];
        }

        return $lista;
    }

    /**
     * De la lista de piezasDeLaPlaca() a items sueltos para
     * PiezaEmpaquetadoService::repartir(): una unidad física por copia (la
     * "cantidad" de la fila multiplica) y por cada trozo de STL que tenga la
     * versión — un STL sin medir no entra, y se cuenta aparte para poder
     * avisar de que el cálculo no es completo.
     *
     * @return array{items: list<array>, sinMedir: int}
     */
    private function itemsParaEmpaquetar(array $piezas): array
    {
        $items = [];
        $sinMedir = 0;

        foreach ($piezas as $p) {
            if (!$p['version']) {
                continue;
            }
            $cantidad = max(1, (int) $p['fila']['cantidad']);
            $etiquetaBase = $p['familia'] && $p['variante']
                ? $p['familia']['nombre'] . ' - ' . $p['variante']['nombre']
                : '(pieza borrada)';

            foreach ($this->servicio->stlsDe((int) $p['version']['id']) as $stl) {
                if (!$stl['ancho_mm'] || !$stl['fondo_mm']) {
                    $sinMedir++;
                    continue;
                }

                $etiqueta = $etiquetaBase . (mb_strtolower($stl['nombre']) === 'completo' ? '' : ' · ' . $stl['nombre']);
                for ($i = 0; $i < $cantidad; $i++) {
                    $items[] = [
                        'etiqueta'     => $etiqueta,
                        // Sin el trozo: es como se agrupa el desglose por
                        // placa (una copia entera, no un trozo suelto).
                        'etiquetaBase' => $etiquetaBase,
                        'ancho'    => (float) $stl['ancho_mm'],
                        'fondo'    => (float) $stl['fondo_mm'],
                        'filaId'   => (int) $p['fila']['id'],
                        // Qué copia de esa fila es (0, 1, 2... hasta cantidad-1):
                        // los trozos de una misma copia comparten índice, así se
                        // puede saber luego cuántas copias COMPLETAS caen fuera
                        // de la primera placa, no solo cuántos trozos sueltos —
                        // spec: mover una fila entera cuando solo sobraba una
                        // copia de tres movía de más.
                        'copia'    => $i,
                    ];
                }
            }
        }

        return ['items' => $items, 'sinMedir' => $sinMedir];
    }

    /**
     * Cuántas COPIAS de cada fila sobrarían de la primera placa, según
     * PiezaEmpaquetadoService — para preseleccionar "Repartir en otra placa"
     * con la cantidad justa, no la fila entera. Si una fila tiene 3 copias y
     * solo 1 no cabe en la primera placa, aquí sale 1 — mover las 3 movería
     * cuadrículas de más y el reparto real ya no cuadraría con el calculado.
     *
     * Una copia cuenta como "fuera" si CUALQUIERA de sus trozos de STL cayó
     * en la segunda placa o posterior: los trozos de una misma copia se
     * mueven siempre juntos (son la misma pieza física, aunque se imprima
     * en partes), nunca repartidos entre dos placas.
     *
     * @return array<int, int> filaId => cantidad de copias fuera
     */
    private function filasFueraDeLaPrimeraPlaca(array $piezas): array
    {
        $bins = $this->empaquetado->repartir($this->itemsParaEmpaquetar($piezas)['items']);
        if (count($bins) <= 1) {
            return [];
        }

        $copiasFuera = []; // filaId => set de índices de copia
        foreach (array_slice($bins, 1) as $bin) {
            foreach ($bin['piezas'] as $item) {
                $copiasFuera[$item['filaId']][$item['copia']] = true;
            }
        }

        return array_map('count', $copiasFuera);
    }

    /**
     * El reparto, listo para enseñar: por cada placa que hace falta, cuántas
     * cuadrículas usa y qué piezas lleva (agrupadas por copia entera, no por
     * trozo de STL suelto — spec: "el reparto no dice cuántas piezas
     * sobran"). Aparte de PiezaEmpaquetadoService::repartir() porque ese
     * devuelve los items en bruto (uno por copia×trozo), que sirven para
     * calcular pero no para leer de un vistazo.
     *
     * @return array{
     *     bins: list<array{porcentajeUsado: float, piezas: list<array{etiqueta: string, cantidad: int}>}>,
     *     piezasPrimeraPlacaPorSuperficie: int,
     *     piezasPrimeraPlacaConMargen: int,
     *     placasPorSuperficie: int
     * }
     */
    private function repartoLegible(array $piezas): array
    {
        $items = $this->itemsParaEmpaquetar($piezas)['items'];
        $areaPlaca = PiezaEmpaquetadoService::PLACA_ANCHO_MM * PiezaEmpaquetadoService::PLACA_FONDO_MM;

        // Dos versiones del mismo cálculo por superficie (spec: enseñar las
        // dos, no solo la conservadora): sin ningún colchón (el máximo
        // teórico, "las piezas caben si se pudieran tocar entre sí") y con
        // el 10% de la placa reservado como margen de seguridad. 'bins' —
        // lo que de verdad se usa para sugerir qué mover a otra placa — sale
        // siempre de la versión con margen, la conservadora.
        $binsPorSuperficie = $this->empaquetado->repartir($items, 0.0);
        $bins = $this->empaquetado->repartir($items);

        return [
            'bins' => array_map(function (array $bin) use ($areaPlaca): array {
                $porFila = [];
                foreach ($bin['piezas'] as $item) {
                    $id = $item['filaId'];
                    $porFila[$id]['etiqueta'] = $item['etiquetaBase'];
                    $porFila[$id]['copias'][$item['copia']] = true;
                }

                return [
                    'porcentajeUsado' => $areaPlaca > 0 ? min(100, $bin['areaUsadaMm2'] / $areaPlaca * 100) : 0,
                    'piezas' => array_values(array_map(
                        static fn(array $f) => ['etiqueta' => $f['etiqueta'], 'cantidad' => count($f['copias'])],
                        $porFila
                    )),
                ];
            }, $bins),
            'piezasPrimeraPlacaPorSuperficie' => count($binsPorSuperficie[0]['piezas'] ?? []),
            'piezasPrimeraPlacaConMargen'     => count($bins[0]['piezas'] ?? []),
            'placasPorSuperficie'             => count($binsPorSuperficie),
        ];
    }

    /**
     * Nombre con el que se descarga un fichero de una versión. Lleva el SKU
     * delante cuando lo hay: es el código por el que se pide la pieza fuera
     * de Trackbitos, y es lo que la hace reconocible en la carpeta de
     * descargas o dentro del laminador, donde ya no está la ficha al lado
     * para mirarlo.
     */
    private function nombreArchivo(?array $variante, array $version, string $extension, ?string $sufijo = null): string
    {
        // La familia va incluida (igual que en las descargas del CLI, ver
        // PiezaSyncService::nombreFichero): "estandar-v001.stl" no dice de
        // qué pieza es en cuanto hay dos variantes llamadas igual, y estos
        // ficheros acaban sueltos en una carpeta de descargas o en el
        // laminador, lejos de la ficha que los explicaba.
        $familia = $variante ? $this->familiaModel->find($variante['familia_id']) : null;

        $partes = array_filter([
            $this->paraNombreDeArchivo($variante['sku'] ?? null),
            $this->paraNombreDeArchivo($familia['nombre'] ?? null),
            $this->paraNombreDeArchivo($variante['nombre'] ?? null) ?: 'variante-' . $version['variante_id'],
        ]);

        // El nombre del trozo va al final ("...-v002-brazo-izquierdo.stl"):
        // con varios STL por versión, sin él se descargarían tres ficheros
        // con el mismo nombre y el navegador los numeraría (1), (2)...
        $sufijo = $this->paraNombreDeArchivo($sufijo);

        return sprintf(
            '%s-v%03d%s.%s',
            implode('-', $partes),
            (int) $version['numero'],
            $sufijo !== '' ? '-' . $sufijo : '',
            $extension
        );
    }

    /** Deja solo lo que sobrevive intacto a cualquier sistema de ficheros. */
    private function paraNombreDeArchivo(?string $texto): string
    {
        return trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $texto), '-');
    }

    private function existenciasDeVariante(array $variante): array
    {
        $inventario = new PiezaInventario();
        $id     = (int) $variante['id'];
        $d      = $inventario->desglose([$id])[$id] ?? ['total' => 0, 'hueco' => 0, 'ultimas' => 0, 'impresas' => 0, 'pedido' => 0];
        $stock  = $d['total'];
        $minimo = (int) ($variante['stock_minimo'] ?? 0);
        $huecoId = $inventario->huecoDeVariante($id);

        $codigo = static function (?int $huecoId): ?array {
            $hueco = $huecoId ? (new PiezaHuecoModel())->find($huecoId) : null;
            if (!$hueco) {
                return null;
            }
            $estuche = (new PiezaEstucheModel())->find($hueco['estuche_id']);

            return ['id' => (int) $hueco['id'], 'codigo' => $estuche ? PiezaHuecoModel::codigoCompleto($estuche, $hueco) : $hueco['codigo']];
        };

        return [
            'stock'    => $stock,
            'minimo'   => $minimo,
            'estado'   => $stock <= 0 ? 'cero' : ($minimo > 0 && $stock < $minimo ? 'bajo' : 'ok'),
            'hueco'    => $codigo($huecoId),
            'desglose' => $d,
            'enHueco'  => $huecoId !== null ? $d['hueco'] : 0,
            'sueltas'  => $huecoId === null ? $d['hueco'] : 0,
            'ultimas'  => $d['ultimas'],
            'impresas' => $d['impresas'],
            'pedido'   => $d['pedido'],
            'partes'   => (new \App\Services\PiezaPartes())->resumenDe($id),
        ];
    }

    private function carritoActual(): array
    {
        return array_values(array_unique((array) session(self::SESION_CARRITO)));
    }

    private function carritoGuardar(array $ids): void
    {
        session()->set(self::SESION_CARRITO, array_values(array_unique($ids)));
    }

    // ---- Alta de familias y variantes ----------------------------------

    /**
     * Alta de una pieza. Se queda en el índice en vez de saltar a la ficha
     * de su variante: lo normal al empezar es dar de alta varias piezas
     * seguidas, y volver atrás cada vez sería peor que un clic de más.
     */
    public function crearFamilia()
    {
        return $this->ejecutar(
            fn() => $this->servicio->crearFamilia(
                trim((string) $this->request->getPost('nombre')),
                $this->request->getPost('notas') ?: null,
                $this->request->getPost('categoria_id') ? (int) $this->request->getPost('categoria_id') : null
            ),
            fn($creado) => site_url('piezas'),
            fn($creado) => 'Pieza "' . $creado['familia']['nombre'] . '" creada, ya lista para trabajar.'
        );
    }

    /**
     * El nombre de la pieza entera, a diferencia de `renombrarVariante`
     * (que solo toca la línea de diseño). Se edita desde la ficha, así que
     * vuelve a ella con la variante que se estaba mirando.
     */
    public function renombrarFamilia(int $familiaId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->servicio->renombrarFamilia($familiaId, (string) $this->request->getPost('nombre')),
            fn($familia) => site_url('piezas/variante/' . $varianteId),
            fn($familia) => 'Ahora se llama "' . $familia['nombre'] . '".'
        );
    }

    /**
     * "Borrar pieza" (invariante 6): no la destruye, la manda a la papelera
     * — desaparece del índice y de la galería, pero se puede restaurar
     * durante 30 días desde /piezas/papelera antes de que `piezas:purgar`
     * se la lleve de verdad.
     */
    public function borrarFamilia(int $familiaId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->borrarFamilia($familiaId),
            fn() => site_url('piezas'),
            fn($familia) => 'Pieza "' . $familia['nombre'] . '" movida a la papelera. Se puede restaurar en los próximos 30 días.'
        );
    }

    /**
     * "Borrar variante" (invariante 6, ahora también suelta): igual que
     * borrarFamilia, pero para una sola línea de diseño de la pieza — el
     * resto sigue intacto. Vuelve al índice, no a la ficha que se acaba de
     * borrar.
     */
    public function borrarVariante(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->borrarVariante($varianteId),
            fn() => site_url('piezas'),
            fn($variante) => 'Variante "' . $variante['nombre'] . '" movida a la papelera. Se puede restaurar en los próximos 30 días.'
        );
    }

    /**
     * La papelera de piezas: lo que se borró y todavía está a tiempo de
     * volver. Ordenada por fecha de borrado, la más reciente primero —
     * es la que con más probabilidad se quiere deshacer. Familias y
     * variantes sueltas se listan aparte: son dos verbos distintos
     * (`borrarFamilia`/`borrarVariante`), aunque compartan la misma idea.
     */
    public function papelera()
    {
        $variantes = $this->varianteModel
            ->where('borrado_en IS NOT NULL')
            ->orderBy('borrado_en', 'DESC')
            ->findAll();

        $nombresFamilia = [];
        if ($variantes !== []) {
            $nombresFamilia = array_column(
                $this->familiaModel->whereIn('id', array_column($variantes, 'familia_id'))->findAll(),
                'nombre',
                'id'
            );
        }
        foreach ($variantes as &$variante) {
            $variante['familia_nombre'] = $nombresFamilia[$variante['familia_id']] ?? '?';
        }
        unset($variante);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_papelera_nueva', $nueva === '1');
        }
        return view((session('piezas_papelera_nueva') !== false ? 'piezas/papelera_nueva' : 'piezas/papelera'), [
            'familias' => $this->familiaModel
                ->where('borrado_en IS NOT NULL')
                ->orderBy('borrado_en', 'DESC')
                ->findAll(),
            'variantes' => $variantes,
        ]);
    }

    /**
     * La nevera: variantes hechas pero incompletas o que no funcionan bien,
     * aparcadas fuera del índice sin ponerles fecha de caducidad —
     * distinto de la papelera, que es un aviso de borrado. Ordenada por
     * fecha de congelado, la más reciente primero.
     */
    public function nevera()
    {
        $variantes = $this->varianteModel
            ->where('congelado_en IS NOT NULL')
            ->orderBy('congelado_en', 'DESC')
            ->findAll();

        $nombresFamilia = [];
        if ($variantes !== []) {
            $nombresFamilia = array_column(
                $this->familiaModel->whereIn('id', array_column($variantes, 'familia_id'))->findAll(),
                'nombre',
                'id'
            );
        }
        foreach ($variantes as &$variante) {
            $variante['familia_nombre'] = $nombresFamilia[$variante['familia_id']] ?? '?';
        }
        unset($variante);

        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('piezas_nevera_nueva', $nueva === '1');
        }
        return view((session('piezas_nevera_nueva') !== false ? 'piezas/nevera_nueva' : 'piezas/nevera'), ['variantes' => $variantes]);
    }

    /**
     * Se llama tanto desde la ficha (congelar/descongelar sin moverse de
     * ahí) como desde /piezas/nevera (descongelar y volver al listado de la
     * nevera), así que el destino es "vuelve por donde has venido" en vez
     * de una ruta fija como en borrar/restaurar.
     */
    public function toggleCongelarVariante(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->toggleCongelarVariante($varianteId),
            fn() => previous_url(),
            fn($r) => $r['congelado_en']
                ? '"' . $r['nombre'] . '" a la nevera. Ya no aparece en el listado ni en la galería.'
                : '"' . $r['nombre'] . '" fuera de la nevera.'
        );
    }

    public function restaurarFamilia(int $familiaId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->restaurarFamilia($familiaId),
            fn() => site_url('piezas/papelera'),
            fn($familia) => 'Pieza "' . $familia['nombre'] . '" restaurada.'
        );
    }

    public function restaurarVariante(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->restaurarVariante($varianteId),
            fn() => site_url('piezas/papelera'),
            fn($variante) => 'Variante "' . $variante['nombre'] . '" restaurada.'
        );
    }

    public function crearVariante()
    {
        return $this->ejecutar(
            fn() => $this->servicio->crearVariante(
                (int) $this->request->getPost('familia_id'),
                trim((string) $this->request->getPost('nombre')),
                $this->request->getPost('notas') ?: null
            ),
            fn($variante) => site_url('piezas/variante/' . $variante['id']),
            fn($variante) => 'Variante "' . $variante['nombre'] . '" creada, con su rama inicial abierta.'
        );
    }

    /**
     * Renombrar la variante. El aviso del mensaje no es adorno: el cliente
     * se refiere a las variantes por nombre, así que el comando que el
     * usuario tenga apuntado deja de valer en cuanto esto cambia.
     */
    public function renombrarVariante(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->renombrarVariante($varianteId, (string) $this->request->getPost('nombre')),
            fn($variante) => site_url('piezas/variante/' . $variante['id']),
            fn($variante) => 'Ahora se llama "' . $variante['nombre'] . '". Desde el script, llámala por ese nombre.'
        );
    }

    /**
     * Notas de la pieza entera. Se edita desde la ficha de la variante que
     * se estaba mirando, así que vuelve a ella.
     */
    public function editarNotasFamilia(int $familiaId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->servicio->actualizarNotasFamilia($familiaId, $this->request->getPost('notas')),
            fn($familia) => site_url('piezas/variante/' . $varianteId),
            fn($familia) => 'Notas de la pieza guardadas.'
        );
    }

    /**
     * Notas de esta línea de diseño (variante).
     */
    public function editarNotasVariante(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->actualizarNotasVariante($varianteId, $this->request->getPost('notas')),
            fn($variante) => site_url('piezas/variante/' . $variante['id']),
            fn($variante) => 'Notas de la variante guardadas.'
        );
    }

    /**
     * Advertencia y tareas pendientes de la pieza, las dos juntas: es el
     * modal del índice ("un icono para escribir tareas y mostrarlas"), así
     * que por defecto se vuelve al índice. Desde la ficha de la variante
     * (volver=ficha) se vuelve a ella.
     */
    public function editarTareasVariante(int $varianteId)
    {
        $volverAFicha = $this->request->getPost('volver') === 'ficha';

        return $this->ejecutar(
            fn() => $this->servicio->actualizarTareasVariante(
                $varianteId,
                $this->request->getPost('tareas'),
                $this->request->getPost('advertencia')
            ),
            fn($variante) => $volverAFicha
                ? site_url('piezas/variante/' . $variante['id'])
                : site_url('piezas'),
            fn($variante) => 'Tareas de la pieza guardadas.'
        );
    }

    /**
     * Enlace al máster de máxima calidad (Drive u otro sitio fuera del
     * tracker), no un fichero: aquí solo se guarda dónde está.
     */
    public function editarEnlaceOriginal(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->actualizarEnlaceOriginal($varianteId, $this->request->getPost('enlace_original')),
            fn($variante) => site_url('piezas/variante/' . $variante['id']),
            fn($variante) => $variante['enlace_original']
                ? 'Enlace al original guardado.'
                : 'Enlace al original quitado.'
        );
    }

    public function derivarVariante(int $versionId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->derivarVariante(
                $versionId,
                trim((string) $this->request->getPost('nombre')),
                $this->request->getPost('notas') ?: null
            ),
            fn($variante) => site_url('piezas/variante/' . $variante['id']),
            fn($variante) => 'Variante "' . $variante['nombre'] . '" derivada. Empieza su propia numeración desde v001.'
        );
    }

    /**
     * "Independizar": saca la variante a una pieza nueva (se mueve, no se
     * copia) junto con las descendientes marcadas. Ver
     * PiezaService::independizarVariante.
     */
    public function independizarVariante(int $varianteId)
    {
        $categoria = $this->request->getPost('categoria_id');

        return $this->ejecutar(
            fn() => $this->servicio->independizarVariante(
                $varianteId,
                (string) $this->request->getPost('nombre'),
                $categoria === null || $categoria === '' ? null : (int) $categoria,
                (array) ($this->request->getPost('arrastrar') ?? [])
            ),
            fn($r) => site_url('piezas/variante/' . $r['variante']['id']),
            fn($r) => 'Ahora es la pieza "' . $r['familia']['nombre'] . '" (variante "base")'
                . ($r['arrastradas'] ? ', con ' . $r['arrastradas'] . ' variante' . ($r['arrastradas'] === 1 ? '' : 's') . ' derivada' . ($r['arrastradas'] === 1 ? '' : 's') : '')
                . '. Desde el script, vuelve a bajarla para que la carpeta coja el nombre nuevo.'
        );
    }

    /**
     * "Compuesta de": anota que la escena de esta variante también incluía
     * la versión de otra pieza — un torso modelado con el brazo ya hecho al
     * lado, un "Mini playmobil" que es varias piezas de cuerpo juntas.
     * Puramente informativo, aparte de derivarVariante (spec 11.1 ampliado).
     */
    public function declararComponente(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->declararComponente(
                $varianteId,
                (int) $this->request->getPost('version_componente_id'),
                trim((string) $this->request->getPost('notas')) ?: null
            ),
            fn() => site_url('piezas/variante/' . $varianteId),
            fn() => 'Anotado como parte de esta pieza.'
        );
    }

    public function quitarComponente(int $composicionId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->servicio->quitarComponente($composicionId),
            fn() => site_url('piezas/variante/' . $varianteId),
            fn() => 'Quitado de la lista.'
        );
    }

    // ---- Verbos sobre la variante y sus versiones -----------------------

    public function promocionar(int $varianteId)
    {
        return $this->ejecutar(
            fn() => $this->servicio->promocionar(
                $varianteId,
                trim((string) $this->request->getPost('cambio')),
                $this->request->getPost('medidas') ?: null
            ),
            fn($version) => site_url('piezas/variante/' . $varianteId),
            // Spec 7.3: promocionar cierra un ciclo, y la confirmación tiene
            // que dejarlo ver — número, fecha y la rama nueva ya abierta.
            fn($version) => sprintf(
                'v%03d promocionada el %s. Rama nueva abierta: %s.',
                (int) $version['numero'],
                date('d/m/Y H:i', strtotime($version['promocionada_en'])),
                $this->ramaModel->nombre($this->ramaModel->abiertaDe($varianteId) ?? [])
            ) . ($version['superadas_en_edicion'] === [] ? '' : sprintf(
                ' Descartadas por superadas en edición: %s.',
                implode(', ', array_map(static fn(int $n) => sprintf('v%03d', $n), $version['superadas_en_edicion']))
            ))
        );
    }

    public function marcarImpresa(int $versionId)
    {
        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->marcarImpresa($versionId, $this->request->getPost('params_impresion') ?: null),
            fn($version) => sprintf('v%03d marcada como impresa. Cuando la juzgues: validar o descartar.', (int) $version['numero'])
        );
    }

    public function validar(int $versionId)
    {
        // Desde "Revisar impresiones" (agrupado por pieza): validar esta y
        // descartar a la vez las hermanas sin juzgar que vengan marcadas.
        $descartar = (array) ($this->request->getPost('descartar') ?? []);
        if ($descartar !== []) {
            return $this->verboDeVersion(
                $versionId,
                fn() => $this->servicio->validarDescartandoHermanas($versionId, $this->request->getPost('resultado') ?: null, $descartar),
                fn($version) => sprintf(
                    'v%03d es ahora la versión buena. %d versión(es) hermana(s) descartada(s).',
                    (int) $version['numero'],
                    count($version['descartadas'])
                )
            );
        }

        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->validar($versionId, $this->request->getPost('resultado') ?: null),
            fn($version) => sprintf('v%03d es ahora la versión buena. La anterior pasó a superada.', (int) $version['numero'])
        );
    }

    public function descartar(int $versionId)
    {
        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->descartar($versionId, trim((string) $this->request->getPost('resultado'))),
            fn($version) => sprintf('v%03d descartada. Se conserva con el motivo: nada se borra.', (int) $version['numero'])
        );
    }

    /**
     * Deshacer un botón mal pulsado (impresa/descartada/validada ->
     * borrador). El mensaje se elige antes de tocar nada: después ya está
     * en borrador y no se sabría de dónde venía.
     */
    public function deshacer(int $versionId)
    {
        $antes = $this->versionModel->find($versionId);
        $desde = $antes['estado'] ?? '';

        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->devolverABorrador($versionId),
            fn($version) => sprintf(
                match ($desde) {
                    'descartada' => 'Descarte deshecho: v%03d vuelve a borrador, sin el motivo. Márcala impresa cuando toque.',
                    'validada'   => 'Validación deshecha: v%03d vuelve a borrador, sin el resultado. Si reemplazaba a una '
                        . 'versión "superada", esa no se restaura sola.',
                    default      => 'v%03d vuelve a borrador. Los parámetros de impresión se han borrado: vuelve a marcarla impresa con los buenos.',
                },
                (int) $version['numero']
            )
        );
    }

    public function devolverATrabajo(int $versionId)
    {
        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->devolverATrabajo($versionId, (bool) $this->request->getPost('abandonar_rama')),
            fn($version) => 'Rama nueva abierta. La versión no se ha tocado: se trabaja encima, nunca sobre ella.'
        );
    }

    /**
     * La válvula de escape (spec 4.4): solo vive aquí, en la web, y solo
     * para cuando la máquina que tiene la copia ya no puede devolverla. No
     * es un atajo, y por eso exige motivo escrito y queda marcada distinto
     * de un cierre con prueba.
     */
    public function forzarCierre(int $descargaId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->sync->forzarCierre($descargaId, (string) $this->request->getPost('motivo')),
            fn($resultado) => site_url('piezas/variante/' . $varianteId),
            fn($resultado) => 'Descarga cerrada a la fuerza. Queda registrada como cierre sin prueba, con tu motivo.'
        );
    }

    /**
     * La misma válvula de escape, para una sesión que nunca pasó por una
     * descarga ("abrir" en variante estrenada, o el reabrir-sola de
     * "subir"): si el disco que la abrió desaparece, esto es lo único que
     * puede liberar el bloqueo (invariante 3).
     */
    public function forzarCierreSesion(int $sesionId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->sync->forzarCierreSesion($sesionId, (string) $this->request->getPost('motivo')),
            fn($resultado) => site_url('piezas/variante/' . $varianteId),
            fn($resultado) => 'Sesión cerrada a la fuerza. Queda registrada como cierre sin prueba, con tu motivo.'
        );
    }

    /**
     * Aparta a mano el .blend de una sesión ya cerrada (de la rama actual o
     * de una ya cerrada por una versión antigua) — libera el sitio en disco
     * sin perder el registro de que existió.
     */
    public function descartarFicheroSesion(int $sesionId)
    {
        $varianteId = (int) $this->request->getPost('variante_id');

        return $this->ejecutar(
            fn() => $this->servicio->descartarFicheroSesion($sesionId, (string) $this->request->getPost('motivo')),
            fn($resultado) => site_url('piezas/variante/' . $varianteId),
            fn($resultado) => 'Fichero apartado a la papelera. La sesión sigue en el historial, sin ocupar sitio.'
        );
    }

    /**
     * Purga de golpe todas las sesiones (sin purgar todavía) de la rama que
     * llevó a esta versión. Validar y descartar ya no lo hacen solas — es
     * una decisión aparte, a conveniencia, desde el historial de la versión.
     */
    public function purgarSesionesVersion(int $versionId)
    {
        return $this->verboDeVersion(
            $versionId,
            fn() => $this->servicio->purgarSesionesDe($versionId),
            fn($n) => $n > 0
                ? sprintf('%d sesión(es) purgada(s): sus .blend se apartaron a la papelera.', $n)
                : 'No había ninguna sesión pendiente de purgar.'
        );
    }

    // ---- Imágenes: referencias (familia) y renders (versión) ------------

    public function subirReferencia(int $varianteId)
    {
        $variante = $this->varianteModel->find($varianteId);
        if (!$variante) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa variante no existe.');
        }

        $familiaId = (int) $variante['familia_id'];

        return $this->ejecutar(
            function () use ($familiaId, $varianteId) {
                $extension = $this->validarImagen($this->request->getFile('imagen'));

                $id = $this->referenciaModel->insert([
                    'familia_id'  => $familiaId,
                    'variante_id' => $varianteId,
                    'ruta_imagen' => '',
                    'notas'       => trim((string) $this->request->getPost('notas')) ?: null,
                    'subida_en'   => date('Y-m-d H:i:s'),
                ], true);
                if (!$id) {
                    // Sin esto, un id=false se cuela como 0 en la ruta de
                    // fichero (PHP no tiene strict_types aquí) y se guarda
                    // un fichero huérfano antes de que reviente el update.
                    throw new RuntimeException('No se pudo registrar la referencia: ' . implode(' ', $this->referenciaModel->errors()));
                }

                $ruta = $this->almacen->rutaReferencia($familiaId, $id, $extension);
                $this->almacen->guardar($this->request->getFile('imagen')->getTempName(), $ruta);
                $hash = $this->almacen->hash($ruta);

                $this->referenciaModel->update($id, [
                    'ruta_imagen'  => $ruta,
                    'hash_imagen'  => $hash,
                    'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                ]);

                $this->publicarCopias($ruta, $hash);

                return $varianteId;
            },
            fn() => site_url('piezas/variante/' . $varianteId),
            fn() => 'Referencia añadida.'
        );
    }

    /**
     * Imágenes de referencia de los pedidos donde esta variante va como
     * línea directa (`piezas_pedidos_lineas.variante_id`), cada una con
     * `ya_copiada` si su hash ya está entre las referencias de la variante.
     */
    private function imagenesDePedidosDe(int $varianteId): array
    {
        $imagenes = $this->pedidoImagenModel
            ->select('piezas_pedido_imagenes.*')
            ->whereIn('pedido_id', static function ($b) use ($varianteId) {
                return $b->select('pedido_id')->from('piezas_pedidos_lineas')->where('variante_id', $varianteId);
            })
            ->orderBy('pedido_id', 'DESC')->orderBy('orden')->orderBy('id')
            ->findAll();
        if (!$imagenes) {
            return [];
        }

        $variante = $this->varianteModel->find($varianteId);
        $hashes = array_filter(array_column(
            $this->referenciaModel->deVariante((int) $variante['familia_id'], $varianteId),
            'hash_imagen'
        ));
        foreach ($imagenes as &$imagen) {
            $imagen['ya_copiada'] = in_array($imagen['hash_imagen'], $hashes, true);
        }
        unset($imagen);

        return $imagenes;
    }

    /**
     * Copia (no enlaza) imágenes de un pedido como referencias de la
     * variante, solo de pedidos donde la variante va como línea directa.
     * Copia por lo mismo que PendientesController::copiarReferencias: la
     * imagen del pedido se puede borrar en cualquier momento y la
     * referencia de la pieza tiene que seguir existiendo. Las que ya están
     * (mismo hash) se saltan, para no duplicarlas por darle dos veces.
     */
    public function copiarReferenciasDePedido(int $varianteId)
    {
        $variante = $this->varianteModel->find($varianteId);
        if (!$variante) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa variante no existe.');
        }

        $familiaId = (int) $variante['familia_id'];
        $ids       = array_map('intval', (array) $this->request->getPost('imagenes'));

        return $this->ejecutar(
            function () use ($familiaId, $varianteId, $ids) {
                $disponibles = array_column($this->imagenesDePedidosDe($varianteId), null, 'id');
                $elegidas    = array_intersect_key($disponibles, array_flip($ids));
                if (!$elegidas) {
                    throw new RuntimeException('No has elegido ninguna imagen de sus pedidos.');
                }

                $copiadas = 0;
                foreach ($elegidas as $imagen) {
                    if ($imagen['ya_copiada'] || !$this->almacen->existe($imagen['ruta_imagen'])) {
                        continue;
                    }

                    $id = $this->referenciaModel->insert([
                        'familia_id'  => $familiaId,
                        'variante_id' => $varianteId,
                        'ruta_imagen' => '',
                        'notas'       => trim('Desde pedido #' . (int) $imagen['pedido_id'] . ' ' . ($imagen['notas'] ?? '')),
                        'subida_en'   => date('Y-m-d H:i:s'),
                    ], true);
                    if (!$id) {
                        throw new RuntimeException('No se pudo registrar la referencia: ' . implode(' ', $this->referenciaModel->errors()));
                    }

                    $extension = pathinfo($imagen['ruta_imagen'], PATHINFO_EXTENSION);
                    $ruta = $this->almacen->rutaReferencia($familiaId, $id, $extension);
                    $this->almacen->copiar($imagen['ruta_imagen'], $ruta);

                    $this->referenciaModel->update($id, [
                        'ruta_imagen'  => $ruta,
                        'hash_imagen'  => $imagen['hash_imagen'],
                        'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                    ]);

                    $this->publicarCopias($ruta, $imagen['hash_imagen']);
                    $copiadas++;
                }

                return $copiadas;
            },
            fn() => site_url('piezas/variante/' . $varianteId),
            fn(int $n) => match ($n) {
                0       => 'Esas imágenes ya estaban entre las referencias.',
                1       => 'Referencia copiada del pedido.',
                default => "{$n} referencias copiadas del pedido.",
            }
        );
    }

    /**
     * A dónde volver tras borrar una referencia. Si tiene `variante_id`
     * (subida tras este cambio) se sabe sin más; las de antes (compartidas,
     * sin variante) siguen dependiendo del campo oculto del formulario —
     * comprobando que la variante indicada sea de la misma familia, para que
     * no se convierta en un redirector a cualquier sitio.
     */
    private function vueltaALaFicha(int $familiaId): string
    {
        $varianteId = (int) $this->request->getPost('volver_a_variante');
        $variante   = $varianteId ? $this->varianteModel->find($varianteId) : null;

        return ($variante && (int) $variante['familia_id'] === $familiaId)
            ? site_url('piezas/variante/' . $varianteId)
            : site_url('piezas');
    }

    public function borrarReferencia(int $id)
    {
        $referencia = $this->referenciaModel->find($id);
        if (!$referencia) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa referencia no existe.');
        }

        // Invariante 6 en espíritu: el fichero se aparta, no se destruye —
        // el registro de la referencia sí se quita, porque a diferencia de
        // una sesión o una versión no es parte del histórico de trabajo.
        $destino = !empty($referencia['variante_id'])
            ? site_url('piezas/variante/' . $referencia['variante_id'])
            : $this->vueltaALaFicha((int) $referencia['familia_id']);

        $this->almacen->aPapelera($referencia['ruta_imagen']);
        $this->publicas->retirar($referencia['hash_imagen'] ?? null);
        $this->referenciaModel->delete($id);

        return redirect()->to($destino)->with('success', 'Referencia apartada a la papelera.');
    }

    /**
     * Captura de la plataforma del laminador (fase 43): de dónde partía la
     * impresión y cómo quedó orientada/soportada, no solo el resultado ya
     * curado. Una placa compleja puede necesitar varias, así que se suben
     * de una en una y se acumulan, igual que las referencias de una
     * variante — no forman parte del guardado general de la bitácora.
     */
    public function subirImagenPlaca(int $placaId)
    {
        $placa = $this->placaModel->find($placaId);
        if (!$placa) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa placa ya no existe.');
        }

        return $this->ejecutar(
            function () use ($placaId) {
                $extension = $this->validarImagen($this->request->getFile('imagen'));

                $id = $this->placaImagenModel->insert([
                    'placa_id'    => $placaId,
                    'ruta_imagen' => '',
                    'notas'       => trim((string) $this->request->getPost('notas')) ?: null,
                    'orden'       => $this->placaImagenModel->siguienteOrden($placaId),
                    'subida_en'   => date('Y-m-d H:i:s'),
                ], true);
                if (!$id) {
                    throw new RuntimeException('No se pudo registrar la imagen: ' . implode(' ', $this->placaImagenModel->errors()));
                }

                $ruta = $this->almacen->rutaPlacaImagen($placaId, $id, $extension);
                $this->almacen->guardar($this->request->getFile('imagen')->getTempName(), $ruta);
                $hash = $this->almacen->hash($ruta);

                $this->placaImagenModel->update($id, [
                    'ruta_imagen'  => $ruta,
                    'hash_imagen'  => $hash,
                    'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                ]);

                $this->publicarCopias($ruta, $hash);

                return $placaId;
            },
            fn() => site_url('piezas/placa/' . $placaId . '/bitacora/editar'),
            fn() => 'Foto añadida.'
        );
    }

    public function borrarImagenPlaca(int $id)
    {
        $imagen = $this->placaImagenModel->find($id);
        if (!$imagen) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa foto ya no existe.');
        }

        // Invariante 6 en espíritu, igual que las referencias: el fichero se
        // aparta, no se destruye; el registro sí se quita.
        $this->almacen->aPapelera($imagen['ruta_imagen']);
        $this->publicas->retirar($imagen['hash_imagen'] ?? null);
        $this->placaImagenModel->delete($id);

        return redirect()->to(site_url('piezas/placa/' . (int) $imagen['placa_id'] . '/bitacora/editar'))
            ->with('success', 'Foto apartada a la papelera.');
    }

    public function imagenPlaca(int $id)
    {
        $imagen = $this->placaImagenModel->find($id);
        if (!$imagen || !$this->almacen->existe($imagen['ruta_imagen'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->servirImagen(
            $this->almacen->absoluta($imagen['ruta_imagen']),
            $imagen['hash_imagen']
        );
    }

    /**
     * Imágenes de referencia de un pedido: lo que manda el cliente cuando aún
     * no hay pieza en el catálogo a la que colgárselas. Varias de golpe (el
     * input es múltiple, y también llegan pegadas del portapapeles), cada
     * una con el mismo alta en dos pasos que las fotos de una placa.
     */
    public function subirImagenesPedido(int $pedidoId)
    {
        if (!(new PiezaPedidoModel())->find($pedidoId)) {
            return redirect()->to(site_url('piezas/pedidos'))->with('error', 'Ese pedido ya no existe.');
        }

        return $this->ejecutar(
            function () use ($pedidoId) {
                $ficheros = array_values(array_filter(
                    $this->request->getFileMultiple('imagenes') ?? [],
                    fn($f) => $f && $f->getError() !== UPLOAD_ERR_NO_FILE
                ));
                if (!$ficheros) {
                    throw new RuntimeException('No ha llegado ninguna imagen.');
                }

                // Todas validadas antes de guardar ninguna: o entran todas o
                // ninguna, sin dejar medio lote subido por una que no valía.
                $extensiones = array_map(fn($f) => $this->validarImagen($f), $ficheros);

                foreach ($ficheros as $i => $fichero) {
                    $id = $this->pedidoImagenModel->insert([
                        'pedido_id'   => $pedidoId,
                        'ruta_imagen' => '',
                        'orden'       => $this->pedidoImagenModel->siguienteOrden($pedidoId),
                        'subida_en'   => date('Y-m-d H:i:s'),
                    ], true);
                    if (!$id) {
                        throw new RuntimeException('No se pudo registrar la imagen: ' . implode(' ', $this->pedidoImagenModel->errors()));
                    }

                    $ruta = $this->almacen->rutaPedidoImagen($pedidoId, $id, $extensiones[$i]);
                    $this->almacen->guardar($fichero->getTempName(), $ruta);
                    $hash = $this->almacen->hash($ruta);

                    $this->pedidoImagenModel->update($id, [
                        'ruta_imagen'  => $ruta,
                        'hash_imagen'  => $hash,
                        'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                    ]);

                    $this->publicarCopias($ruta, $hash);
                }

                return count($ficheros);
            },
            fn() => site_url('piezas/pedido/' . $pedidoId) . '#referencias',
            fn(int $n) => $n === 1 ? 'Imagen de referencia añadida.' : "{$n} imágenes de referencia añadidas."
        );
    }

    public function borrarImagenPedido(int $id)
    {
        $imagen = $this->pedidoImagenModel->find($id);
        if (!$imagen) {
            return redirect()->to(site_url('piezas/pedidos'))->with('error', 'Esa imagen ya no existe.');
        }

        // Como las de placa: el fichero se aparta a la papelera, el registro se quita.
        $this->almacen->aPapelera($imagen['ruta_imagen']);
        $this->publicas->retirar($imagen['hash_imagen'] ?? null);
        $this->pedidoImagenModel->delete($id);

        return redirect()->to(site_url('piezas/pedido/' . (int) $imagen['pedido_id']) . '#referencias')
            ->with('success', 'Imagen apartada a la papelera.');
    }

    public function imagenPedido(int $id)
    {
        $imagen = $this->pedidoImagenModel->find($id);
        if (!$imagen || !$this->almacen->existe($imagen['ruta_imagen'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->servirImagen(
            $this->almacen->absoluta($imagen['ruta_imagen']),
            $imagen['hash_imagen']
        );
    }

    /**
     * Captura de cómo quedó UNA pieza dentro de la placa: la mejor posición
     * impresa, con notas de cómo estaba puesta y un veredicto rápido. Varias
     * por fila y en momentos distintos (antes de imprimir, ya curada), igual
     * que subirImagenPlaca() pero a nivel de pieza.
     */
    public function subirImagenPlacaVersion(int $placaVersionId)
    {
        $fila = $this->placaVersionModel->find($placaVersionId);
        if (!$fila) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa pieza ya no está en ninguna placa.');
        }
        $placaId = (int) $fila['placa_id'];

        return $this->ejecutar(
            function () use ($placaVersionId) {
                $extension = $this->validarImagen($this->request->getFile('imagen'));

                $resultado = (string) $this->request->getPost('resultado');
                $resultado = isset(PiezaPlacaVersionImagenModel::RESULTADOS[$resultado]) ? $resultado : null;

                $id = $this->placaVersionImagenModel->insert([
                    'placa_version_id' => $placaVersionId,
                    'ruta_imagen'      => '',
                    'notas'            => trim((string) $this->request->getPost('notas')) ?: null,
                    'resultado'        => $resultado,
                    'orden'            => $this->placaVersionImagenModel->siguienteOrden($placaVersionId),
                    'subida_en'        => date('Y-m-d H:i:s'),
                ], true);
                if (!$id) {
                    throw new RuntimeException('No se pudo registrar la imagen: ' . implode(' ', $this->placaVersionImagenModel->errors()));
                }

                $ruta = $this->almacen->rutaPlacaVersionImagen($placaVersionId, $id, $extension);
                $this->almacen->guardar($this->request->getFile('imagen')->getTempName(), $ruta);
                $hash = $this->almacen->hash($ruta);

                $this->placaVersionImagenModel->update($id, [
                    'ruta_imagen'  => $ruta,
                    'hash_imagen'  => $hash,
                    'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                ]);

                $this->publicarCopias($ruta, $hash);

                return $placaVersionId;
            },
            fn() => site_url('piezas/placa/' . $placaId . '/bitacora/editar'),
            fn() => 'Foto añadida.'
        );
    }

    public function borrarImagenPlacaVersion(int $id)
    {
        $imagen = $this->placaVersionImagenModel->find($id);
        if (!$imagen) {
            return redirect()->to(site_url('piezas/placas'))->with('error', 'Esa foto ya no existe.');
        }

        $fila = $this->placaVersionModel->find((int) $imagen['placa_version_id']);

        // Invariante 6 en espíritu, igual que las fotos de placa: el fichero
        // se aparta, no se destruye; el registro sí se quita.
        $this->almacen->aPapelera($imagen['ruta_imagen']);
        $this->publicas->retirar($imagen['hash_imagen'] ?? null);
        $this->placaVersionImagenModel->delete($id);

        $destino = $fila ? site_url('piezas/placa/' . (int) $fila['placa_id'] . '/bitacora/editar') : site_url('piezas/placas');

        return redirect()->to($destino)->with('success', 'Foto apartada a la papelera.');
    }

    public function imagenPlacaVersion(int $id)
    {
        $imagen = $this->placaVersionImagenModel->find($id);
        if (!$imagen || !$this->almacen->existe($imagen['ruta_imagen'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->servirImagen(
            $this->almacen->absoluta($imagen['ruta_imagen']),
            $imagen['hash_imagen']
        );
    }

    /**
     * `version_id` es opcional (fase 31): un render cuelga siempre de la
     * variante (el ancla que existe desde la creación de la pieza), y
     * además de una versión concreta cuando se sube desde el historial de
     * esa versión — ahí sigue significando "así salió esa iteración". Sin
     * `version_id` es una foto de progreso suelta, útil antes de la
     * primera promoción, cuando todavía no hay ninguna versión que elegir.
     */
    public function subirRender(int $varianteId)
    {
        $variante = $this->varianteModel->find($varianteId);
        if (!$variante) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa variante no existe.');
        }

        $versionId = (int) ($this->request->getPost('version_id') ?: 0);
        $version   = $versionId > 0 ? $this->versionModel->find($versionId) : null;
        if ($versionId > 0 && (!$version || (int) $version['variante_id'] !== $varianteId)) {
            return redirect()->to(site_url('piezas/variante/' . $varianteId))->with('error', 'Esa versión no es de esta variante.');
        }

        return $this->ejecutar(
            function () use ($varianteId, $versionId) {
                $extension = $this->validarImagen($this->request->getFile('imagen'));

                $this->renders->guardar(
                    $this->request->getFile('imagen')->getTempName(),
                    $extension,
                    $varianteId,
                    $versionId > 0 ? $versionId : null,
                    trim((string) $this->request->getPost('notas')) ?: null
                );

                return $varianteId;
            },
            fn() => site_url('piezas/variante/' . $varianteId),
            fn() => $version
                ? sprintf('Render añadido a v%03d.', (int) $version['numero'])
                : 'Render añadido.'
        );
    }

    public function borrarRender(int $id)
    {
        $render = $this->renderModel->find($id);
        if (!$render) {
            return redirect()->to(site_url('piezas'))->with('error', 'Ese render no existe.');
        }
        $varianteId = (int) ($render['variante_id'] ?? 0);
        if ($varianteId === 0 && !empty($render['version_id'])) {
            $varianteId = (int) ($this->versionModel->find((int) $render['version_id'])['variante_id'] ?? 0);
        }

        $this->renders->apartar($render);

        $destino = $varianteId > 0 ? site_url('piezas/variante/' . $varianteId) : site_url('piezas');

        return redirect()->to($destino)->with('success', 'Render apartado a la papelera.');
    }

    /**
     * Reutiliza en ESTA versión el render de otra versión de la misma
     * variante (o uno suelto): copia su imagen a una fila de render nueva
     * colgada de esta versión. Para cuando una iteración salió idéntica por
     * fuera y no merece una foto propia, pero se quiere que la versión —
     * sobre todo la validada, que es la miniatura del índice y la galería —
     * tenga imagen.
     *
     * Se COPIA el fichero, no se comparte la fila: cada render sigue siendo
     * dueño de su copia y borrar uno no toca al otro. Las copias públicas
     * (nombradas por hash) sí coincidirían — `borrarRender` ya comprueba si
     * otra fila las respalda antes de retirarlas.
     */
    public function reutilizarRender(int $versionId)
    {
        $version = $this->versionModel->find($versionId);
        if (!$version) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa versión no existe.');
        }
        $volver = site_url('piezas/variante/' . (int) $version['variante_id']);

        $origenId = (int) ($this->request->getPost('render_id') ?: 0);
        $origen   = $origenId > 0 ? $this->renderModel->find($origenId) : null;
        if (!$origen || (int) $origen['variante_id'] !== (int) $version['variante_id']) {
            return redirect()->to($volver)->with('error', 'Esa imagen no es de esta pieza.');
        }
        if ((int) ($origen['version_id'] ?? 0) === $versionId) {
            return redirect()->to($volver)->with('error', 'Esa imagen ya es de esta versión.');
        }
        if (!$this->almacen->existe($origen['ruta_imagen'])) {
            return redirect()->to($volver)->with('error', 'El fichero de esa imagen ya no está.');
        }

        return $this->ejecutar(
            function () use ($versionId, $version, $origen) {
                $extension = strtolower(pathinfo((string) $origen['ruta_imagen'], PATHINFO_EXTENSION)) ?: 'jpg';

                // Alta en dos pasos, como subirRender: la fila primero porque
                // su id va dentro de la ruta del fichero.
                $id = $this->renderModel->insert([
                    'variante_id' => (int) $version['variante_id'],
                    'version_id'  => $versionId,
                    'ruta_imagen' => '',
                    'notas'       => $origen['notas'] ?? null,
                    'subida_en'   => date('Y-m-d H:i:s'),
                ], true);
                if (!$id) {
                    throw new RuntimeException('No se pudo registrar el render: ' . implode(' ', $this->renderModel->errors()));
                }

                $ruta = $this->almacen->rutaRender((int) $version['variante_id'], $versionId, $id, $extension);
                try {
                    $this->almacen->copiar($origen['ruta_imagen'], $ruta);
                    $hash = $this->almacen->hash($ruta);
                } catch (Throwable $e) {
                    $this->renderModel->delete($id);

                    throw $e;
                }

                $this->renderModel->update($id, [
                    'ruta_imagen'  => $ruta,
                    'hash_imagen'  => $hash,
                    'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
                ]);

                $this->publicarCopias($ruta, $hash);

                return (int) $version['variante_id'];
            },
            fn(int $varianteId) => site_url('piezas/variante/' . $varianteId),
            fn() => sprintf('Imagen reutilizada en v%03d.', (int) $version['numero'])
        );
    }

    /**
     * Da de alta un trozo de esta versión. Separado de "Marcar impresa" a
     * propósito: no siempre se exporta en el mismo momento en que se sube el
     * .blend, y así se puede adjuntar en cuanto esté listo, antes o después
     * de imprimir.
     *
     * El fichero es opcional (fase 55): el método de generación cambió y a
     * menudo se sabe cuánto ocupa un trozo en la placa antes de tener su
     * .stl (lo genera stl.py desde el .blend más tarde). Un trozo sin
     * fichero pero con medidas ya cuenta para el reparto en placas; el .stl
     * se le añade luego con `adjuntarFicheroStl`.
     */
    public function subirStl(int $versionId)
    {
        $conFichero = false;

        return $this->verboDeVersion(
            $versionId,
            function () use ($versionId, &$conFichero) {
                $version = $this->versionModel->find($versionId);

                $file       = $this->request->getFile('stl');
                $conFichero = $file && $file->getError() !== UPLOAD_ERR_NO_FILE;
                if ($conFichero) {
                    $file = $this->exigirFicheroStl();
                }

                // Sin nombre no se distinguiría un trozo de otro. Si solo hay
                // uno, "completo" es lo que de verdad es y ahorra escribirlo.
                $nombre = trim((string) $this->request->getPost('nombre'));
                if ($nombre === '') {
                    $nombre = $this->servicio->stlsDe($versionId) === [] ? 'completo' : '';
                }

                // Alta en dos pasos: la fila primero, porque la ruta del
                // fichero lleva dentro el id del STL (varios por versión,
                // fase 21). Así el segundo no puede pisar al primero.
                $stl = $this->servicio->reservarStl($versionId, $nombre);

                $medidas = array_filter($this->medidasStlDePost(), static fn($v) => $v !== null);
                if ($medidas !== []) {
                    (new \App\Models\PiezaVersionStlModel())->update((int) $stl['id'], $medidas);
                }

                if (!$conFichero) {
                    return $version;
                }

                $ruta = $this->almacen->rutaStl(
                    (int) $version['variante_id'],
                    (int) $version['numero'],
                    (int) $stl['id']
                );

                try {
                    $this->almacen->guardar($file->getTempName(), $ruta);
                    $hash = $this->almacen->hash($ruta);

                    $this->servicio->adjuntarStl((int) $stl['id'], $ruta, $hash, (int) $file->getSize());
                } catch (Throwable $e) {
                    // La reserva quedaría como un STL fantasma sin fichero.
                    $this->servicio->quitarStl((int) $stl['id']);

                    throw $e;
                }

                return $version;
            },
            fn($version) => $conFichero
                ? sprintf('STL adjuntado a v%03d. Ya se puede descargar para imprimir.', (int) $version['numero'])
                : sprintf('Trozo apuntado en v%03d. Añádele el .stl cuando lo tengas; las medidas ya cuentan para el reparto en placa.', (int) $version['numero'])
        );
    }

    /**
     * Añade el .stl a un trozo que se dio de alta solo con medidas (fase
     * 60). No es reemplazar: si el trozo ya tiene fichero, es inmutable
     * (invariante 4) y hay que quitarlo y volver a subirlo.
     */
    public function adjuntarFicheroStl(int $stlId)
    {
        $stl = $this->servicio->stl($stlId);
        if (!$stl) {
            return redirect()->to(site_url('piezas'))->with('error', 'Ese STL no existe.');
        }

        return $this->verboDeVersion(
            (int) $stl['version_id'],
            function () use ($stl) {
                if (!empty($stl['ruta_stl'])) {
                    throw new RuntimeException('Ese trozo ya tiene fichero: quítalo y súbelo otra vez si cambió.');
                }

                $version = $this->versionModel->find($stl['version_id']);
                $file    = $this->exigirFicheroStl();

                $ruta = $this->almacen->rutaStl(
                    (int) $version['variante_id'],
                    (int) $version['numero'],
                    (int) $stl['id']
                );
                $this->almacen->guardar($file->getTempName(), $ruta);

                $this->servicio->adjuntarStl(
                    (int) $stl['id'],
                    $ruta,
                    $this->almacen->hash($ruta),
                    (int) $file->getSize()
                );

                return $version;
            },
            fn($version) => sprintf('.stl añadido al trozo "%s" de v%03d.', $stl['nombre'], (int) $version['numero'])
        );
    }

    /**
     * Un .stl que llega por formulario, validado. Lanza si no hay fichero,
     * si pesa de más o si no es .stl.
     */
    private function exigirFicheroStl(): \CodeIgniter\HTTP\Files\UploadedFile
    {
        $file = $this->request->getFile('stl');
        if (!$file || !$file->isValid() || $file->hasMoved()) {
            throw new RuntimeException('No ha llegado ningún fichero STL válido.');
        }
        if ($file->getSize() > self::TAMANO_MAX_STL) {
            throw new RuntimeException('El STL pesa más de 50 MB.');
        }
        if (strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION)) !== 'stl') {
            throw new RuntimeException('Solo se admiten ficheros .stl.');
        }

        return $file;
    }

    /**
     * Lo que llega del formulario del trozo, tal cual: la caja de ocupación
     * de Chitubox acotada a la placa (ancho_mm / fondo_mm) y el volumen y
     * peso CON SOPORTES que da el laminador al preparar la pieza
     * (volumen_soportes_ml / peso_soportes_g), para el coste de resina.
     * `null` en un campo = "sin apuntar" (estado válido: ese trozo se queda
     * fuera del cálculo hasta que alguien lo mida).
     *
     * @return array{ancho_mm: string|null, fondo_mm: string|null, volumen_soportes_ml: string|null, peso_soportes_g: string|null}
     */
    private function medidasStlDePost(): array
    {
        $aMm = function ($valor, float $max): ?string {
            $valor = $this->aPeso($valor);
            if ($valor === null) {
                return null;
            }

            return (string) max(0.1, min($max, (float) $valor));
        };

        $aPositivo = function ($valor): ?string {
            $valor = $this->aPeso($valor);
            if ($valor === null || !is_numeric($valor)) {
                return null;
            }

            return (string) max(0, (float) $valor);
        };

        return [
            'ancho_mm' => $aMm($this->request->getPost('ancho'), PiezaEmpaquetadoService::PLACA_ANCHO_MM),
            'fondo_mm' => $aMm($this->request->getPost('fondo'), PiezaEmpaquetadoService::PLACA_FONDO_MM),
            'volumen_soportes_ml' => $aPositivo($this->request->getPost('volumen_soportes')),
            'peso_soportes_g'     => $aPositivo($this->request->getPost('peso_soportes')),
        ];
    }

    /**
     * Quitar un STL: con varios por versión, subir el equivocado deja de ser
     * un accidente raro. Va a la papelera, no se borra (invariante 6).
     */
    public function quitarStl(int $stlId)
    {
        $stl = $this->servicio->stl($stlId);
        if (!$stl) {
            return redirect()->to(site_url('piezas'))->with('error', 'Ese STL no existe.');
        }

        $version = $this->versionModel->find($stl['version_id']);

        return $this->ejecutar(
            fn() => $this->servicio->quitarStl($stlId),
            fn() => site_url('piezas/variante/' . (int) $version['variante_id']),
            fn($quitado) => sprintf(
                'STL "%s" quitado de v%03d. El fichero queda 30 días en la papelera.',
                $quitado['nombre'],
                (int) $version['numero']
            )
        );
    }

    /**
     * Cuánto ocupa este STL en la placa, en mm (fase 53) — la caja de
     * ocupación que da Chitubox con la pieza ya orientada como se va a
     * imprimir, no una lectura del fichero. Vacío en cualquiera de los dos
     * campos borra la medida: "sin medir" es un estado válido, ese STL solo
     * se queda fuera del cálculo de cuántas placas hacen falta hasta que
     * alguien lo mida.
     */
    public function actualizarMedidasStl(int $stlId)
    {
        $stl = $this->servicio->stl($stlId);
        if (!$stl) {
            return redirect()->to(site_url('piezas'))->with('error', 'Ese STL no existe.');
        }
        $version = $this->versionModel->find($stl['version_id']);

        return $this->ejecutar(
            function () use ($stlId) {
                $datos = $this->medidasStlDePost();
                (new \App\Models\PiezaVersionStlModel())->update($stlId, $datos);

                return $datos;
            },
            fn() => site_url('piezas/variante/' . (int) $version['variante_id']),
            fn() => 'Medida guardada.'
        );
    }

    /**
     * Revisión de malla de una versión (fase 54): manifold, normales
     * invertidas, agujeros... — lo que se ve al abrirla en el laminador y
     * hay que arreglar antes de imprimir. `estado` llega como 'ok',
     * 'fallos' o vacío (= sin comprobar, se guarda NULL). Por versión, no
     * por STL: es el "¿lista para el laminador?" que se ve en el índice.
     */
    public function actualizarRevisionMalla(int $versionId)
    {
        return $this->verboDeVersion(
            $versionId,
            function () use ($versionId) {
                $estado = (string) $this->request->getPost('estado');
                $valor  = in_array($estado, ['ok', 'fallos'], true) ? $estado : null;
                $this->versionModel->update($versionId, ['revision_malla' => $valor]);

                return $valor;
            },
            fn($valor) => match ($valor) {
                'ok'     => 'Malla marcada como revisada y limpia.',
                'fallos' => 'Malla marcada con fallos por arreglar.',
                default  => 'Malla marcada como sin comprobar.',
            }
        );
    }

    /**
     * A diferencia de las imágenes, el STL se sirve para descargar (no
     * inline): se abre en el laminador, no en el navegador.
     */
    public function descargarStl(int $stlId)
    {
        $stl = $this->servicio->stl($stlId);
        if (!$stl || empty($stl['ruta_stl']) || !$this->almacen->existe($stl['ruta_stl'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $version  = $this->versionModel->find($stl['version_id']);
        $variante = $this->varianteModel->find($version['variante_id']);

        // En disco el fichero se llama version-v002-stl-7.stl (nombres
        // derivados de IDs, spec 8); quien lo descarga necesita saber de qué
        // pieza es y, con varios trozos, cuál de ellos.
        return $this->response->download($this->almacen->absoluta($stl['ruta_stl']), null, true)
            ->setFileName($this->nombreArchivo($variante, $version, 'stl', $stl['nombre']));
    }

    /**
     * Todos los STL de una versión de golpe. Con un solo trozo se sirve el
     * fichero suelto (igual que descargarStl); con varios se empaquetan en un
     * zip para no tener que ir trozo a trozo desde la ficha — es lo que pide
     * el icono de "varios STL" del índice.
     */
    public function descargarStlsVersion(int $versionId)
    {
        $version = $this->versionModel->find($versionId);
        if (!$version) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $stls = array_values(array_filter(
            $this->servicio->stlsDe($versionId),
            fn($stl) => !empty($stl['ruta_stl']) && $this->almacen->existe($stl['ruta_stl'])
        ));
        if ($stls === []) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $variante = $this->varianteModel->find($version['variante_id']);

        if (count($stls) === 1) {
            return $this->response->download($this->almacen->absoluta($stls[0]['ruta_stl']), null, true)
                ->setFileName($this->nombreArchivo($variante, $version, 'stl', $stls[0]['nombre']));
        }

        $carpetaTmp = WRITEPATH . 'piezas/tmp';
        if (!is_dir($carpetaTmp) && !mkdir($carpetaTmp, 0775, true) && !is_dir($carpetaTmp)) {
            throw new RuntimeException('No se pudo crear la carpeta temporal para el zip de STL.');
        }
        $rutaZip = $carpetaTmp . '/stls-v' . (int) $version['numero'] . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($rutaZip, \ZipArchive::CREATE) !== true) {
            throw new RuntimeException('No se pudo crear el zip de STL.');
        }
        foreach ($stls as $stl) {
            $zip->addFile(
                $this->almacen->absoluta($stl['ruta_stl']),
                $this->nombreArchivo($variante, $version, 'stl', $stl['nombre'])
            );
        }
        $zip->close();

        register_shutdown_function(static function () use ($rutaZip) {
            @unlink($rutaZip);
        });

        return $this->response->download($rutaZip, null, true)
            ->setFileName($this->nombreArchivo($variante, $version, 'zip'));
    }

    /**
     * El .blend de una VERSIÓN, descargable sin declarar máquina.
     *
     * Es la única excepción a "la web no descarga .blend" (spec 7) y se
     * sostiene en que una versión es inmutable (invariante 4) y está
     * cerrada: nadie espera que la devuelvas, así que no hay asiento que
     * cuadrar ni cadena hash_padre que romper. Sirve para mirar el modelo
     * desde una máquina sin el cliente instalado.
     *
     * Las sesiones siguen fuera: ahí sí hay trabajo en curso que debe
     * volver, y una copia sin registrar es justo lo que la sección 4.4
     * existe para evitar. Si alguien acaba trabajando sobre esta copia, el
     * cliente lo verá como divergencia (tabla 4.3, fila 4) al faltarle el
     * .sesion.json — nunca la dará por buena.
     */
    public function descargarBlend(int $versionId)
    {
        $version = $this->versionModel->find($versionId);
        if (!$version || !$this->almacen->existe($version['ruta_blend'] ?? null)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $variante = $this->varianteModel->find($version['variante_id']);

        // El aviso del modal se lee una vez; el nombre del fichero viaja con
        // él. Dentro de un mes, en una carpeta de descargas, "solo-lectura"
        // es lo único que queda para no ponerse a trabajar sobre esta copia
        // creyendo que cuenta (no abrió asiento: el sistema no sabe que
        // existe, y lo que se suba desde aquí no cuadraría con nada).
        return $this->response->download($this->almacen->absoluta($version['ruta_blend']), null, true)
            ->setFileName($this->nombreArchivo($variante, $version, 'blend', 'solo-lectura'));
    }

    /**
     * El .blend "vivo" de una sesión (el de la última subida), de solo
     * lectura desde la web — mismo espíritu que `descargarBlend`, pero para
     * trabajo en curso: sirve para comprobar a ojo que una subida llegó bien
     * sin tener que fiarse solo del CLI, sobre todo si hay fallos recientes
     * de subida y hace falta verificar que no se ha perdido nada. No abre
     * ningún asiento ni afecta a la sincronización — igual que
     * `PiezaSyncService::entregarParaVerificacion`, que ya hace lo mismo
     * para el cliente (fase 34).
     */
    public function descargarSesionBlend(int $sesionId)
    {
        $sesion = $this->sesionModel->find($sesionId);
        if (!$sesion || !$this->almacen->existe($sesion['ruta_blend'] ?? null)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $variante = $this->varianteModel->find($this->ramaModel->find($sesion['rama_id'])['variante_id']);

        return $this->response->download($this->almacen->absoluta($sesion['ruta_blend']), null, true)
            ->setFileName($this->nombreDescargaSesion($variante, (int) $sesion['numero'], 'solo-lectura'));
    }

    /**
     * Igual que `descargarSesionBlend`, pero de una subida concreta del
     * histórico (fase 41) en vez del último estado de la sesión: la subida
     * 2 de una sesión que ya lleva 3 sigue siendo descargable, aunque ya no
     * sea la que se vería al abrir la sesión hoy.
     */
    public function descargarSubidaBlend(int $subidaId)
    {
        $subida = $this->subidaModel->find($subidaId);
        if (!$subida || !$this->almacen->existe($subida['ruta_blend'] ?? null)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $sesion   = $this->sesionModel->find($subida['sesion_id']);
        $variante = $this->varianteModel->find($this->ramaModel->find($sesion['rama_id'])['variante_id']);

        return $this->response->download($this->almacen->absoluta($subida['ruta_blend']), null, true)
            ->setFileName($this->nombreDescargaSesion(
                $variante,
                (int) $sesion['numero'],
                'solo-lectura',
                (int) $subida['numero']
            ));
    }

    /** Nombre de fichero para descargas de sesión/subida: no hay "versión" que numerar con v%03d, así que no reutiliza nombreArchivo(). */
    private function nombreDescargaSesion(?array $variante, int $numeroSesion, string $sufijo, ?int $numeroSubida = null): string
    {
        $familia = $variante ? $this->familiaModel->find($variante['familia_id']) : null;

        $partes = array_filter([
            $this->paraNombreDeArchivo($variante['sku'] ?? null),
            $this->paraNombreDeArchivo($familia['nombre'] ?? null),
            $this->paraNombreDeArchivo($variante['nombre'] ?? null) ?: 'variante-' . ($variante['id'] ?? '0'),
        ]);

        return sprintf(
            '%s-sesion-%03d%s-%s.blend',
            implode('-', $partes),
            $numeroSesion,
            $numeroSubida !== null ? sprintf('-subida-%03d', $numeroSubida) : '',
            $this->paraNombreDeArchivo($sufijo)
        );
    }

    /**
     * Sirve la imagen desde writable/ (spec sección 8: fuera del directorio
     * público). A diferencia del .blend, aquí no hace falta declarar
     * máquina — el filtro 'auth' de sesión de navegador basta.
     */
    public function imagenReferencia(int $id)
    {
        $referencia = $this->referenciaModel->find($id);
        if (!$referencia || !$this->almacen->existe($referencia['ruta_imagen'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->servirImagen(
            $this->almacen->absoluta($referencia['ruta_imagen']),
            $referencia['hash_imagen']
        );
    }

    public function imagenRender(int $id)
    {
        $render = $this->renderModel->find($id);
        if (!$render || !$this->almacen->existe($render['ruta_imagen'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->servirImagen(
            $this->almacen->absoluta($render['ruta_imagen']),
            $render['hash_imagen']
        );
    }

    /**
     * Sirve una imagen del almacén con caché de verdad.
     *
     * Una imagen ya subida no cambia nunca: el mismo id devuelve siempre el
     * mismo fichero (cambiarla es subir otra, con otro id). Así que se puede
     * cachear para siempre — y esto no es un detalle de rendimiento, es lo que
     * evita que una galería de treinta piezas dispare treinta peticiones a
     * PHP, con su sesión y su conexión a la base, cada vez que se abre.
     *
     * NO se usa `$response->download()->inline()` aunque sería lo natural:
     * `DownloadResponse` llama a `noCache()` al construir sus cabeceras, justo
     * antes de enviarlas, y machaca cualquier `Cache-Control` que se le ponga
     * — el `max-age` acababa detrás de un `no-store` que lo anula. Por eso se
     * arma la respuesta a mano.
     *
     * Y se suelta la sesión antes de mandar nada: mientras una petición la
     * tiene abierta, PHP mantiene un bloqueo exclusivo sobre su fichero y
     * TODAS las demás peticiones del mismo navegador esperan en fila. Una
     * galería con veinte miniaturas son veinte peticiones que el navegador
     * lanza a la vez y que, sin esto, se sirven de una en una: las últimas
     * tardan tanto que el navegador las aborta, y como el orden de la
     * carrera cambia en cada recarga, cada vez quedan rotas unas distintas.
     * Aquí ya no hace falta para nada: el filtro 'auth' ya comprobó quién
     * es, y lo único que queda es volcar bytes de disco.
     */
    private function servirImagen(string $rutaAbsoluta, ?string $hash): ResponseInterface
    {
        session()->close();

        // Nada más arrancar la sesión, PHP escupe `Expires` en 1981 y
        // `Pragma: no-cache` (session.cache_limiter, que viene en 'nocache'
        // de serie). Son cabeceras de HTTP/1.0 que no las pone CodeIgniter y
        // que dejan sin efecto el Cache-Control de abajo en buena parte de
        // los navegadores: sin quitarlas, la caché no llega a funcionar
        // nunca y cada recarga vuelve a pedir todas las miniaturas enteras.
        header_remove('Expires');
        header_remove('Pragma');

        $etag = $hash ? '"' . $hash . '"' : null;

        // Ya la tiene: 304 y ni se lee el fichero del disco ni viaja por la red.
        if ($etag !== null && $this->etagRecibido() === $hash) {
            return $this->response->setStatusCode(304)
                ->setHeader('Cache-Control', self::CACHE_IMAGENES)
                ->setHeader('ETag', $etag);
        }

        $contenido = file_get_contents($rutaAbsoluta);

        $respuesta = $this->response
            ->setHeader('Content-Type', self::TIPOS_POR_EXTENSION[strtolower(pathinfo($rutaAbsoluta, PATHINFO_EXTENSION))]
                ?? 'application/octet-stream')
            ->setHeader('Cache-Control', self::CACHE_IMAGENES)
            // Sin Content-Length el navegador no sabe cuánto espera, y una
            // conexión cortada a media imagen le parece una imagen entera:
            // la pinta a medias en vez de reintentarla.
            ->setHeader('Content-Length', (string) strlen($contenido))
            ->setBody($contenido);

        return $etag !== null ? $respuesta->setHeader('ETag', $etag) : $respuesta;
    }

    /**
     * El hash pelado que devuelve el navegador en `If-None-Match`, sin los
     * adornos que le va poniendo el camino: las comillas de siempre, el `W/`
     * de las validaciones débiles y, sobre todo, el sufijo `-gzip` que
     * mod_deflate le añade al comprimir la respuesta. Comparando la cadena
     * tal cual llegaba, ese sufijo hacía que el ETag no casara jamás y que
     * ninguna imagen se sirviera nunca con un 304.
     */
    private function etagRecibido(): ?string
    {
        $recibido = trim((string) $this->request->getHeaderLine('If-None-Match'));
        if ($recibido === '') {
            return null;
        }

        $recibido = trim(preg_replace('/^W\//', '', $recibido), '"');

        return preg_replace('/-(gzip|br)$/', '', $recibido);
    }

    /**
     * Genera las copias públicas de una imagen recién subida sin poder
     * tumbar la subida.
     *
     * La imagen ya está guardada y registrada cuando se llega aquí: si GD
     * se atraganta con ella, lo que corresponde es quedarse sin miniatura,
     * no perder la subida entera y dejar al usuario delante de un error
     * después de haber esperado a que se transfiriera el fichero. Mientras
     * no estén, `imagen_pieza()` tira del controlador y la imagen se ve
     * igual; `php spark piezas:publicar-imagenes` lo reintenta.
     */
    private function publicarCopias(string $rutaRelativa, string $hash): void
    {
        try {
            $this->publicas->publicar($this->almacen->absoluta($rutaRelativa), $hash);
        } catch (Throwable $e) {
            log_message('error', '[Piezas] no se pudieron publicar las copias de ' . $rutaRelativa . ': ' . $e->getMessage());
        }
    }

    /**
     * Valida el fichero subido y devuelve la extensión con la que se debe
     * guardar. El mime se comprueba con el detectado por el servidor
     * (finfo), no el que declara el navegador, que se puede falsear.
     */
    private function validarImagen($file): string
    {
        if (!$file || !$file->isValid() || $file->hasMoved()) {
            throw new RuntimeException('No ha llegado ninguna imagen válida.');
        }
        if ($file->getSize() > self::TAMANO_MAX_IMAGEN) {
            throw new RuntimeException('La imagen pesa más de 20 MB.');
        }

        $mime = $file->getMimeType();
        if (!isset(self::MIMES_IMAGEN[$mime])) {
            throw new RuntimeException("Formato no admitido ({$mime}). Solo JPEG, PNG o WEBP.");
        }

        return self::MIMES_IMAGEN[$mime];
    }

    // ---- Plomería -------------------------------------------------------

    /**
     * Los verbos del dominio se niegan lanzando excepción con el motivo ya
     * redactado para leerse (ver PiezaService). Aquí solo se traslada ese
     * texto al usuario: no se reescribe ni se convierte en "ha ocurrido un
     * error", que es justo lo que impediría entender por qué no se puede.
     */
    private function ejecutar(callable $accion, callable $destino, callable $mensaje)
    {
        try {
            $resultado = $accion();
        } catch (Throwable $e) {
            log_message('debug', '[Piezas web] ' . $e->getMessage());

            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $e->getMessage()]);
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'mensaje' => $mensaje($resultado)] + (is_array($resultado) ? $resultado : []));
        }

        return redirect()->to($destino($resultado))->with('success', $mensaje($resultado));
    }

    private function verboDeVersion(int $versionId, callable $accion, callable $mensaje)
    {
        $version = $this->versionModel->find($versionId);
        if (!$version) {
            return redirect()->to(site_url('piezas'))->with('error', 'Esa versión no existe.');
        }

        return $this->ejecutar(
            $accion,
            fn() => site_url('piezas/variante/' . (int) $version['variante_id']),
            $mensaje
        );
    }

    private function resumen(array $variante): array
    {
        $estado       = $this->sync->estadoDeSincronizacion((int) $variante['id']);
        $validada     = $this->versionModel->where('variante_id', $variante['id'])->where('estado', 'validada')->first();
        $ultimaVersion = $this->versionModel->where('variante_id', $variante['id'])->orderBy('numero', 'DESC')->first();
        $vigente       = $this->versionVigente((int) $variante['id']);
        // Una sola lectura de los STL de la vigente: la usan la columna de
        // STL y la de medidas de placa.
        $stlsVigente   = $vigente ? $this->servicio->stlsDe((int) $vigente['id']) : [];

        return $variante + [
            'validada'      => $validada,
            'versiones'     => $this->versionModel->where('variante_id', $variante['id'])->countAllResults(),
            'bloqueo'       => $this->descripcionBloqueo($estado['sesion_abierta']),
            'pendientes'    => $this->descripcionPendientes($estado['descargas_pendientes']),
            // Sin esto, todo lo que no fuera una versión validada se veía
            // igual en el listado: "sin versión", "para imprimir",
            // "impresa, pendiente de juzgar" y "la última se descartó" son
            // cuatro sitios muy distintos de la vida de una pieza.
            'ultima_version_estado' => $ultimaVersion['estado'] ?? null,
            // El número de la última, para el listado: si es un borrador
            // posterior a la validada, se enseña al lado de esta ("v001 v003").
            'ultima_version_numero' => isset($ultimaVersion['numero']) ? (int) $ultimaVersion['numero'] : null,
            // El otro eje: si además hay trabajo encima ahora mismo. Basta
            // con una sesión abierta (alguien la tiene en su máquina) o con
            // una ya subida y sin promocionar — ese segundo caso no se veía
            // en ningún sitio del listado, porque no hay bloqueo ni descarga
            // pendiente que avisar. Recién promocionada NO cuenta: la rama
            // nueva nace vacía, y si contase saldría en casi todas siempre.
            'trabajo_en_curso' => $estado['sesion_abierta'] !== null || $estado['ultima_subida'] !== null,
            // El .blend y el STL de la fila: los de la versión VIGENTE — la
            // última promocionada que sigue en juego (borrador, impresa,
            // validada o incluso descartada si es lo último que hay), nunca
            // una `superada`. Ver versionVigente(): son los ficheros
            // utilizables ahora mismo, no forzosamente los de la validada.
            'stl' => $this->estadoStl($vigente, $stlsVigente),
            // Medidas de placa (fase 53) de la versión vigente: cuánto ocupa
            // en la plataforma. Con varios trozos se suma el área de todos.
            // Solo cuenta como "medida" cuando TODOS los trozos lo están.
            'medidas_placa' => $this->estadoMedidasPlaca($stlsVigente),
            // Revisión de malla (fase 54) de la versión vigente: 'ok',
            // 'fallos' o null (sin comprobar). tiene_vigente distingue el
            // "sin comprobar" real de "aún no hay ninguna versión".
            'revision_malla' => $vigente['revision_malla'] ?? null,
            'tiene_vigente'  => $vigente !== null,
            // La foto en el listado: en una lista de treinta nombres, «Cabeza
            // – calva» y «Cabeza – base» son la misma línea de texto, y hay
            // que entrar en las dos para saber cuál es cuál. La de la versión
            // VIGENTE, la misma de la que salen el .blend y el STL de la fila,
            // también si es una descartada. Antes se saltaba las descartadas y
            // caía a la anterior, y el listado enseñaba la foto de otra
            // versión: si la vigente no tiene render, la fila se queda sin
            // foto (y sale en "Sin imagen") para que se vea que falta ponerle
            // uno o reutilizar el de otra versión.
            'miniatura' => $this->fotosDe($vigente, $variante)['miniatura']
                ?? ($validada && (int) $validada['id'] !== (int) ($vigente['id'] ?? 0) ? $this->fotosDe($validada, $variante)['miniatura'] : null),
        ];
    }

    /**
     * @return array{aplica: bool, trozos: int, version_id: int|null, stl_id: int|null}
     *         aplica=false si no hay ninguna versión todavía: no es que falte
     *         el STL, es que aún no hay nada que exportar. version_id es de
     *         esa misma versión, para poder ofrecer su .blend desde el
     *         índice. stl_id solo se rellena cuando hay exactamente un STL
     *         (descarga directa desde el índice); con varios trozos hay que
     *         elegir cuál, así que el índice manda a la ficha en su lugar.
     *         Solo cuentan los trozos con fichero: uno apuntado solo con
     *         medidas (fase 55) no tiene nada que descargar todavía.
     */
    private function estadoStl(?array $version, ?array $stls = null): array
    {
        if (!$version) {
            return ['aplica' => false, 'trozos' => 0, 'version_id' => null, 'stl_id' => null];
        }

        $stls ??= $this->servicio->stlsDe((int) $version['id']);
        $stls = array_values(array_filter($stls, static fn(array $s) => !empty($s['ruta_stl'])));

        return [
            'aplica'     => true,
            'trozos'     => count($stls),
            'version_id' => (int) $version['id'],
            'stl_id'     => count($stls) === 1 ? (int) $stls[0]['id'] : null,
        ];
    }

    /**
     * Estado de las medidas de placa de un conjunto de STL (los trozos de la
     * versión vigente). Una pieza a trozos ocupa la SUMA de las cajas de sus
     * partes, así que el índice mira el conjunto: solo cuenta como "medida"
     * si todos los trozos lo están, y el área es la suma.
     *
     * `aplica=false` si no hay ningún STL: no faltan medidas, es que aún no
     * hay nada que medir.
     *
     * @param list<array> $stls filas de piezas_version_stls
     * @return array{aplica: bool, completas: bool, medidos: int, total: int, area_mm2: float}
     */
    private function estadoMedidasPlaca(array $stls): array
    {
        $total = count($stls);
        if ($total === 0) {
            return ['aplica' => false, 'completas' => false, 'medidos' => 0, 'total' => 0, 'area_mm2' => 0.0];
        }

        $medidos = 0;
        $areaMm2 = 0.0;
        foreach ($stls as $stl) {
            if ($stl['ancho_mm'] !== null && $stl['fondo_mm'] !== null) {
                $medidos++;
                $areaMm2 += (float) $stl['ancho_mm'] * (float) $stl['fondo_mm'];
            }
        }

        return [
            'aplica'    => true,
            'completas' => $medidos === $total,
            'medidos'   => $medidos,
            'total'     => $total,
            'area_mm2'  => $areaMm2,
        ];
    }

    /**
     * Coste de resina de una versión a partir del volumen/peso con soportes
     * de sus trozos (lo que da Chitubox). El coste sale del VOLUMEN: cada mL
     * cuesta precioLitro/1000 €. Si de un trozo solo se apuntó el peso se
     * pasa a volumen con la densidad configurada, y al revés, para poder
     * enseñar siempre los dos totales. El coste solo se da cuando hay precio
     * y TODOS los trozos están apuntados: media pieza no cuesta media resina.
     *
     * `aplica=false` si no hay ningún STL todavía.
     *
     * @param list<array> $stls filas de piezas_version_stls
     * @param array{precioLitro: float|null, densidad: float} $cfg
     * @return array{aplica: bool, completos: int, total: int, volumen_ml: float, peso_g: float, coste_eur: float|null}
     */
    private function resinaDeStls(array $stls, array $cfg): array
    {
        $total = count($stls);
        if ($total === 0) {
            return ['aplica' => false, 'completos' => 0, 'total' => 0, 'volumen_ml' => 0.0, 'peso_g' => 0.0, 'coste_eur' => null];
        }

        $densidad  = $cfg['densidad'] > 0 ? $cfg['densidad'] : 1.1;
        $completos = 0;
        $volumenMl = 0.0;
        $pesoG     = 0.0;
        foreach ($stls as $stl) {
            $vol  = isset($stl['volumen_soportes_ml']) && $stl['volumen_soportes_ml'] !== null ? (float) $stl['volumen_soportes_ml'] : null;
            $peso = isset($stl['peso_soportes_g']) && $stl['peso_soportes_g'] !== null ? (float) $stl['peso_soportes_g'] : null;

            if ($vol === null && $peso !== null) {
                $vol = $peso / $densidad;
            }
            if ($peso === null && $vol !== null) {
                $peso = $vol * $densidad;
            }
            if ($vol === null) {
                continue;
            }

            $completos++;
            $volumenMl += $vol;
            $pesoG     += $peso;
        }

        $coste = null;
        if ($cfg['precioLitro'] !== null && $completos === $total) {
            $coste = $volumenMl / 1000 * $cfg['precioLitro'];
        }

        return [
            'aplica'     => true,
            'completos'  => $completos,
            'total'      => $total,
            'volumen_ml' => $volumenMl,
            'peso_g'     => $pesoG,
            'coste_eur'  => $coste,
        ];
    }

    private function versionDeOrigen(array $variante): ?array
    {
        if (empty($variante['origen_version_id'])) {
            return null;
        }

        $version = $this->versionModel->find($variante['origen_version_id']);
        if (!$version) {
            return null;
        }

        $varianteOrigen = $this->varianteModel->find($version['variante_id']);
        $actual = $this->versionModel->where('variante_id', $version['variante_id'])->where('estado', 'validada')->first()
            ?? $this->versionModel->where('variante_id', $version['variante_id'])->whereNotIn('estado', ['superada', 'descartada'])->orderBy('numero', 'DESC')->first();

        return $version + [
            'actual'   => $actual && (int) $actual['id'] !== (int) $version['id'] ? $actual : null,
            'variante' => $varianteOrigen,
            'familia'  => $varianteOrigen ? $this->familiaModel->find($varianteOrigen['familia_id']) : null,
        ];
    }

    private function sesionesDeRama(?array $rama): array
    {
        if (!$rama) {
            return [];
        }

        $sesiones = $this->sesionModel->where('rama_id', $rama['id'])->orderBy('numero', 'DESC')->findAll();

        return array_map(fn($s) => $s + [
            'maquina' => $this->sync->nombreDeMaquina((int) $s['maquina_id']),
            // Histórico de subidas de esta sesión (fase 41): antes cada
            // `subir` pisaba el .blend anterior, así que solo quedaba el
            // último. Se enseñan aparte para poder revisar/descargar
            // cualquier punto intermedio, no solo el que sobrevivió.
            'subidas' => $this->subidaModel->deSesion((int) $s['id']),
        ], $sesiones);
    }

    /**
     * Cuánto trabajo hubo detrás de una versión, y cuánto de él ya se purgó
     * — más la lista completa (con sus subidas), para poder verla y liberar
     * sitio a mano igual que en "Trabajo en curso". Es la única ventana a
     * las ramas cerradas: sus sesiones no se listan ahí (ya no lo son) pero
     * su rastro es justo lo que da sentido al historial dentro de tres
     * meses, y algunas (las que su versión nunca llegó a validarse) pueden
     * seguir sin purgar años después si nadie las aparta a mano.
     */
    private function sesionesQueLlevaronA(int $versionId): array
    {
        $rama = $this->ramaModel->where('cerrada_por_version_id', $versionId)->first();
        if (!$rama) {
            return ['total' => 0, 'purgadas' => 0, 'lista' => []];
        }

        $lista = $this->sesionesDeRama($rama);

        return [
            'total'    => count($lista),
            'purgadas' => count(array_filter($lista, fn($s) => !empty($s['purgada']))),
            'lista'    => $lista,
        ];
    }

    /**
     * Las piezas que ya se anotaron como "presentes en la escena" de esta
     * variante, con lo necesario para leerlas de un vistazo: de qué pieza y
     * variante son, la versión con la que se anotaron (`version`, se
     * conserva solo como "se añadió con vNNN") y —la que cuenta— la versión
     * VIGENTE hoy de esa pieza (`vigente`), para trabajar siempre contra la
     * última y no contra la que estaba cuando se anotó (spec 11.1 ampliado).
     */
    private function componentesDe(int $varianteId): array
    {
        $filas = $this->composicionModel->where('variante_id', $varianteId)->orderBy('creado_en', 'ASC')->findAll();

        return array_map(function ($fila) {
            $version  = $this->versionModel->find($fila['version_componente_id']);
            $variante = $version ? $this->varianteModel->find($version['variante_id']) : null;
            $familia  = $variante ? $this->familiaModel->find($variante['familia_id']) : null;
            $vigente  = $variante ? $this->versionVigenteDeVariante((int) $variante['id']) : null;

            return $fila + [
                'version'  => $version,
                'variante' => $variante,
                'familia'  => $familia,
                'vigente'  => $vigente,
            ];
        }, $filas);
    }

    /**
     * La versión "vigente" de una variante: la validada si la hay y, si no,
     * la de número más alto (sea borrador, impresa o descartada). Es la que
     * se muestra cuando la variante aparece como componente de otra pieza.
     */
    private function versionVigenteDeVariante(int $varianteId): ?array
    {
        $validada = $this->versionModel
            ->where('variante_id', $varianteId)
            ->where('estado', 'validada')
            ->first();
        if ($validada) {
            return $validada;
        }

        return $this->versionModel
            ->where('variante_id', $varianteId)
            ->orderBy('numero', 'DESC')
            ->first();
    }

    /**
     * Candidatas para el selector de "añadir componente": todas las
     * versiones de las demás piezas activas (ni la propia variante, para
     * que no puedas elegirte a ti mismo, ni las que están en la papelera).
     * No se filtra por estado — una versión ya superada puede seguir
     * siendo, con toda razón, la que estaba en la escena en su momento.
     */
    private function versionesParaComponer(int $varianteExcluidaId): array
    {
        $activas = array_column($this->familiaModel->where('borrado_en', null)->findAll(), 'id');
        if ($activas === []) {
            return [];
        }

        $nombresFamilia = array_column($this->familiaModel->whereIn('id', $activas)->findAll(), 'nombre', 'id');

        // Las congeladas (la nevera) tampoco se ofrecen aquí: es la misma
        // razón que la papelera, aparcadas para no estorbar mientras no
        // estén listas.
        $variantes = $this->varianteModel->whereIn('familia_id', $activas)
            ->where('borrado_en', null)->where('congelado_en', null)->where('id !=', $varianteExcluidaId)->findAll();
        if ($variantes === []) {
            return [];
        }
        $familiaDeVariante = array_column($variantes, 'familia_id', 'id');
        $nombreDeVariante  = array_column($variantes, 'nombre', 'id');

        $versiones = $this->versionModel
            ->whereIn('variante_id', array_keys($familiaDeVariante))
            ->orderBy('variante_id', 'ASC')->orderBy('numero', 'DESC')
            ->findAll();

        return array_map(fn($v) => $v + [
            'familia_nombre'  => $nombresFamilia[$familiaDeVariante[$v['variante_id']]] ?? '?',
            'variante_nombre' => $nombreDeVariante[$v['variante_id']] ?? '?',
        ], $versiones);
    }

    private function descripcionBloqueo(?array $sesionAbierta, array $descargasPendientes = []): ?array
    {
        if (!$sesionAbierta) {
            return null;
        }

        // Si esta sesión ya tiene una descarga sin cerrar, esa descarga
        // aparece aparte (en $pendientes) con su propio botón de cierre
        // forzado, y ese cierre se lleva la sesión por delante (spec 4.4).
        // Ofrecer aquí un segundo botón para lo mismo sería redundante, y
        // PiezaSyncService::forzarCierreSesion lo rechazaría de todos modos.
        $tieneDescargaAbierta = (bool) array_filter(
            $descargasPendientes,
            fn($d) => (int) ($d['sesion_id'] ?? 0) === (int) $sesionAbierta['id']
        );

        return [
            'id'       => (int) $sesionAbierta['id'],
            'maquina'  => $this->sync->nombreDeMaquina((int) $sesionAbierta['maquina_id']) ?? 'otra máquina',
            'numero'   => (int) $sesionAbierta['numero'],
            'desde'    => $sesionAbierta['abierta_en'],
            'dias'     => $this->diasDesde($sesionAbierta['abierta_en']),
            'forzable' => !$tieneDescargaAbierta,
        ];
    }

    private function descripcionPendientes(array $descargas): array
    {
        return array_map(fn($d) => [
            'id'      => (int) $d['id'],
            'maquina' => $this->sync->nombreDeMaquina((int) $d['maquina_id']) ?? 'máquina desconocida',
            'motivo'  => $d['motivo'],
            'fecha'   => $d['descargado_en'],
            'dias'    => $this->diasDesde($d['descargado_en']),
        ], $descargas);
    }

    /**
     * Qué se puede hacer ahora mismo y, cuando no se puede, por qué. Los
     * botones se muestran siempre (spec 7.1: deshabilitados con explicación,
     * nunca ocultos — el usuario debe entender qué le falta para poder).
     */
    private function accionesDisponibles(array $estado, array $versiones): array
    {
        $motivos = [];

        if (!$estado['rama']) {
            $motivos['promocionar'] = 'No hay ninguna rama de trabajo abierta.';
        } elseif ($estado['sesion_abierta']) {
            $motivos['promocionar'] = 'Hay una sesión sin cerrar: lo que no esté subido no entraría en la versión.';
        } elseif (!$estado['ultima_subida']) {
            $motivos['promocionar'] = 'Todavía no hay ninguna sesión subida en esta rama. Sube el .blend primero.';
        }

        // Invariante 9: mientras haya una impresión sin juzgar no se abre
        // trabajo nuevo. Va antes que el aviso de sesión abierta porque es la
        // condición de fondo: cerrar la sesión no desbloquea nada.
        $sinJuzgar = array_values(array_filter($versiones, static fn($v) => $v['estado'] === 'impresa'));

        if ($sinJuzgar !== []) {
            $motivos['devolver'] = 'Hay una impresión sin juzgar: di si sirve o descártala antes de abrir trabajo nuevo.';
        } elseif ($estado['sesion_abierta']) {
            $motivos['devolver'] = 'Hay una sesión sin cerrar. Ciérrala antes de cambiar de línea de trabajo.';
        }

        return [
            'puede_promocionar' => !isset($motivos['promocionar']),
            'puede_devolver'    => !isset($motivos['devolver']),
            'motivos'           => $motivos,
            // Para que la ficha pueda decirlo arriba, no solo al pulsar: es lo
            // que impide trabajar desde el CLI, y ahí el usuario no ve botones.
            'sin_juzgar' => array_map(static fn($v) => (int) $v['numero'], $sinJuzgar),
            // La versión de la que ya parte la rama abierta (spec: "Devolver
            // a trabajo" en ESA versión sería cerrar esa misma rama para
            // abrir una idéntica — nada que devolver, solo confusión). Las
            // demás versiones sí pueden ofrecerlo con normalidad.
            'rama_desde_version_id' => $estado['rama']['desde_version_id'] ?? null,
        ];
    }

    private function llevaDemasiadoPendiente(array $version): bool
    {
        return in_array($version['estado'], ['borrador', 'impresa'], true)
            && $this->diasDesde($version['promocionada_en']) >= self::DIAS_PENDIENTE_DE_JUICIO;
    }

    private function diasDesde(?string $fecha): int
    {
        if (!$fecha) {
            return 0;
        }

        return (int) floor((time() - strtotime($fecha)) / 86400);
    }
}
