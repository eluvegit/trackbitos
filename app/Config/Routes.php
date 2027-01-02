<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// ---- Inventario: sección de solo lectura para el grupo 'inventario' ----
// Aquí no se modifica nada: todo es GET salvo 'preguntar' (la IA del buscador)
// y 'busqueda' (anota lo buscado). En el dominio principal
// cuelga de /inventario (más abajo); en inventario.eluve.es (app.inventarioHost
// en .env) va en la raíz y es lo ÚNICO que existe en ese host,
// aparte del login/logout de Myth\Auth, que llega por auto-discovery.
$opcionesInventario = ['filter' => 'inventario', 'namespace' => 'App\Controllers\Inventario'];
$rutasInventario    = static function ($routes) {
    $routes->GET('/', 'Inventario::index');
    $routes->GET('buscar', 'Inventario::buscar');
    $routes->POST('preguntar', 'Inventario::preguntar');
    $routes->POST('busqueda', 'Inventario::anotarBusqueda');
    $routes->GET('busquedas', 'Inventario::busquedas');
    $routes->GET('categorias', 'Inventario::categorias');
    $routes->GET('estuches', 'Inventario::estuches');
    $routes->GET('estuches/(:num)', 'Inventario::estuche/$1');
    $routes->GET('guia/(:num)', 'Inventario::guia/$1');
    $routes->GET('imagen/(:num)', 'Inventario::imagen/$1');
    // Carta de colores del taller de sterclicks (leída en vivo de su API)
    $routes->GET('colores', 'Inventario::colores');
    $routes->GET('colores/(:num)/foto', 'Inventario::fotoColor/$1');
    $routes->GET('ayuda', 'Inventario::ayuda');
};

if (config('App')->esInventario()) {
    $routes->group('', $opcionesInventario, $rutasInventario);

    // Enlaces y marcadores antiguos con /inventario/... → misma ruta sin prefijo.
    $quitarPrefijo = static function (string ...$segmentos) {
        $query = service('request')->getUri()->getQuery();

        return redirect()->to(site_url(implode('/', $segmentos)) . ($query !== '' ? '?' . $query : ''), 301);
    };
    $routes->GET('inventario', $quitarPrefijo);
    $routes->GET('inventario/(:any)', $quitarPrefijo);

    return;
}

$routes->GET('/', static fn () => redirect()->to(site_url('dashboard')));

$routes->GET('dashboard', 'Dashboard::index', ['filter' => 'admin']);
$routes->POST('dashboard/tarea-fijada', 'Dashboard::fijarTarea', ['filter' => 'admin']);
$routes->POST('dashboard/tarea-fijada/(:num)/quitar', 'Dashboard::desfijarTarea/$1', ['filter' => 'admin']);
$routes->GET('dashboard/tarea-buscar', 'Dashboard::buscarTarea', ['filter' => 'admin']);

/* LENTILLAS */
// Página principal de Lentillas
$routes->GET('lentillas', 'Lentillas::index', ['filter' => 'admin']);

// Compras
$routes->match(['GET', 'POST'], 'lentillas/compras', 'Lentillas::compras', ['filter' => 'admin']);
$routes->GET('lentillas/compras/editar/(:num)', 'Lentillas::editarCompra/$1', ['filter' => 'admin']);
$routes->POST('lentillas/compras/actualizar/(:num)', 'Lentillas::actualizarCompra/$1', ['filter' => 'admin']);
$routes->delete('lentillas/compras/eliminar/(:num)', 'Lentillas::eliminarCompra/$1', ['filter' => 'admin']);

// Inventario
$routes->GET('lentillas/stock', 'Lentillas::stock', ['filter' => 'admin']);
$routes->POST('lentillas/stock/actualizar', 'Lentillas::actualizarStock', ['filter' => 'admin']);

// Sustituciones (GET y POST en la misma acción)
$routes->match(['GET', 'POST'], 'lentillas/sustituciones', 'Lentillas::sustituciones', ['filter' => 'admin']);
$routes->GET('lentillas/sustituciones/editar/(:num)', 'Lentillas::editarSustitucion/$1', ['filter' => 'admin']);
$routes->POST('lentillas/sustituciones/actualizar/(:num)', 'Lentillas::actualizarSustitucion/$1', ['filter' => 'admin']);
$routes->POST('lentillas/sustituciones/eliminar/(:num)', 'Lentillas::eliminarSustitucion/$1', ['filter' => 'admin']);



// Avisos
// Los avisos son recordatorios de categoría «lentillas»: el alta, la edición,
// el borrado y el «hecho» van por las rutas de `recordatorios` (con ?volver=lentillas).
$routes->GET('lentillas/avisos', 'Lentillas::avisos', ['filter' => 'admin']);
$routes->GET('lentillas/avisos/crear', 'Lentillas::crearAviso', ['filter' => 'admin']);
$routes->GET('lentillas/avisos/editar/(:num)', 'Lentillas::editarAviso/$1', ['filter' => 'admin']);

// LECTURA
$routes->group('reading', ['filter' => 'admin'], function ($routes) {
    $routes->GET('/', 'Reading::library');
    $routes->GET('nuevo', 'Reading::nuevoLibro');
    $routes->GET('buscar', 'Reading::buscarLibro');
    $routes->POST('meta', 'Reading::guardarMeta');
    $routes->POST('crear', 'Reading::crearLibro');
    $routes->GET('libro/(:num)', 'Reading::libro/$1');
    $routes->POST('libro/(:num)/actualizar', 'Reading::actualizarLibro/$1');
    $routes->POST('libro/(:num)/estado', 'Reading::actualizarEstado/$1');
    $routes->POST('libro/(:num)/borrar', 'Reading::borrarLibro/$1');
    $routes->POST('libro/(:num)/sesion', 'Reading::registrarSesion/$1');
    $routes->POST('libro/(:num)/pagina', 'Reading::actualizarPagina/$1');
    $routes->POST('libro/(:num)/hoy-no-toca', 'Reading::registrarSkip/$1');
});

// COCHE
$routes->group('coche', ['filter' => 'admin'], function ($routes) {

    $routes->GET('/', 'Coche::index');

    // Acciones
    $routes->GET('acciones', 'Coche::acciones');
    $routes->GET('acciones/nueva', 'Coche::nuevaAccion');
    $routes->POST('acciones/guardar', 'Coche::guardarAccion');
    $routes->GET('acciones/editar/(:num)', 'Coche::editarAccion/$1');
    $routes->POST('acciones/borrar/(:num)', 'Coche::borrarAccion/$1');

    $routes->POST('acciones/rapida/(:segment)', 'Coche::accionRapida/$1');


    // Averías
    $routes->GET('averias', 'Coche::averias');
    $routes->GET('averias/nueva', 'Coche::nuevaAveria');
    $routes->POST('averias/guardar', 'Coche::guardarAveria');
    $routes->GET('averias/editar/(:num)', 'Coche::editarAveria/$1');
    $routes->POST('averias/borrar/(:num)', 'Coche::borrarAveria/$1');

    // Recordatorios
    // Son recordatorios de categoría «vehiculo»: el alta, la edición, el borrado
    // y el «hecho» van por las rutas de `recordatorios` (con ?volver=coche).
    $routes->GET('recordatorios', 'Coche::recordatorios');
    $routes->GET('recordatorios/nuevo', 'Coche::nuevoRecordatorio');
    $routes->GET('recordatorios/editar/(:num)', 'Coche::editarRecordatorio/$1');
});

// Compras
$routes->group('compras', ['filter' => 'admin'], function ($routes) {
    $routes->GET('/', 'Compras::index');

    // Supermercados
    $routes->GET('supermercados', 'Compras::supermercados');
    $routes->GET('supermercados/nuevo', 'Compras::nuevoSupermercado');
    $routes->POST('supermercados/guardar', 'Compras::crearSupermercado');
    $routes->GET('supermercados/editar/(:num)', 'Compras::editarSupermercado/$1');
    $routes->POST('supermercados/actualizar/(:num)', 'Compras::guardarSupermercado/$1');
    $routes->POST('supermercados/(:num)/borrar', 'Compras::eliminarSupermercado/$1');

    // Gestión: reordenar y ocultar del menú
    $routes->GET('supermercados/gestionar', 'Compras::gestionarSupermercados');
    $routes->POST('supermercados/reordenar', 'Compras::reordenarSupermercados');
    $routes->POST('supermercados/(:num)/visibilidad', 'Compras::toggleVisibleSupermercado/$1');

    // Zonas / pasillos (para definir el recorrido dentro de un supermercado)
    $routes->GET('supermercados/(:num)/zonas', 'Compras::zonas/$1');
    $routes->POST('zonas/nuevo', 'Compras::crearZona');
    $routes->POST('zonas/reordenar', 'Compras::reordenarZonas');
    $routes->POST('zonas/(:num)/renombrar', 'Compras::renombrarZona/$1');
    $routes->POST('zonas/(:num)/borrar', 'Compras::eliminarZona/$1');

    // Productos
    $routes->GET('productos/(:num)', 'Compras::productos/$1');
    $routes->POST('productos/nuevo', 'Compras::crearProducto');
    $routes->POST('productos/reordenar', 'Compras::reordenarProductos');
    $routes->POST('productos/(:num)/favorito', 'Compras::toggleFavorito/$1');
    $routes->POST('productos/(:num)/precio', 'Compras::actualizarPrecioProducto/$1');
    $routes->POST('productos/(:num)/borrar', 'Compras::eliminarProducto/$1');

    $routes->GET('(:num)/faltantes', 'Compras::faltantes/$1');
    $routes->GET('(:num)/comprados', 'Compras::comprados/$1');
    $routes->GET('(:num)', 'Compras::lista/$1');
    $routes->POST('(:num)/terminar', 'Compras::terminarCompra/$1');
    $routes->POST('sueltos/nuevo', 'Compras::crearSuelto');
    $routes->POST('sueltos/(:num)/comprado', 'Compras::toggleSuelto/$1');
    $routes->POST('sueltos/(:num)/borrar', 'Compras::eliminarSuelto/$1');



    // Precios
    $routes->POST('precios/nuevo', 'Compras::crearPrecio');
    $routes->GET('productos/editar/(:num)', 'Compras::editarProducto/$1');
    $routes->POST('productos/(:num)/actualizar', 'Compras::actualizarProducto/$1');

    $routes->POST('precios/(:num)/borrar', 'Compras::eliminarPrecio/$1');

    // Estado de productos
    $routes->POST('producto/(:num)/marcar-faltante', 'Compras::marcarFaltante/$1');
    $routes->POST('producto/(:num)/marcar-comprado', 'Compras::marcarComprado/$1');
    $routes->POST('producto/(:num)/desmarcar-faltante', 'Compras::desmarcarFaltante/$1');
    $routes->POST('producto/(:num)/desmarcar-comprado', 'Compras::desmarcarComprado/$1');

    // Limpiar listas
    $routes->POST('limpiar/faltantes/(:num)', 'Compras::limpiarFaltantes/$1');
    $routes->POST('limpiar/comprados/(:num)', 'Compras::limpiarComprados/$1');
});


// GIMNASIO
$routes->group('gimnasio', ['filter' => 'admin'], function ($routes) {
    $routes->GET('', 'Gimnasio::index');
    $routes->GET('ejercicios', 'GimnasioEjercicios::index');
    $routes->GET('ejercicios/create', 'GimnasioEjercicios::create');
    $routes->POST('ejercicios/store', 'GimnasioEjercicios::store');
    $routes->GET('ejercicios/edit/(:num)', 'GimnasioEjercicios::edit/$1');
    $routes->POST('ejercicios/update/(:num)', 'GimnasioEjercicios::update/$1');
    $routes->POST('ejercicios/delete/(:num)', 'GimnasioEjercicios::delete/$1');
    $routes->GET('ejercicios/por-grupo/(:segment)', 'GimnasioEjercicios::porGrupo/$1');

    $routes->GET('ejercicios/estadisticas/(:num)', 'GimnasioEjercicios::estadisticas/$1');
    $routes->POST('ejercicios/principal/(:num)', 'GimnasioEjercicios::principal/$1');
    $routes->GET('ejercicios/principales', 'GimnasioEjercicios::principales');

    // Catálogo externo (exercises-dataset): biblioteca aparte de mis ejercicios
    $routes->GET('catalogo', 'GimnasioCatalogo::index');
    $routes->POST('catalogo/importar', 'GimnasioCatalogo::importar');
    $routes->GET('catalogo/buscar', 'GimnasioCatalogo::buscar');
    $routes->GET('catalogo/vincular-lote','GimnasioCatalogo::vincularLote');
    $routes->POST('catalogo/vincular-lote', 'GimnasioCatalogo::vincularLoteGuardar');
    $routes->POST('catalogo/desvincular/(:num)', 'GimnasioCatalogo::desvincular/$1');
    $routes->GET('catalogo/(:num)', 'GimnasioCatalogo::ver/$1');
    $routes->POST('catalogo/(:num)/adoptar', 'GimnasioCatalogo::adoptar/$1');
    $routes->POST('catalogo/(:num)/vincular', 'GimnasioCatalogo::vincular/$1');

    $routes->GET('entrenamientos', 'GimnasioEntrenamientos::index');
    $routes->POST('entrenamientos/crear', 'GimnasioEntrenamientos::crear');
    $routes->POST('entrenamientos/eliminar/(:num)', 'GimnasioEntrenamientos::eliminar/$1');
    $routes->POST('entrenamientos/actualizar-datos/(:num)', 'GimnasioEntrenamientos::actualizarDatos/$1');
    $routes->GET('entrenamientos/registro/(:segment)', 'GimnasioEntrenamientos::registro/$1');
    $routes->POST('entrenamientos/guardar-serie', 'GimnasioEntrenamientos::guardarSerie');
    $routes->POST('entrenamientos/eliminar-serie/(:num)', 'GimnasioEntrenamientos::eliminarSerie/$1');
    $routes->POST('entrenamientos/actualizar-serie/(:num)', 'GimnasioEntrenamientos::actualizarSerie/$1');
    $routes->GET('entrenamientos/ultimo-valor/(:num)', 'GimnasioEntrenamientos::ultimoValor/$1');
    $routes->GET('entrenamientos/ultima-sesion/(:num)', 'GimnasioEntrenamientos::ultimaSesion/$1');
    $routes->POST('entrenamientos/reordenar-ejercicio', 'GimnasioEntrenamientos::reordenarEjercicio');
    $routes->POST('entrenamientos/reutilizar/(:num)', 'GimnasioEntrenamientos::reutilizar/$1');


    $routes->GET('entrenamientos/resumen/(:num)', 'GimnasioEntrenamientos::resumen/$1');


    // PLANTILLAS
    $routes->GET('plantillas', 'GimnasioPlantillas::index');
    $routes->POST('plantillas/crear', 'GimnasioPlantillas::crear');
    $routes->POST('plantillas/eliminar/(:num)', 'GimnasioPlantillas::eliminar/$1');
    $routes->POST('plantillas/renombrar/(:num)', 'GimnasioPlantillas::renombrar/$1');
    $routes->GET('plantillas/editar/(:num)', 'GimnasioPlantillas::editar/$1');
    $routes->POST('plantillas/guardar-serie', 'GimnasioPlantillas::guardarSerie');
    $routes->POST('plantillas/eliminar-serie/(:num)', 'GimnasioPlantillas::eliminarSerie/$1');
    $routes->POST('plantillas/actualizar-serie/(:num)', 'GimnasioPlantillas::actualizarSerie/$1');
    $routes->POST('plantillas/reordenar-ejercicio', 'GimnasioPlantillas::reordenarEjercicio');
    $routes->POST('plantillas/aplicar/(:num)', 'GimnasioPlantillas::aplicar/$1');
    $routes->POST('plantillas/guardar-desde-entrenamiento/(:num)', 'GimnasioPlantillas::guardarDesdeEntrenamiento/$1');
});


// MESOCICLOS
$routes->group('gimnasio', ['filter' => 'admin'], static function ($r) {
    $r->GET('mesociclos',                                       'GimnasioMesociclos::index');
    $r->match(['GET', 'POST'],   'mesociclos/nuevo',             'GimnasioMesociclos::nuevo');
    $r->GET('mesociclos/(:num)',                                'GimnasioMesociclos::ver/$1');
    $r->match(['GET', 'POST'], 'mesociclos/(:num)/bloque/nuevo',  'GimnasioMesociclos::bloqueNuevo/$1');
    $r->GET('mesociclos/(:num)/simplificado',                   'GimnasioMesociclos::simplificado/$1');
    $r->match(['GET', 'POST'], 'mesociclos/(:num)/asignar/(:num)', 'GimnasioMesociclos::asignar/$1/$2');


    $r->match(['GET', 'POST'], 'mesociclos/(:num)/generar', 'GimnasioMesociclos::generar/$1');   // genera lote
    $r->POST('mesociclos/bloque/(:num)/hecho', 'GimnasioMesociclos::marcarHecho/$1');
    $r->POST('mesociclos/(:num)/deshacer', 'GimnasioMesociclos::deshacerUltimoHecho/$1');

    // Paso previo: formulario de ajuste (solo se permite si no quedan pendientes)
    $r->GET('mesociclos/(:num)/ajustar', 'GimnasioMesociclos::ajustar/$1');
    $r->POST('mesociclos/(:num)/ajustar', 'GimnasioMesociclos::ajustarPOST/$1');

    // BILBO
    $r->match(['GET', 'POST'], 'mesociclos/(:num)/generar/bilbo', 'GimnasioMesociclos::generarBilbo/$1');
});


// --- API para AJAX del diario ---
$routes->group('api', ['filter' => 'admin', 'namespace' => 'App\Controllers\Comidas'], static function ($r) {
    // Buscador y detalle de alimentos
    $r->GET('alimentos', 'Diario::buscarAlimentos');       // /api/alimentos?q=...
    $r->GET('alimentos/(:num)', 'Diario::alimento/$1');    // /api/alimentos/{id}

    // Ingestas
    $r->GET('ingestas/(:segment)/(:segment)', 'Diario::ingestasAjax/$1/$2'); // /api/ingestas/{fecha}/{tipo}
    $r->POST('add', 'Diario::addAjax');                     // /api/add
    $r->POST('delete/(:num)', 'Diario::deleteAjax/$1');     // /api/delete/{id}
    $r->POST('edit/(:num)', 'Diario::editAjax/$1');         // /api/edit/{id}
});


// === Rutas módulo Comidas (app/Config/Routes.php) ===
$routes->group('comidas', ['filter' => 'admin', 'namespace' => 'App\Controllers\Comidas'], static function ($routes) {

    // --- Diario ---
    $routes->group('diario', static function ($r) {
        $r->GET('hoy', 'Diario::hoy');
        $r->GET('top-dias', 'Diario::topDias'); // Top 28 mejores días
        $r->GET('porciones/(:num)', 'Diario::porciones/$1'); // AJAX porciones
        $r->GET('(:segment)/nutrientes', 'Diario::nutrientes/$1');


        // rutas CRUD
        $r->POST('add', 'Diario::add');
        $r->POST('edit/(:num)', 'Diario::edit/$1');
        $r->POST('delete/(:num)', 'Diario::delete/$1');

        // Diario con fecha dinámica (YYYY-MM-DD)
        // ⚠️ importante: de más específico a más genérico
        $r->GET('(:segment)/seleccionar-tipo', 'Diario::seleccionarTipo/$1');
        $r->GET('(:segment)/(:segment)', 'Diario::verTipo/$1/$2');
        $r->GET('(:segment)', 'Diario::ver/$1');
    });


    // Alimentos controlados
    $routes->get('alimentos-control', 'AlimentosControl::index', ['as' => 'comidas.alimentos_control.index']);
    $routes->post('alimentos-control/add', 'AlimentosControl::add', ['as' => 'comidas.alimentos_control.add']);
    $routes->get('alimentos-control/edit/(:num)', 'AlimentosControl::edit/$1', ['as' => 'comidas.alimentos_control.edit']);
    $routes->post('alimentos-control/edit/(:num)', 'AlimentosControl::edit/$1'); // para procesar el formulario
    $routes->get('alimentos-control/delete/(:num)', 'AlimentosControl::delete/$1', ['as' => 'comidas.alimentos_control.delete']);


    // --- Alimentos ---
    $routes->group('alimentos', static function ($r) {
        $r->GET('/', 'Alimentos::index');
        $r->GET('ranking/(:segment)', 'Alimentos::ranking/$1');
        $r->GET('create', 'Alimentos::create');
        $r->POST('store', 'Alimentos::store');
        $r->GET('edit/(:num)', 'Alimentos::edit/$1');
        $r->POST('update/(:num)', 'Alimentos::update/$1');
        $r->POST('preview', 'Alimentos::preview');
        $r->POST('delete/(:num)', 'Alimentos::delete/$1');
    });



    // --- Recetas ---
    $routes->group('recetas', static function ($r) {
        $r->GET('/', 'Recetas::index');
        $r->GET('create', 'Recetas::create');
        $r->POST('store', 'Recetas::store');
        $r->GET('edit/(:num)', 'Recetas::edit/$1');
        $r->POST('update/(:num)', 'Recetas::update/$1');
        $r->POST('delete/(:num)',   'Recetas::delete/$1');

        // AJAX ingredientes (mismo patrón que /api del diario)
        $r->GET('ingredientes/(:num)', 'Recetas::ingredientesAjax/$1');           // listar
        $r->POST('ingredientes/(:num)/add', 'Recetas::addIngredienteAjax/$1');    // añadir
        $r->POST('ingrediente/(:num)/edit', 'Recetas::editIngredienteAjax/$1');   // editar gramos
        $r->POST('ingrediente/(:num)/delete', 'Recetas::deleteIngredienteAjax/$1'); // eliminar
    });

    // --- Objetivos ---
    $routes->group('objetivos', static function ($r) {
        $r->GET('/', 'Objetivos::index');
        $r->GET('create', 'Objetivos::create');
        $r->POST('store', 'Objetivos::store');
        $r->GET('edit/(:num)', 'Objetivos::edit/$1');
        $r->POST('update/(:num)', 'Objetivos::update/$1');
        $r->GET('delete/(:num)', 'Objetivos::delete/$1');
    });

    // --- Porciones ---
    $routes->group('porciones', static function ($r) {
        $r->GET('alimento/(:num)', 'Porciones::index/$1');   // listar porciones de un alimento
        $r->GET('create/(:num)',  'Porciones::create/$1');   // form nueva porción
        $r->POST('store',         'Porciones::store');       // guardar nueva
        $r->GET('edit/(:num)',    'Porciones::edit/$1');     // form editar
        $r->POST('update/(:num)', 'Porciones::update/$1');   // actualizar
        $r->GET('delete/(:num)',  'Porciones::delete/$1');   // eliminar

        // AJAX (para editar proporciones sin salir de la pantalla de la receta)
        $r->GET('ajax/(:num)',          'Porciones::listAjax/$1');
        $r->POST('ajax/store',          'Porciones::storeAjax');
        $r->POST('ajax/(:num)/update',  'Porciones::updateAjax/$1');
        $r->POST('ajax/(:num)/delete',  'Porciones::deleteAjax/$1');
    });
    // PESO
    $routes->group('peso', ['namespace' => 'App\Controllers\Comidas'], static function ($routes) {
        $routes->GET('/',              'Peso::index');
        $routes->POST('guardar',       'Peso::store');
        $routes->GET('eliminar/(:num)', 'Peso::delete/$1');
        $routes->GET('ultimo-mes',     'Peso::ultimoMesJson'); // opcional
        $routes->GET('importar',       'Peso::importarForm');
        $routes->POST('importar',      'Peso::importar');
    });
});


$routes->group('youtube', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/',                                'Youtube::index');
    $routes->match(['GET', 'POST'], 'crear',          'Youtube::crearLista');

    // Editar lista por slug
    $routes->GET('(:segment)/editar',  'Youtube::editarLista/$1');
    $routes->POST('(:segment)/editar', 'Youtube::actualizarLista/$1');


    // IMPORTAR (requiere slug)  /youtube/{slug}/importar
    $routes->GET('(:segment)/importar',              'Youtube::importarForm/$1');
    $routes->POST('(:segment)/importar',             'Youtube::importarProcesar/$1');

    // Catch-all de una sola pieza (ver lista)
    $routes->GET('(:segment)',                       'Youtube::ver/$1');

    $routes->POST('toggle-visto/(:num)',             'Youtube::toggleVisto/$1');
    $routes->POST('toggle-relevante/(:num)',         'Youtube::toggleRelevante/$1');
    $routes->POST('toggle-largo/(:num)',             'Youtube::toggleLargo/$1');
});



// app/Config/Routes.php

$routes->group('rodajes', ['filter' => 'admin'], static function ($routes) {

    // ---- Proyectos de rodaje ----
    $routes->GET('/',                 'Rodajes::index');
    $routes->GET('create',            'Rodajes::create');
    $routes->POST('store',            'Rodajes::store');
    $routes->GET('edit/(:num)',       'Rodajes::edit/$1');
    $routes->POST('update/(:num)',    'Rodajes::update/$1');
    $routes->GET('delete/(:num)',     'Rodajes::delete/$1');

    // ---- Vínculo con Sesiones (módulos independientes, se pasan datos) ----
    $routes->POST('desde-sesion/(:num)',  'Rodajes::desdeSesion/$1');
    $routes->POST('(:num)/sincronizar',   'Rodajes::sincronizar/$1');

    // ---- Modo plató (móvil): marcar tomas hechas/repetir/descartadas ----
    // ---- Flujo de stock: ideas → temáticas → revisar → ubicaciones → momento → setups → plan ----
    $routes->GET('(:num)/ideas',                          'RodajesFlujo::ideas/$1');
    $routes->POST('(:num)/ideas/subir',                   'RodajesFlujo::ideasSubir/$1');
    $routes->POST('(:num)/ideas/texto',                   'RodajesFlujo::ideasTexto/$1');
    $routes->POST('(:num)/ideas/sesion',                  'RodajesFlujo::crearSesion/$1');
    $routes->GET('(:num)/tematicas',                      'RodajesFlujo::tematicas/$1');
    $routes->POST('(:num)/tematicas/mover',               'RodajesFlujo::tematicasMover/$1');
    $routes->POST('(:num)/tematicas/(:num)/guardar',      'RodajesFlujo::tematicaGuardar/$1/$2');
    $routes->POST('(:num)/tematicas/(:num)/borrar',       'RodajesFlujo::tematicaBorrar/$1/$2');
    $routes->GET('(:num)/revisar',                        'RodajesFlujo::revisar/$1');
    $routes->POST('(:num)/revisar/(:num)',                'RodajesFlujo::revisarAccion/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/variante',       'RodajesFlujo::varianteCrear/$1/$2');
    $routes->POST('(:num)/variantes/(:num)/borrar',       'RodajesFlujo::varianteBorrar/$1/$2');
    $routes->POST('(:num)/variantes/(:num)/principal',    'RodajesFlujo::variantePrincipal/$1/$2');
    $routes->POST('(:num)/variantes/(:num)/separar',      'RodajesFlujo::varianteSeparar/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/a-variante',     'RodajesFlujo::tomaAVariante/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/titulo',         'RodajesFlujo::tomaTitulo/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/tematica',       'RodajesFlujo::tomaTematica/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/rapida',         'RodajesFlujo::tomaRapida/$1/$2');
    $routes->POST('(:num)/variantes/(:num)/texto',        'RodajesFlujo::varianteTexto/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/variantes/orden', 'RodajesFlujo::variantesOrden/$1/$2');
    $routes->GET('(:num)/ubicaciones',                    'RodajesFlujo::ubicaciones/$1');
    $routes->POST('(:num)/ubicaciones/crear',             'RodajesFlujo::ubicacionCrear/$1');
    $routes->POST('(:num)/ubicaciones/orden',             'RodajesFlujo::ubicacionesOrden/$1');
    $routes->POST('(:num)/ubicaciones/(:num)/guardar',    'RodajesFlujo::ubicacionGuardar/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/mover',      'RodajesFlujo::ubicacionMover/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/setup-orden', 'RodajesFlujo::zonaSetupMover/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/imagen',     'RodajesFlujo::ubicacionImagen/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/fusionar',   'RodajesFlujo::ubicacionFusionar/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/borrar',     'RodajesFlujo::ubicacionBorrar/$1/$2');
    $routes->POST('(:num)/ubicaciones/(:num)/punto',      'RodajesFlujo::puntoCrear/$1/$2');
    $routes->POST('(:num)/puntos/(:num)/borrar',          'RodajesFlujo::puntoBorrar/$1/$2');
    $routes->POST('(:num)/puntos/(:num)/guardar',         'RodajesFlujo::puntoGuardar/$1/$2');
    $routes->POST('(:num)/puntos/(:num)/mover',           'RodajesFlujo::puntoMover/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/asignar',        'RodajesFlujo::asignar/$1/$2');
    $routes->POST('(:num)/escenas/(:num)/copiar-zona',    'RodajesFlujo::copiarAZona/$1/$2');
    $routes->GET('(:num)/formato',                        'RodajesFlujo::formato/$1');
    $routes->GET('(:num)/momento',                        'RodajesFlujo::momento/$1');
    $routes->GET('(:num)/setups',                         'RodajesFlujo::setups/$1');
    $routes->POST('(:num)/setups/crear',                  'RodajesFlujo::setupCrear/$1');
    $routes->POST('(:num)/setups/orden',                  'RodajesFlujo::setupsOrden/$1');
    $routes->POST('(:num)/setups/(:num)/duplicar',        'RodajesFlujo::setupDuplicar/$1/$2');
    $routes->POST('(:num)/setups/(:num)/guardar',         'RodajesFlujo::setupGuardar/$1/$2');
    $routes->POST('(:num)/setups/(:num)/borrar',          'RodajesFlujo::setupBorrar/$1/$2');
    $routes->POST('(:num)/setups/(:num)/imagen',          'RodajesFlujo::setupImagen/$1/$2');
    $routes->GET('(:num)/props',                          'RodajesFlujo::props/$1');
    $routes->POST('(:num)/props/marcar',                  'RodajesFlujo::propMarcar/$1');
    $routes->POST('(:num)/props/nuevo',                   'RodajesFlujo::propNuevo/$1');
    $routes->GET('(:num)/plan',                           'RodajesFlujo::plan/$1');
    $routes->POST('(:num)/plan/foto',                     'RodajesFlujo::planFoto/$1');
    $routes->POST('(:num)/plan/prioridad',                'RodajesFlujo::prioridad/$1');
    $routes->POST('(:num)/escenas/(:num)/rodaje-mover',   'RodajesFlujo::tomaRodajeMover/$1/$2');
    $routes->POST('(:num)/variantes/(:num)/toma',         'RodajesFlujo::varianteToma/$1/$2');

    $routes->GET('(:num)/plato',                     'Rodajes::plato/$1');
    $routes->POST('(:num)/plato/reiniciar',          'Rodajes::reiniciarPlato/$1');
    $routes->POST('(:num)/escenas/(:num)/toma',      'Rodajes::toma/$1/$2');
    

    // ---- Escenas (anidadas bajo proyecto) ----
    $routes->GET('(:num)/escenas',                        'RodajesEscenas::index/$1');
    $routes->GET('(:num)/escenas/create',                 'RodajesEscenas::create/$1');
    $routes->POST('(:num)/escenas/store',                 'RodajesEscenas::store/$1');
    $routes->GET('(:num)/escenas/edit/(:num)',            'RodajesEscenas::edit/$1/$2');
    $routes->POST('(:num)/escenas/update/(:num)',         'RodajesEscenas::update/$1/$2');
    $routes->GET('(:num)/escenas/delete/(:num)',          'RodajesEscenas::delete/$1/$2');
    $routes->get('(:num)/dialogos',                       'RodajesEscenas::dialogos/$1');

    // Imágenes de referencia (borrado)
    $routes->GET('(:num)/escenas/(:num)/imagen/delete/(:num)', 'RodajesEscenas::deleteImage/$1/$2/$3');

    // ---- Pizarra: columnas por bloque/ubicación/soporte/estado, tarjetas arrastrables ----
    // (sustituye a la antigua ruta escenas/reordenar, que no tenía método)
    $routes->POST('(:num)/pizarra/guardar',               'RodajesPizarra::guardar/$1');
    $routes->POST('(:num)/pizarra/escena',                'RodajesPizarra::escena/$1');
    $routes->GET('(:num)/pizarra',                        'RodajesPizarra::index/$1');
    $routes->GET('(:num)/pizarra/(:segment)',             'RodajesPizarra::index/$1/$2');

    // Ver escena (detalle)
    $routes->GET('(:num)/escenas/show/(:num)', 'RodajesEscenas::show/$1/$2');
    // Storyboard
    $routes->GET('(:num)/escenas/storyboard', 'RodajesEscenas::storyboard/$1');
    $routes->GET('(:num)/escenas/ordenrodaje', 'RodajesEscenas::storyboardPorClasificacion/$1');
});


$routes->group('enlaces', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Enlaces::index');
    $routes->GET('buscar-resultados', 'Enlaces::buscarResultados'); // AJAX: solo la lista de resultados (búsqueda en vivo)
    $routes->GET('etiquetas-disponibles', 'Enlaces::etiquetasDisponibles');
    $routes->GET('crear', 'Enlaces::crear');
    $routes->POST('guardar', 'Enlaces::guardar');
    $routes->GET('editar/(:num)', 'Enlaces::editar/$1');
    $routes->POST('actualizar/(:num)', 'Enlaces::actualizar/$1');
    $routes->GET('borrar/(:num)', 'Enlaces::borrar/$1');
    $routes->POST('varios', 'Enlaces::varios'); // AJAX: accion=borrar|archivar sobre ids[] (modo «Seleccionar»)


    // gestión de categorías
    $routes->GET('categorias', 'Enlaces::categorias');
    $routes->POST('categorias/guardar', 'Enlaces::guardarCategoria');
    $routes->POST('categorias/descripcion/(:num)', 'Enlaces::descripcionCategoria/$1');
    $routes->GET('categorias/borrar/(:num)', 'Enlaces::borrarCategoria/$1');


    // gestión de etiquetas
    $routes->GET('etiquetas', 'Enlaces::etiquetas');
    $routes->POST('etiquetas/guardar', 'Enlaces::guardarEtiqueta');
    $routes->POST('etiquetas/renombrar/(:num)', 'Enlaces::renombrarEtiqueta/$1');
    $routes->POST('etiquetas/fusionar', 'Enlaces::fusionarEtiquetas');
    $routes->POST('etiquetas/borrar-sin-uso', 'Enlaces::borrarEtiquetasSinUso');
    $routes->GET('etiquetas/borrar/(:num)', 'Enlaces::borrarEtiqueta/$1');


    // ajax
    $routes->POST('toggle-visto/(:num)', 'Enlaces::toggleVisto/$1');
    $routes->POST('sugerir-etiquetas', 'Enlaces::sugerirEtiquetas');        // AJAX: etiquetas propuestas por IA (revisión «sin título»)


    // Página tipo Notion:
    $routes->GET('pagina/(:num)', 'Enlaces::pagina/$1');

    $routes->POST('pagina/guardar/(:num)', 'Enlaces::guardarDoc/$1');        // guarda el HTML del editor en extra
    $routes->POST('editor-upload/(:num)', 'Enlaces::editorUpload/$1');       // subida de imágenes del editor


    $routes->GET('importar', 'Enlaces::importarForm');
    $routes->POST('importar', 'Enlaces::importarUpload');

    // Propuestas de la IA para los sin título (ya en uso; aquí solo se confirman)
    $routes->GET('revision/filas',                  'EnlacesPropuestas::index');          // revisión por filas
    $routes->POST('revision/aceptar/(:num)',        'EnlacesPropuestas::aceptar/$1');     // AJAX: tal cual, con título nuevo o editado
    $routes->POST('revision/aceptar-varias',        'EnlacesPropuestas::aceptarVarias');  // AJAX: ids[]
    $routes->POST('revision/fuera/(:num)',          'EnlacesPropuestas::fuera/$1');       // AJAX: archivar
    $routes->POST('revision/estrellas/(:num)',      'EnlacesPropuestas::estrellas/$1');   // AJAX: estrellas (0–5) sin aceptar la fila
    $routes->POST('revision/desarchivar/(:num)',    'EnlacesPropuestas::desarchivar/$1'); // AJAX: deshacer «Fuera»
    $routes->POST('revision/rehacer',               'EnlacesPropuestas::rehacer');        // AJAX: con IA, rehace lo puesto a ciegas (una tanda)
    $routes->POST('preparar',                       'EnlacesPropuestas::preparar');       // AJAX: leer webs + proponer + colocar (una tanda)

    $routes->GET('revision',               'Enlaces::revision');              // dashboard de revisión
    $routes->GET('revision/item',          'Enlaces::revisionItem');          // coge el primero pendiente
    $routes->GET('revision/item/(:num)',   'Enlaces::revisionItem/$1');       // revisar uno concreto

    $routes->POST('revision/guardar/(:num)', 'Enlaces::revisionGuardar/$1');  // guarda y va al siguiente
    $routes->POST('revision/borrar/(:num)',  'Enlaces::revisionBorrar/$1');   // borra y va al siguiente
    $routes->POST('revision/saltar/(:num)',  'Enlaces::revisionSaltar/$1');   // siguiente sin cambios

    // Autor, texto original y miniatura de cada enlace (tabla enlaces_info)
    $routes->POST('info',                      'EnlacesInfo::ver');           // AJAX: de una URL, al pegarla
    $routes->POST('info/comprobar',            'EnlacesInfo::comprobar');     // AJAX: vuelve a mirar un «quizá roto»
    $routes->POST('info/siguiente',            'EnlacesInfo::siguiente');     // AJAX: completa uno de los que faltan

    // Repaso diario: una tarjeta al azar, una decisión, racha
    $routes->GET('repaso',                     'Enlaces::repaso');
    $routes->POST('repaso/accion/(:num)',      'Enlaces::repasoAccion/$1');   // AJAX: decide y devuelve la siguiente
    $routes->POST('repaso/deshacer/(:num)',    'Enlaces::repasoDeshacer/$1'); // AJAX: id de enlaces_repasos
    $routes->POST('desarchivar/(:num)',        'Enlaces::desarchivar/$1');    // AJAX desde el listado

    // Descubre: la red de conocimiento sobre lo guardado (no toca el listado)
    $routes->GET('descubre',                        'EnlacesRed::index');
    $routes->GET('descubre/momento/(:segment)',     'EnlacesRed::momento/$1');
    $routes->GET('descubre/buscar',                 'EnlacesRed::buscar');             // AJAX: sin IA, mientras se escribe
    $routes->GET('descubre/hilo/(:num)',            'EnlacesRed::hilo/$1');            // AJAX: «Tira del hilo», sin IA
    $routes->POST('descubre/consultar',             'EnlacesRed::consultar');          // AJAX: con IA
    $routes->GET('descubre/temas',                  'EnlacesRed::temas');
    $routes->GET('descubre/temas/(:num)',           'EnlacesRed::tema/$1');
    $routes->GET('descubre/sueltos',                'EnlacesRed::sueltos');
    $routes->POST('descubre/colocar',               'EnlacesRed::colocar');            // AJAX: con IA, por tandas
    $routes->GET('descubre/grupo/(:num)',           'EnlacesRed::grupo/$1');
    $routes->POST('descubre/grupo/(:num)',          'EnlacesRed::guardarGrupo/$1');
    $routes->POST('descubre/enlace/(:num)/marca',   'EnlacesRed::marca/$1');           // AJAX
    $routes->POST('descubre/enlace/(:num)/mover',   'EnlacesRed::mover/$1');           // AJAX
    $routes->GET('descubre/cruces',                 'EnlacesRed::cruces');
    $routes->POST('descubre/cruces/(:num)/estado',  'EnlacesRed::cruceEstado/$1');     // AJAX
    $routes->GET('descubre/frentes',                'EnlacesRed::frentes');
    $routes->POST('descubre/frentes/perfil',        'EnlacesRed::guardarPerfil');
    $routes->POST('descubre/frente',                'EnlacesRed::guardarFrente');
    $routes->GET('descubre/frente/(:num)',          'EnlacesRed::frente/$1');
    $routes->POST('descubre/frente/(:num)',         'EnlacesRed::guardarFrente/$1');
    $routes->POST('descubre/frente/(:num)/estado',  'EnlacesRed::frenteEstado/$1');    // AJAX
    $routes->POST('descubre/frente/(:num)/pensar',  'EnlacesRed::pensar/$1');          // AJAX: con IA
    $routes->POST('descubre/frente/(:num)/recopilar', 'EnlacesRed::recopilar/$1');     // AJAX por pasos: todo lo que tienes
    $routes->POST('descubre/frente/(:num)/documento', 'EnlacesRed::documento/$1');     // AJAX por pasos: documento
    $routes->GET('descubre/frente/(:num)/documento.md', 'EnlacesRed::documentoMd/$1');



});

$routes->group('journal', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('', 'Journal::index');
    $routes->GET('grid', 'Journal::grid');
    $routes->GET('edit/(:num)', 'Journal::edit/$1');
    $routes->POST('edit/(:num)', 'Journal::edit/$1');
    $routes->POST('create', 'Journal::create');
    $routes->POST('delete/(:num)', 'Journal::delete/$1');
    $routes->POST('delete-image/(:num)', 'Journal::deleteImage/$1');
    $routes->POST('toggle-current/(:num)', 'Journal::toggleCurrent/$1');
    $routes->POST('add-time/(:num)', 'Journal::addTime/$1');
    $routes->POST('add-log/(:num)', 'Journal::addLog/$1');
    $routes->GET('get-logs/(:num)', 'Journal::getLogs/$1');
    $routes->POST('update-log/(:num)', 'Journal::updateLog/$1');

    // ---- Subtareas (checklist tachable dentro de una tarea) ----
    $routes->POST('subtasks/(:num)/crear', 'Journal::subtaskCreate/$1');
    $routes->POST('subtasks/(:num)/editar', 'Journal::subtaskUpdate/$1');
    $routes->POST('subtasks/(:num)/toggle', 'Journal::subtaskToggle/$1');
    $routes->POST('subtasks/(:num)/borrar', 'Journal::subtaskDelete/$1');
    $routes->POST('subtasks/(:num)/add-time', 'Journal::subtaskAddTime/$1');
    $routes->POST('subtasks/reordenar', 'Journal::subtaskReorder');
    $routes->POST('tasks/(:num)/sugerir-subtareas', 'Journal::suggestSubtasks/$1');
    $routes->POST('tasks/(:num)/completar', 'Journal::completeTask/$1');

    // ---- Materiales (histórico de archivos de referencia por tarea) ----
    $routes->POST('tasks/(:num)/materiales', 'Journal::taskFileUpload/$1');
    $routes->POST('materiales/(:num)/editar', 'Journal::taskFileUpdate/$1');
    $routes->POST('materiales/(:num)/borrar', 'Journal::taskFileDelete/$1');

    // ---- Enlaces (URL + texto libre por tarea) ----
    $routes->POST('tasks/(:num)/enlaces', 'Journal::taskLinkCreate/$1');
    $routes->POST('enlaces/(:num)/editar', 'Journal::taskLinkUpdate/$1');
    $routes->POST('enlaces/(:num)/borrar', 'Journal::taskLinkDelete/$1');

    // ---- ¿Qué hago ahora? ----
    $routes->GET('que-hacer', 'Journal::queHacer');
    $routes->POST('categorias/(:num)/peso', 'Journal::actualizarPeso/$1');

    // ---- Focalizar: selección de la selección (subconjunto de las estrellas) ----
    $routes->GET('focalizar', 'Journal::focalizar');
    $routes->POST('focalizar/toggle/(:num)', 'Journal::toggleFocalizar/$1');
    $routes->POST('focalizar/orden', 'Journal::ordenarFocalizar');

    // ---- "Fáciles": lo marcado con rayo, de todas las categorías ----
    $routes->GET('faciles', 'Journal::faciles');
    $routes->POST('facil/tarea/(:num)', 'Journal::toggleFacil/tarea/$1');
    $routes->POST('facil/subtarea/(:num)', 'Journal::toggleFacil/subtarea/$1');

    // ∞: la tarea es un loop (crea, recupera o archiva el suyo en Loops)
    $routes->POST('loop/(:num)', 'Journal::toggleLoop/$1');
});

// ---- Hogar: checklist rutinario de tareas por habitación ----
$routes->group('hogar', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Hogar::index');
    $routes->GET('ahora', 'Hogar::ahora');
    $routes->GET('pendientes', 'Hogar::pendientes');
    $routes->GET('gestionar', 'Hogar::gestionar');

    $routes->GET('habitaciones/nueva', 'Hogar::nuevaHabitacion');
    $routes->POST('habitaciones/crear', 'Hogar::crearHabitacion');
    $routes->GET('habitaciones/editar/(:num)', 'Hogar::editarHabitacion/$1');
    $routes->POST('habitaciones/actualizar/(:num)', 'Hogar::actualizarHabitacion/$1');
    $routes->POST('habitaciones/borrar/(:num)', 'Hogar::borrarHabitacion/$1');
    $routes->POST('habitaciones/reordenar', 'Hogar::reordenarHabitaciones');

    $routes->GET('tareas/editar/(:num)', 'Hogar::editarTarea/$1');
    $routes->GET('tareas/(:num)/historial', 'Hogar::historialTarea/$1');
    $routes->POST('tareas/logs/(:num)/borrar', 'Hogar::borrarLog/$1');
    $routes->POST('tareas/logs/(:num)/tiempo', 'Hogar::tiempoLog/$1');
    $routes->POST('tareas/(:num)/empezar', 'Hogar::empezarTarea/$1');
    $routes->POST('tareas/(:num)/terminar', 'Hogar::terminarTarea/$1');
    $routes->POST('tareas/(:num)/dejar', 'Hogar::dejarTarea/$1');
    $routes->POST('tareas/actualizar/(:num)', 'Hogar::actualizarTarea/$1');
    $routes->POST('tareas/borrar/(:num)', 'Hogar::borrarTarea/$1');
    $routes->POST('tareas/crear', 'Hogar::crearTarea');
    $routes->POST('tareas/reordenar', 'Hogar::reordenarTareas');
    $routes->POST('tareas/(:num)/marcar', 'Hogar::marcarTarea/$1');
    $routes->POST('tareas/(:num)/renovar', 'Hogar::renovarTarea/$1');

    $routes->POST('(:num)/renovar-todo', 'Hogar::renovarTodo/$1');
    $routes->GET('(:num)', 'Hogar::habitacion/$1');
});

// ---- Sesiones: seguimiento de sesiones de fotografía/vídeo tipo stock ----
// 'idea' es un estado más del pipeline (idea -> planificacion -> ... ->
// completado): no hay rutas ni controlador aparte para ideas, se crean y
// gestionan igual que cualquier sesión.
$routes->group('sesiones', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Sesiones::index');
    $routes->GET('crear', 'Sesiones::create');
    $routes->POST('guardar', 'Sesiones::store');
    $routes->GET('(:num)', 'Sesiones::show/$1');
    $routes->GET('(:num)/editar', 'Sesiones::edit/$1');
    $routes->POST('(:num)/actualizar', 'Sesiones::update/$1');
    $routes->POST('(:num)/borrar', 'Sesiones::delete/$1');
    $routes->POST('(:num)/estado', 'Sesiones::estado/$1');
    $routes->POST('(:num)/toggle-pausada', 'Sesiones::togglePausada/$1');
    $routes->POST('(:num)/entrega-modelos', 'Sesiones::entregaModelos/$1');

    $routes->POST('(:num)/situaciones/crear', 'Sesiones::situacionCrear/$1');
    $routes->POST('(:num)/situaciones/reordenar', 'Sesiones::situacionReordenar/$1');
    $routes->POST('(:num)/situaciones/(:num)/borrar', 'Sesiones::situacionBorrar/$1/$2');
    $routes->GET('(:num)/situaciones/(:num)/exportar', 'Sesiones::exportarSituacion/$1/$2');

    $routes->POST('(:num)/equipo/agregar', 'Sesiones::equipoAgregar/$1');
    $routes->POST('(:num)/equipo/copiar', 'Sesiones::equipoCopiar/$1');
    $routes->POST('(:num)/equipo/(:num)/tipo', 'Sesiones::equipoTipo/$1/$2');
    $routes->POST('(:num)/equipo/(:num)/editar', 'Sesiones::equipoEditar/$1/$2');
    $routes->POST('(:num)/equipo/(:num)/toggle', 'Sesiones::equipoToggle/$1/$2');
    $routes->POST('(:num)/equipo/(:num)/borrar', 'Sesiones::equipoBorrar/$1/$2');

    $routes->POST('(:num)/moodboard/subir', 'Sesiones::moodboardSubir/$1');
    $routes->POST('(:num)/moodboard/enlace', 'Sesiones::moodboardAgregarEnlace/$1');
    $routes->POST('(:num)/moodboard/(:num)/borrar', 'Sesiones::moodboardBorrar/$1/$2');
    $routes->POST('(:num)/moodboard/(:num)/vincular', 'Sesiones::moodboardVincular/$1/$2');

    $routes->POST('(:num)/releases/subir', 'Sesiones::releaseSubir/$1');
    $routes->POST('(:num)/releases/(:num)/borrar', 'Sesiones::releaseBorrar/$1/$2');

    $routes->POST('(:num)/mensajes/crear', 'Sesiones::mensajeModeloCrear/$1');
    $routes->POST('(:num)/mensajes/(:num)/borrar', 'Sesiones::mensajeModeloBorrar/$1/$2');

    $routes->GET('(:num)/exportar', 'Sesiones::exportar/$1');
    // Brief: hora en cada ubicación del rodaje vinculado
    $routes->POST('(:num)/ubicaciones/(:num)/hora', 'Sesiones::ubicacionHora/$1/$2');
    // Modelos: perfiles reutilizables + opciones de ropa (elegidas por sesión)
    $routes->POST('(:num)/modelos/agregar', 'Sesiones::modeloAgregar/$1');
    $routes->POST('(:num)/modelos/(:num)/quitar', 'Sesiones::modeloQuitar/$1/$2');
    $routes->POST('(:num)/modelos/(:num)/guardar', 'Sesiones::modeloGuardar/$1/$2');
    $routes->POST('(:num)/modelos/(:num)/fotos/subir', 'Sesiones::fotoPerfilSubir/$1/$2');
    $routes->POST('(:num)/modelos/(:num)/fotos/(:num)/borrar', 'Sesiones::fotoPerfilBorrar/$1/$2/$3');
    $routes->POST('(:num)/modelos/(:num)/fotos/(:num)/principal', 'Sesiones::fotoPerfilPrincipal/$1/$2/$3');
    $routes->POST('(:num)/modelos/(:num)/ropa/crear', 'Sesiones::ropaCrear/$1/$2');
    $routes->POST('(:num)/modelos/(:num)/ropa/(:num)/borrar', 'Sesiones::ropaBorrar/$1/$2/$3');
    $routes->POST('(:num)/modelos/(:num)/ropa/(:num)/elegir', 'Sesiones::ropaElegir/$1/$2/$3');
});

// ---- Recordatorios: fechas de eventos recurrentes (ITV, DNI, vacunas, etc.) ----
$routes->group('recordatorios', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Recordatorios::index');
    $routes->GET('nuevo', 'Recordatorios::nuevo');
    $routes->POST('crear', 'Recordatorios::crear');
    $routes->GET('editar/(:num)', 'Recordatorios::editar/$1');
    $routes->POST('actualizar/(:num)', 'Recordatorios::actualizar/$1');
    $routes->POST('borrar/(:num)', 'Recordatorios::borrar/$1');
    $routes->POST('(:num)/renovar', 'Recordatorios::renovar/$1');
});

// ---- Braintogram: ingesta y log de mensajes de un bot de Telegram ----
// Webhook público: Telegram no puede autenticarse, así que esta ruta va SIN
// filtro auth. Se protege en su lugar con el secret token de setWebhook
// (ver Braintogram::webhook / braintogram.webhookSecret en .env).
$routes->POST('braintogram/webhook', 'Braintogram::webhook');

$routes->group('braintogram', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Braintogram::index');
    $routes->GET('ayuda', 'Braintogram::ayuda');
    $routes->GET('(:num)', 'Braintogram::ver/$1');
});

// ---- Inspiración: galería de imágenes clasificadas por la IA + tableros ----
$routes->GET('relacionado', 'Relacionado::index', ['filter' => 'admin']);

$routes->group('notas', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Notas::index');
    $routes->GET('(:num)', 'Notas::index/$1'); // una sola nota (enlace del bot)
    $routes->POST('crear', 'Notas::crear');
    $routes->POST('(:num)/editar', 'Notas::editar/$1');
    $routes->POST('(:num)/archivar', 'Notas::archivar/$1');
    $routes->POST('(:num)/fijar', 'Notas::fijar/$1');
    $routes->POST('(:num)/hecha', 'Notas::hecha/$1');
    $routes->POST('(:num)/borrar', 'Notas::borrar/$1');
    $routes->POST('(:num)/journal', 'Notas::journal/$1');
    $routes->POST('(:num)/tarea', 'Notas::tarea/$1');
});

$routes->group('inspiracion', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Inspiracion::index');
    $routes->GET('(:num)', 'Inspiracion::index/$1'); // galería con esa imagen abierta (enlace del bot)
    $routes->GET('(:num)/datos', 'Inspiracion::datos/$1');
    $routes->POST('(:num)/guardar', 'Inspiracion::guardar/$1');
    $routes->POST('(:num)/reclasificar', 'Inspiracion::reclasificar/$1');
    $routes->POST('(:num)/favorita', 'Inspiracion::favorita/$1');
    $routes->POST('subir', 'Inspiracion::subir');
    $routes->POST('preparar', 'Inspiracion::preparar');
    $routes->POST('recuperar', 'Inspiracion::recuperar');
    $routes->POST('borrar', 'Inspiracion::borrar');
    $routes->GET('destinos', 'Inspiracion::destinos');
    $routes->POST('llevar', 'Inspiracion::llevar');
    $routes->GET('categorias', 'Inspiracion::categorias');
    $routes->POST('categorias/guardar', 'Inspiracion::categoriaGuardar');
    $routes->POST('categorias/(:num)/borrar', 'Inspiracion::categoriaBorrar/$1');
    $routes->GET('tableros', 'Inspiracion::tableros');
    $routes->POST('tableros/crear', 'Inspiracion::tableroCrear');
    $routes->GET('tableros/(:num)', 'Inspiracion::tablero/$1');
    $routes->POST('tableros/(:num)/guardar', 'Inspiracion::tableroGuardar/$1');
    $routes->POST('tableros/(:num)/quitar', 'Inspiracion::tableroQuitar/$1');
    $routes->POST('tableros/(:num)/borrar', 'Inspiracion::tableroBorrar/$1');
});

// ---- Resumen del mes y del año (solo lectura) ----
$routes->group('resumen', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Resumen::index');
    $routes->GET('(:num)/(:num)', 'Resumen::mes/$1/$2');
    $routes->GET('(:num)', 'Resumen::anio/$1');
});

// ---- Tareas por niveles (la pantalla es una sola; lo demás responde JSON) ----
$routes->group('tareas', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Tareas::index');
    $routes->GET('estado', 'Tareas::estado');
    $routes->GET('push/clave', 'Tareas::pushClave');
    $routes->GET('(:num)', 'Tareas::index/$1'); // enlaces del bot y de las notificaciones
    $routes->POST('crear', 'Tareas::crear');
    $routes->POST('orden', 'Tareas::ordenar');
    $routes->POST('niveles', 'Tareas::niveles');
    $routes->POST('push/alta', 'Tareas::pushAlta');
    $routes->POST('push/baja', 'Tareas::pushBaja');
    $routes->POST('push/probar', 'Tareas::pushProbar');
    $routes->POST('pasos/(:num)/cambiar', 'Tareas::pasoCambiar/$1');
    $routes->POST('pasos/(:num)/borrar', 'Tareas::pasoBorrar/$1');
    $routes->POST('(:num)/cambiar', 'Tareas::cambiar/$1');
    $routes->POST('(:num)/posponer', 'Tareas::posponer/$1');
    $routes->POST('(:num)/borrar', 'Tareas::borrar/$1');
    $routes->POST('(:num)/restaurar', 'Tareas::restaurar/$1');
    $routes->POST('(:num)/pasos', 'Tareas::pasoCrear/$1');
    $routes->POST('(:num)/pasos/orden', 'Tareas::pasosOrdenar/$1');
});

// ---- Loops: engranajes que avanzan a tiradas ----
$routes->group('loops', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Loops::index');
    $routes->POST('crear', 'Loops::crear');
    $routes->POST('tiradas/(:num)/quitar', 'Loops::quitarTirada/$1');
    $routes->POST('(:num)', 'Loops::guardar/$1');
    $routes->POST('(:num)/ponerse', 'Loops::ponerse/$1');
    $routes->POST('(:num)/sumar', 'Loops::sumar/$1');
    $routes->POST('(:num)/archivar', 'Loops::archivar/$1');
    $routes->POST('(:num)/borrar', 'Loops::borrar/$1');
});

// ---- Buscapp: API para la app Android + panel de gestión propio ----
// Registro va SIN filtro (todavía no hay token que comprobar); el resto de
// endpoints de la API llevan el filtro 'buscappApi' (token Bearer propio,
// no Myth\Auth). El panel de gestión (buscapp/) sí usa tu login habitual.
$routes->group('buscapp/api', ['namespace' => 'App\Controllers\Buscapp'], static function ($routes) {
    $routes->POST('registro', 'Api::registro');

    $routes->group('', ['filter' => 'buscappApi'], static function ($routes) {
        $routes->POST('token', 'Api::token');
        $routes->GET('usuarios', 'Api::usuarios');
        $routes->POST('telegramas', 'Api::crear');
        $routes->POST('telegramas/(:num)/respuesta', 'Api::responder/$1');
        $routes->POST('telegramas/(:num)/entregado', 'Api::entregado/$1');
        $routes->POST('telegramas/(:num)/visto', 'Api::visto/$1');
        $routes->GET('telegramas', 'Api::historial');
    });
});

$routes->group('buscapp', ['filter' => 'admin', 'namespace' => 'App\Controllers\Buscapp'], static function ($routes) {
    $routes->GET('/', 'Admin::index');
    $routes->GET('(:num)', 'Admin::ver/$1');
});

// ---- Piezas: versionado de modelos 3D (spec en piezas-cli/SPEC.md) ----
// El grupo de la API va PRIMERO: sus rutas son más específicas ('piezas/api/...')
// y llevan otro filtro de autenticación, así que no deben caer nunca en el
// grupo web, que exige sesión de navegador y respondería con una redirección.
//
// API para piezas-cli/trackbitos.py, mono-usuario: un único token Bearer
// compartido (filtro 'piezasApi', piezas.apiToken en .env), no Myth\Auth.
// Fase 5: lectura + escritura (sesiones, subida/descarga con cuadre de
// hashes, verbos de versión).
$routes->group('piezas/api', ['filter' => 'piezasApi', 'namespace' => 'App\Controllers\Piezas'], static function ($routes) {
    $routes->POST('maquina/registrar', 'Api::registrarMaquina');

    // Cliente CLI: para que "trackbitos actualizar" se reemplace a sí
    // mismo. Va antes que 'variante/(:num)/...' por el mismo motivo que el
    // resto de rutas literales de este grupo.
    $routes->GET('cliente/version', 'Api::clienteVersion');
    $routes->GET('cliente/descargar', 'Api::clienteDescargar');

    // Lectura
    $routes->GET('variantes', 'Api::variantes');
    $routes->GET('variante/(:num)/estado', 'Api::varianteEstado/$1');
    // S4: "Compuesta de" por API, para que stl.py expanda piezas compuestas
    // recursivamente (decisión "caso 2 siempre" del plan .blend→STL).
    $routes->GET('variante/(:num)/composicion', 'Api::composicion/$1');
    // Para stl.py `revisar` (decisión 3): los STL ya subidos, para comparar
    // su hash contra el que se generaría ahora desde el .blend.
    $routes->GET('variante/(:num)/stls', 'Api::stls/$1');

    // Placas (fase stl.py, S3): 'placas' es literal y va antes de
    // 'placa/(:num)' por el mismo motivo que el resto de rutas literales de
    // este grupo — no debe competir con un patrón numérico.
    $routes->GET('placas', 'Api::placas');
    $routes->GET('placa/(:num)', 'Api::placa/$1');
    // stl.py `sueltas`: lo mismo que una placa, con las versiones del
    // carrito (?ids=...) y sin crear ninguna.
    $routes->GET('versiones', 'Api::versiones');

    $routes->POST('render', 'Api::subirRender');

    // Sesiones de trabajo y ficheros
    $routes->POST('variante/(:num)/sesion/abrir', 'Api::abrirSesion/$1');
    $routes->GET('sesion/(:num)/descargar', 'Api::descargarSesion/$1');
    $routes->GET('version/(:num)/descargar', 'Api::descargarVersion/$1');
    // Solo-lectura del .blend inmutable de una versión: sin asiento, sin
    // X-Maquina-Uuid (ver Api::descargarVersionBlend). Sirve tanto a la
    // vigente como a versiones viejas de una placa.
    $routes->GET('version/(:num)/blend', 'Api::descargarVersionBlend/$1');
    $routes->GET('sesion/(:num)/descargar-verificacion', 'Api::descargarVerificacion/$1');
    $routes->POST('sesion/(:num)/subir', 'Api::subirSesion/$1');
    $routes->POST('sesion/(:num)/cerrar', 'Api::cerrarSesion/$1');

    // Asientos de descarga (invariante 8)
    $routes->POST('descarga/(:num)/cerrar-sin-cambios', 'Api::cerrarSinCambios/$1');
    $routes->POST('descarga/(:num)/forzar-cierre', 'Api::forzarCierre/$1');

    // Verbos de versión. 'variante/derivar' va antes que los patrones con
    // (:num) para que no lo capture ninguno de ellos.
    $routes->POST('variante/derivar', 'Api::derivarVariante');
    $routes->POST('variante/(:num)/promocionar', 'Api::promocionar/$1');
    $routes->POST('version/(:num)/impresa', 'Api::marcarImpresa/$1');
    $routes->POST('version/(:num)/validar', 'Api::validar/$1');
    $routes->POST('version/(:num)/descartar', 'Api::descartar/$1');
    $routes->POST('version/(:num)/devolver-a-trabajo', 'Api::devolverATrabajo/$1');
});

// API dedicada a la integración con sterclicks (token propio, filtro
// 'sterclicksApi', sterclicks.apiToken en .env) — no comparte token con la
// API del CLI de arriba. Catálogo de piezas validadas hacia sterclicks,
// pedidos desde sterclicks hacia aquí.
$routes->group('piezas/sterclicks-api', ['filter' => 'sterclicksApi', 'namespace' => 'App\Controllers\Piezas'], static function ($routes) {
    $routes->GET('catalogo', 'SterclicksApi::catalogo');
    $routes->GET('render/(:num)/imagen', 'SterclicksApi::imagenRender/$1');
    $routes->GET('referencia/(:num)/imagen', 'SterclicksApi::imagenReferencia/$1');
    $routes->POST('pedidos', 'SterclicksApi::pedidos');
    $routes->POST('gasto-ia', 'SterclicksApi::gastoIa');
});

// Interfaz web (fase 6). Los ficheros NO se bajan desde aquí: quien toca el
// disco es el script, que es el único que puede identificar la máquina
// (spec 4.5) — esta web puede abrirse desde el móvil.
$routes->group('piezas', ['filter' => 'admin', 'namespace' => 'App\Controllers\Piezas'], static function ($routes) {
    $routes->GET('/', 'Web::index');
    $routes->POST('familia', 'Web::crearFamilia');
    $routes->POST('variante', 'Web::crearVariante');

    // Papelera de piezas (invariante 6): borrar no destruye, aparta con
    // fecha; 'papelera' va antes que 'familia/(:num)/...' por el mismo
    // motivo que 'categoria' arriba — es literal, no debe competir con un
    // patrón numérico.
    $routes->GET('papelera', 'Web::papelera');
    // La nevera: piezas hechas pero incompletas o que no funcionan bien,
    // aparcadas fuera del índice sin caducidad (no es un aviso de borrado,
    // no la purga nadie). Misma razón de orden que 'papelera'.
    $routes->GET('nevera', 'Web::nevera');
    // Lo impreso el último día (o el que se elija), en imágenes para compartir.
    $routes->GET('informe-impresas', 'InformeController::index');
    $routes->GET('buscar', 'MenuController::buscar');
    $routes->POST('familia/(:num)/nombre', 'Web::renombrarFamilia/$1');
    $routes->POST('familia/(:num)/notas', 'Web::editarNotasFamilia/$1');
    $routes->POST('familia/(:num)/borrar', 'Web::borrarFamilia/$1');
    $routes->POST('familia/(:num)/restaurar', 'Web::restaurarFamilia/$1');

    // Categorías: el nivel por encima de la pieza (spec 11.1). Van antes
    // que 'familia/(:num)/...' porque 'categoria' es literal y no debe
    // competir con ningún patrón numérico.
    $routes->POST('categoria', 'Web::crearCategoria');
    $routes->POST('categoria/ordenar', 'Web::ordenarCategorias');
    $routes->POST('categoria/(:num)/renombrar', 'Web::renombrarCategoria/$1');
    $routes->POST('categoria/(:num)/borrar', 'Web::borrarCategoria/$1');
    $routes->POST('categoria/(:num)/mover/(subir|bajar)', 'Web::moverCategoria/$1/$2');
    $routes->POST('categoria/(:num)/visibilidad', 'Web::toggleVisibilidadCategoria/$1');
    $routes->POST('familia/(:num)/categoria', 'Web::clasificarFamilia/$1');
    $routes->POST('familia/(:num)/visibilidad', 'Web::toggleVisibilidadFamilia/$1');

    // Pautas de promoción: checklist recordatorio, editable como un solo
    // texto (una pauta por línea) desde el desplegable del índice.
    $routes->POST('pautas', 'Web::guardarPautas');

    // Ajustes de la calculadora de tiempo estimado del índice (referencia
    // capas/minutos + minutos de preparación), editables desde su modal.
    $routes->POST('calculadora-tiempo', 'Web::guardarCalculadoraTiempo');

    // Ajuste global de resina (precio por litro + densidad) para el coste
    // de resina por pieza, editable desde el desplegable del índice.
    $routes->POST('ajustes-resina', 'Web::guardarPrecioResina');
    $routes->GET('resinas', 'ResinasController::index');
    $routes->POST('resinas/crear', 'ResinasController::crear');
    $routes->POST('resinas/(:num)/actualizar', 'ResinasController::actualizar/$1');
    $routes->POST('resinas/(:num)/receta', 'ResinasController::receta/$1');
    $routes->POST('resinas/(:num)/archivar', 'ResinasController::archivar/$1');
    $routes->POST('resinas/(:num)/borrar', 'ResinasController::borrar/$1');

    // Máquinas: solo mirar y renombrar (spec 4.5). El alta la hace el
    // cliente al registrarse, nunca la web.
    $routes->GET('ayuda', 'Web::ayuda');
    // Guía paso a paso para cuadrar el stock (de la impresora al hueco).
    $routes->GET('ayuda/stock', 'Web::ayudaStock');
    $routes->GET('ayuda/bot', 'Web::ayudaBot');
    // Cómo se hace una placa, de principio a fin (se va rellenando).
    $routes->GET('ayuda/placa', 'Web::ayudaPlaca');
    $routes->GET('maquinas', 'Web::maquinas');
    $routes->POST('maquina/(:num)/renombrar', 'Web::renombrarMaquina/$1');
    $routes->GET('estadisticas', 'Web::estadisticas');
    $routes->GET('estadisticas/backup', 'Web::backupDescargar');
    $routes->POST('estadisticas/recuento', 'Web::recuentoPlacasSinInventario');
    $routes->GET('sesiones-activas', 'Web::sesionesActivas');
    $routes->GET('variante/(:num)', 'Web::variante/$1');
    $routes->POST('variante/(:num)/nombre', 'Web::renombrarVariante/$1');
    $routes->POST('variante/(:num)/notas', 'Web::editarNotasVariante/$1');
    // Advertencia + tareas pendientes de la pieza, desde el modal del índice.
    $routes->POST('variante/(:num)/tareas', 'Web::editarTareasVariante/$1');
    $routes->POST('variante/(:num)/enlace-original', 'Web::editarEnlaceOriginal/$1');
    $routes->POST('variante/(:num)/visibilidad', 'Web::toggleVisibilidadVariante/$1');
    $routes->POST('variante/(:num)/nevera', 'Web::toggleCongelarVariante/$1');
    $routes->POST('variante/(:num)/borrar', 'Web::borrarVariante/$1');
    // Sacar la variante a una pieza nueva propia (se mueve, no se copia).
    $routes->POST('variante/(:num)/independizar', 'Web::independizarVariante/$1');
    $routes->POST('variante/(:num)/restaurar', 'Web::restaurarVariante/$1');
    $routes->POST('variante/(:num)/promocionar', 'Web::promocionar/$1');
    $routes->POST('version/(:num)/impresa', 'Web::marcarImpresa/$1');
    $routes->POST('version/(:num)/validar', 'Web::validar/$1');
    // Revisión de malla (manifold, normales…): ok / fallos / vacío = sin comprobar.
    $routes->POST('version/(:num)/revision-malla', 'Web::actualizarRevisionMalla/$1');
    $routes->POST('version/(:num)/descartar', 'Web::descartar/$1');
    $routes->POST('version/(:num)/devolver-a-trabajo', 'Web::devolverATrabajo/$1');
    // Arreglar un botón mal pulsado: impresa/descartada -> borrador.
    $routes->POST('version/(:num)/deshacer', 'Web::deshacer/$1');
    $routes->POST('version/(:num)/derivar', 'Web::derivarVariante/$1');

    // "Compuesta de" (spec 11.1 ampliado): qué otras piezas estaban en la
    // escena de esta variante. Informativo, aparte de derivarVariante.
    $routes->POST('variante/(:num)/componente', 'Web::declararComponente/$1');
    $routes->POST('componente/(:num)/borrar', 'Web::quitarComponente/$1');

    $routes->POST('descarga/(:num)/forzar-cierre', 'Web::forzarCierre/$1');
    $routes->POST('sesion/(:num)/forzar-cierre', 'Web::forzarCierreSesion/$1');
    $routes->POST('sesion/(:num)/descartar-fichero', 'Web::descartarFicheroSesion/$1');
    $routes->POST('version/(:num)/purgar-sesiones', 'Web::purgarSesionesVersion/$1');

    // Imágenes: referencias (por variante) y renders (variante, opcionalmente
    // también de una versión concreta — fase 31, antes exigía versión
    // promocionada y no había dónde subir nada antes de la primera
    // promoción). A diferencia del .blend, se suben y se sirven desde
    // aquí mismo (excepción documentada en la cabecera de Web.php).
    $routes->POST('variante/(:num)/referencia', 'Web::subirReferencia/$1');
    // Copia como referencia alguna imagen de un pedido donde esta variante
    // va como línea directa (no la sube otra vez desde el disco).
    $routes->POST('variante/(:num)/referencia-desde-pedido', 'Web::copiarReferenciasDePedido/$1');
    $routes->POST('referencia/(:num)/borrar', 'Web::borrarReferencia/$1');
    $routes->GET('referencia/(:num)/imagen', 'Web::imagenReferencia/$1');
    $routes->POST('variante/(:num)/render', 'Web::subirRender/$1');
    $routes->POST('render/(:num)/borrar', 'Web::borrarRender/$1');
    $routes->GET('render/(:num)/imagen', 'Web::imagenRender/$1');
    // Copiar el render de otra versión (o uno suelto) a una versión que no
    // tiene imagen propia — misma variante, se copia el fichero, no se comparte.
    $routes->POST('version/(:num)/render/reutilizar', 'Web::reutilizarRender/$1');

    // STL para imprimir: se adjunta aparte del .blend (spec 8), inmutable
    // una vez puesto.
    // Subir cuelga de la versión (es a lo que se adjunta); descargar y quitar
    // cuelgan del STL concreto, porque una versión puede tener varios.
    $routes->POST('version/(:num)/stl', 'Web::subirStl/$1');
    // Todos los STL de una versión juntos: fichero suelto si es uno, zip si
    // son varios trozos (para no bajarlos uno a uno desde la ficha).
    $routes->GET('version/(:num)/stl/descargar', 'Web::descargarStlsVersion/$1');
    $routes->GET('stl/(:num)/descargar', 'Web::descargarStl/$1');
    $routes->POST('stl/(:num)/quitar', 'Web::quitarStl/$1');
    $routes->POST('stl/(:num)/medidas', 'Web::actualizarMedidasStl/$1');
    // Añadir el .stl a un trozo que se dio de alta solo con medidas (fase 55).
    $routes->POST('stl/(:num)/fichero', 'Web::adjuntarFicheroStl/$1');

    // El .blend de una versión ya promocionada, sin declarar máquina: es
    // inmutable y nadie espera que vuelva, así que no hay asiento que
    // cuadrar. Las sesiones (trabajo en curso) siguen siendo del CLI.
    $routes->GET('version/(:num)/blend/descargar', 'Web::descargarBlend/$1');

    // Igual que la de arriba, pero de solo lectura para trabajo en curso:
    // no abre asiento, solo sirve para comprobar a ojo que una subida llegó
    // bien (fase 41). "sesion" es el .blend vivo de la última subida de esa
    // sesión; "subida" es un punto concreto de su histórico.
    $routes->GET('sesion/(:num)/blend/descargar', 'Web::descargarSesionBlend/$1');
    $routes->GET('subida/(:num)/blend/descargar', 'Web::descargarSubidaBlend/$1');

    // Galería (solo piezas validadas) + placa de impresión: carrito de STL
    // en sesión, para bajarlos todos de golpe y meterlos en un laminador.
    $routes->GET('galeria', 'Web::galeria');

    // Pedidos: los entrantes desde sterclicks (recibidos por
    // SterclicksApi::pedidos) y los de alta manual, aquí mismo.
    $routes->GET('pedidos', 'PedidosController::index');
    $routes->GET('pedidos/hechos', 'PedidosController::masHechos');
    $routes->POST('pedido', 'PedidosController::crear');
    $routes->POST('pedidos/reordenar', 'PedidosController::reordenar');
    $routes->POST('pedido/(:num)/prioridad', 'PedidosController::alternarPrioridad/$1');
    $routes->GET('pedido/(:num)', 'PedidosController::ver/$1');
    $routes->POST('pedido/(:num)/datos', 'PedidosController::editarDatos/$1');
    $routes->POST('pedido/(:num)/estado', 'PedidosController::cambiarEstado/$1');
    $routes->POST('pedido/(:num)/cargar-placa', 'Web::pedidoCargarACarrito/$1');
    // Todos los de "Para impresión" de golpe (modo=todo|faltan).
    $routes->POST('pedidos/cargar-placa', 'Web::pedidosParaImpresionACarrito');
    // Los .blend vigentes de sus piezas en un zip (p. ej. para un diorama).
    $routes->GET('pedido/(:num)/blends', 'PedidosController::descargarBlends/$1');
    $routes->POST('pedido/(:num)/borrar', 'PedidosController::borrar/$1');
    $routes->POST('pedido/(:num)/linea', 'PedidosController::agregarLinea/$1');
    $routes->POST('pedido/(:num)/copiar-lineas', 'PedidosController::copiarLineas/$1');
    $routes->POST('pedido/(:num)/mover-lineas', 'PedidosController::moverLineas/$1');
    $routes->POST('pedido/(:num)/reordenar-lineas', 'PedidosController::reordenarLineas/$1');
    $routes->POST('pedido-linea/(:num)/completada', 'PedidosController::ajustarCompletada/$1');
    $routes->POST('pedido-linea/(:num)/hecha', 'PedidosController::marcarHecha/$1');
    $routes->POST('pedido-linea/(:num)/editar', 'PedidosController::editarLinea/$1');
    // Pieza futura -> catálogo (nueva o derivada de otra), y la línea apunta a ella.
    $routes->POST('pedido-linea/(:num)/crear-pieza', 'PedidosController::crearPiezaDesdeLinea/$1');
    $routes->POST('pedido-linea/(:num)/borrar', 'PedidosController::borrarLinea/$1');
    $routes->GET('pedido-variante-buscar', 'PedidosController::buscarVariante');

    // Imágenes de referencia del pedido (lo que manda el cliente, antes de
    // que exista la pieza): alta y baja inmediatas, igual que las fotos de
    // una placa — en Web porque es donde vive la plomería de imágenes.
    $routes->POST('pedido/(:num)/imagen', 'Web::subirImagenesPedido/$1');
    $routes->POST('pedido-imagen/(:num)/borrar', 'Web::borrarImagenPedido/$1');
    $routes->GET('pedido-imagen/(:num)/imagen', 'Web::imagenPedido/$1');

    // Pendientes de crear: subtareas sin marcar de una tarea de Journal
    // (spec: journal es el punto de entrada, esto es una vista filtrada
    // encima, ver PendientesController).
    $routes->GET('pendientes', 'PendientesController::index');
    $routes->POST('pendientes/enlazar', 'PendientesController::enlazar');
    $routes->POST('pendientes/desenlazar', 'PendientesController::desenlazar');
    $routes->POST('pendientes/subtarea/(:num)/copiar-referencias', 'PendientesController::copiarReferencias/$1');

    // Revisar impresiones: todas las versiones sin juzgar (borrador + impresa)
    // de cualquier pieza en un solo listado, para marcarlas impresa / validar
    // / descartar por lotes tras una tanda de impresión, sin entrar pieza por
    // pieza. No tiene verbos propios: la vista llama por fetch() a
    // version/(:num)/impresa, /validar y /descartar, que ya responden JSON en
    // AJAX.
    $routes->GET('revisar', 'Web::revisarImpresiones');
    $routes->GET('modales-barra', 'Web::modalesBarra');
    // Única acción propia: barrer los borradores atrasados con el mismo
    // criterio con el que promocionar ya los descarta solo.
    $routes->POST('revisar/descartar-atrasados', 'Web::descartarBorradoresAtrasados');

    // Existencias (fase 60): inventario de piezas físicas producidas, por
    // variante. El alta automática de lo impreso la dispara el botón de la
    // bitácora (placa/(:num)/inventario, más abajo); el alta/baja a mano va
    // por 'existencias/movimiento'. 'movimiento' es literal y va antes que
    // el patrón numérico, mismo criterio que 'categoria' arriba.
    $routes->GET('existencias', 'ExistenciasController::index');
    $routes->POST('existencias/movimiento', 'ExistenciasController::movimiento');
    $routes->POST('existencias/traslado', 'ExistenciasController::traslado');
    $routes->POST('existencias/movimiento/(:num)/borrar', 'ExistenciasController::borrarMovimiento/$1');
    $routes->POST('existencias/(:num)/minimo', 'ExistenciasController::minimo/$1');
    $routes->POST('existencias/(:num)/hueco-defecto', 'ExistenciasController::fijarHuecoPredeterminado/$1');
    $routes->POST('existencias/(:num)/asignar-sueltos', 'ExistenciasController::asignarSueltos/$1');
    $routes->POST('existencias/(:num)/partes', 'ExistenciasController::parteCrear/$1');
    $routes->POST('existencias/partes/(:num)', 'ExistenciasController::parteActualizar/$1');
    $routes->POST('existencias/partes/(:num)/movimiento', 'ExistenciasController::parteMovimiento/$1');
    $routes->POST('existencias/partes/movimiento/(:num)/borrar', 'ExistenciasController::parteMovimientoBorrar/$1');
    $routes->GET('existencias/(:num)/movimientos', 'ExistenciasController::movimientosDe/$1');
    $routes->GET('existencias/(:num)', 'ExistenciasController::variante/$1');

    // Ubicaciones (fase 1 de "dónde está cada cosa"): a dos niveles, estuche
    // (la caja) y hueco dentro de él (la ubicación real de guardado, p. ej.
    // "E1H2" = hueco H2 del estuche E1). 'crear' y 'huecos' son literales y
    // van antes que el patrón numérico, mismo criterio que 'movimiento'
    // arriba.
    // Guías del TPV de inventario (p. ej. "Guía de brazos"): pasos,
    // opciones y qué pieza sale de cada combinación. Ver App\Services\PiezaGuias.
    $routes->GET('guias', 'GuiasController::index');
    $routes->POST('guias/crear', 'GuiasController::crear');
    $routes->POST('guias/pasos/(:num)/opciones/crear', 'GuiasController::crearOpcion/$1');
    $routes->POST('guias/(paso|opcion)/(:num)/renombrar', 'GuiasController::renombrar/$1/$2');
    $routes->POST('guias/(paso|opcion)/(:num)/(subir|bajar)', 'GuiasController::mover/$1/$2/$3');
    $routes->POST('guias/(paso|opcion)/(:num)/borrar', 'GuiasController::borrarElemento/$1/$2');
    $routes->POST('guias/(:num)/actualizar', 'GuiasController::actualizar/$1');
    $routes->POST('guias/(:num)/borrar', 'GuiasController::borrar/$1');
    $routes->POST('guias/(:num)/pasos/crear', 'GuiasController::crearPaso/$1');
    $routes->POST('guias/(:num)/resultados', 'GuiasController::resultados/$1');
    $routes->GET('guias/(:num)', 'GuiasController::editar/$1');

    // Cuaderno: todas las anotaciones de las bitácoras de placa en una sola
    // página de lectura (pruebas, conclusiones, notas), más responder las
    // preguntas pendientes sin entrar en cada placa.
    $routes->GET('cuaderno', 'CuadernoController::index');
    $routes->POST('cuaderno/prueba/(:num)/respuesta', 'CuadernoController::responder/$1');

    // Tiradas: producción grande planificada en placas por días y máquinas
    // (plazo, confirmación del diseño, progreso). 'crear' y 'placa' son
    // literales y van antes que el patrón numérico.
    $routes->GET('tiradas', 'TiradasController::index');
    $routes->POST('tiradas/crear', 'TiradasController::crear');
    $routes->POST('tiradas/placa/(:num)/impresa', 'TiradasController::alternarImpresa/$1');
    $routes->POST('tiradas/placa/(:num)/lineas', 'TiradasController::guardarLineas/$1');
    $routes->GET('tiradas/(:num)', 'TiradasController::ver/$1');
    $routes->POST('tiradas/(:num)/actualizar', 'TiradasController::actualizar/$1');
    $routes->POST('tiradas/(:num)/ajustes', 'TiradasController::ajustes/$1');
    $routes->POST('tiradas/(:num)/piezas', 'TiradasController::guardarPiezas/$1');
    $routes->POST('tiradas/(:num)/placas', 'TiradasController::guardarPlacas/$1');
    $routes->POST('tiradas/(:num)/borrar', 'TiradasController::borrar/$1');

    $routes->GET('salidas', 'SalidasController::index');
    $routes->POST('salidas/crear', 'SalidasController::crear');
    $routes->POST('salidas/destinos/crear', 'SalidasController::crearDestino');
    $routes->POST('salidas/destinos/(:num)/renombrar', 'SalidasController::renombrarDestino/$1');
    $routes->POST('salidas/destinos/(:num)/borrar', 'SalidasController::borrarDestino/$1');
    $routes->GET('salidas/buscar', 'SalidasController::buscar');
    $routes->GET('salidas/hueco', 'SalidasController::porHueco');
    $routes->GET('salidas/(:num)/imagen', 'SalidasController::imagen/$1');
    $routes->POST('salidas/(:num)/actualizar', 'SalidasController::actualizar/$1');
    $routes->POST('salidas/(:num)/cantidades', 'SalidasController::cantidades/$1');
    $routes->POST('salidas/(:num)/lineas/crear', 'SalidasController::crearLinea/$1');
    $routes->POST('salidas/(:num)/lineas/caja', 'SalidasController::crearLineasCaja/$1');
    $routes->POST('salidas/lineas/(:num)/borrar', 'SalidasController::borrarLinea/$1');
    $routes->POST('salidas/(:num)/confirmar', 'SalidasController::confirmar/$1');
    $routes->POST('salidas/(:num)/reabrir', 'SalidasController::reabrir/$1');
    $routes->POST('salidas/(:num)/borrar', 'SalidasController::borrar/$1');
    $routes->GET('salidas/(:num)', 'SalidasController::ver/$1');
    $routes->GET('ubicaciones', 'UbicacionesController::index');
    $routes->GET('ubicaciones/imprimir', 'UbicacionesController::imprimir');
    // Últimas impresas: repartir lo recién sacado de las placas, por fetch().
    $routes->GET('ubicaciones/ultimas', 'UltimasController::index');
    $routes->POST('ubicaciones/ultimas/mover', 'UltimasController::mover');
    $routes->POST('ubicaciones/ultimas/mal', 'UltimasController::mal');
    $routes->POST('ubicaciones/ultimas/resto', 'UltimasController::resto');
    $routes->POST('ubicaciones/ultimas/deshacer', 'UltimasController::deshacer');
    $routes->POST('ubicaciones/ultimas/recoger/(:num)', 'UltimasController::recoger/$1');
    $routes->GET('ubicaciones/cajas', 'UbicacionesController::cajas');
    $routes->POST('ubicaciones/cajas/repartir/(mover|rota|todo|deshacer)', 'UbicacionesController::repartirCaja/$1');
    $routes->POST('ubicaciones/cajas/guardar', 'UbicacionesController::guardarCaja');
    $routes->POST('ubicaciones/cajas/guardar-todo', 'UbicacionesController::guardarCajaEntera');
    $routes->POST('ubicaciones/cajas/cuadrar', 'UbicacionesController::cuadrarCajas');
    $routes->POST('ubicaciones/cajas/cambiar', 'UbicacionesController::moverDeCaja');
    $routes->POST('ubicaciones/cajas/salida', 'UbicacionesController::salidaCaja');
    $routes->POST('ubicaciones/cajas/meter', 'UbicacionesController::meterEnCaja');
    $routes->POST('ubicaciones/cajas/deshacer/(:num)', 'UbicacionesController::deshacerTraslado/$1');
    $routes->POST('ubicaciones/colocar', 'UbicacionesController::colocar');
    $routes->POST('ubicaciones/sin-ubicacion/a-caja', 'UbicacionesController::sinUbicacionACaja');
    $routes->GET('ubicaciones/cajas/buscar', 'UbicacionesController::buscarParaCaja');
    $routes->POST('ubicaciones/crear', 'UbicacionesController::crear');
    $routes->POST('ubicaciones/(:num)/actualizar', 'UbicacionesController::actualizar/$1');
    $routes->POST('ubicaciones/(:num)/borrar', 'UbicacionesController::borrar/$1');
    $routes->POST('ubicaciones/(:num)/huecos/crear', 'UbicacionesController::crearHueco/$1');
    $routes->POST('ubicaciones/huecos/(:num)/borrar', 'UbicacionesController::borrarHueco/$1');
    $routes->POST('ubicaciones/huecos/(:num)/mover', 'UbicacionesController::moverStock/$1');
    $routes->POST('ubicaciones/huecos/(:num)/mover-pieza', 'UbicacionesController::moverPieza/$1');
    $routes->POST('ubicaciones/huecos/(:num)/traer-pieza', 'UbicacionesController::traerPieza/$1');
    $routes->POST('ubicaciones/huecos/(:num)/quitar-pieza', 'UbicacionesController::quitarPieza/$1');
    // Datos del selector de huecos (todas las pantallas que eligen hueco).
    $routes->GET('ubicaciones/huecos/mapa', 'UbicacionesController::mapaHuecos');
    $routes->GET('ubicaciones/huecos/(:num)/pieza-buscar', 'UbicacionesController::buscarPieza/$1');
    $routes->GET('ubicaciones/huecos/(:num)', 'UbicacionesController::verHueco/$1');
    // Un solo estuche con todos sus huecos. Va después de los literales
    // ('cajas', 'imprimir', 'huecos/...') aunque el patrón numérico no choca.
    $routes->GET('ubicaciones/(:num)', 'UbicacionesController::verEstuche/$1');

    $routes->POST('carrito/agregar/(:num)', 'Web::carritoAgregar/$1');
    $routes->POST('carrito/quitar/(:num)', 'Web::carritoQuitar/$1');
    $routes->POST('carrito/vaciar', 'Web::carritoVaciar');
    $routes->POST('carrito/actualizar/(:num)', 'Web::carritoActualizar/$1');
    $routes->POST('carrito/actualizar-todas', 'Web::carritoActualizarTodas');
    // Desde el modal que pregunta el nombre de la placa (fase 57: ya no
    // genera ningún zip, los STL se generan aparte; fase 59: era la única
    // forma de crear una placa, "Guardar para después" se quitó por
    // redundante).
    $routes->POST('carrito/crear-placa', 'Web::carritoCrearPlaca');
    // "Solo STL": el comando `stl s <ids>` con lo que lleva el carrito,
    // para bajar los STL sin crear (y luego borrar) una placa.
    $routes->GET('carrito/comando-stl', 'Web::carritoComandoStl');

    // Histórico de placas (fase 36): cada creación queda anotada sola, con
    // qué llevaba, para poder reimprimir la misma combinación o solo mirar
    // qué se ha ido mandando a la impresora.
    $routes->GET('placas', 'Web::placas');
    $routes->POST('placa/(:num)/cargar', 'Web::placaCargar/$1');
    // Inventario (fase 60): da de alta / recuadra en existencias todo lo
    // servible de esta placa (copias − fallidas de cada línea), y el inverso.
    // Re-ejecutable: no apila movimientos, reajusta los que ya hay.
    $routes->POST('placa/(:num)/inventario', 'Web::inventarioSincronizar/$1');
    $routes->POST('placa/(:num)/inventario/quitar', 'Web::inventarioDesvincular/$1');
    $routes->POST('placa/(:num)/inventario/recuento', 'Web::inventarioRecuento/$1');
    $routes->POST('placa/(:num)/renombrar', 'Web::placaRenombrar/$1');
    $routes->POST('placa/(:num)/borrar', 'Web::placaBorrar/$1');
    // No cupo entera en la plataforma: mueve un subconjunto de piezas a una
    // placa nueva, enlazada a esta como origen (spec: "repartir en otra
    // placa").
    $routes->POST('placa/(:num)/repartir', 'Web::placaRepartir/$1');
    // Deshace un reparto: junta esta placa de vuelta con la que la originó.
    $routes->POST('placa/(:num)/deshacer-reparto', 'Web::placaDeshacerReparto/$1');
    // Duplicar: placa nueva ya registrada con las mismas piezas (repetir
    // tras un fallo y retocar algunas); se abre su bitácora.
    $routes->POST('placa/(:num)/duplicar', 'Web::placaDuplicar/$1');

    // Bitácora de la placa (fase 38): el cuaderno de esa impresión — qué
    // llevaba y cuántas copias, qué se probaba, pesos, notas y conclusiones.
    // Desde el histórico se llega aquí pulsando la tarjeta directamente (sin
    // modal intermedio, fase 55) — es la única pantalla de la bitácora desde
    // la fase 50 (se quitó la versión imprimible: solo la editable).
    $routes->GET('placa/(:num)/bitacora/editar', 'Web::bitacoraEditar/$1');
    // Dejar la placa (o crearla) como dice el proyecto .ctp de Chitubox.
    $routes->GET('placas/chitubox', 'Web::placaChitubox');
    $routes->POST('placas/chitubox', 'Web::placasPonerChitubox');
    $routes->GET('placa/(:num)/chitubox', 'Web::placaChitubox/$1');
    $routes->POST('placa/(:num)/chitubox/deshacer', 'Web::placaDeshacerChitubox/$1');
    $routes->GET('placa/(:num)/bitacora/dual', 'Web::bitacoraDual/$1');
    $routes->POST('placa/(:num)/bitacora', 'Web::bitacoraGuardar/$1');
    $routes->GET('placa/(:num)/enviar', 'Web::placaEnviarForm/$1');
    $routes->POST('placa/(:num)/enviar', 'Web::placaEnviar/$1');
    $routes->POST('desfase-impresoras', 'Web::guardarDesfaseImpresoras');
    $routes->POST('placa/(:num)/impresora', 'Web::placaImpresora/$1');
    $routes->GET('placa/(:num)/previa-correo', 'Web::placaPreviaCorreo/$1');

    // Añadir/quitar piezas sueltas de una bitácora ya guardada, sin rehacer
    // la placa entera: hasta ahora la única forma de corregir un olvido era
    // borrar la placa y volver a montarla desde cero.
    $routes->GET('pieza-buscar', 'Web::piezaBuscar');
    $routes->POST('placa/(:num)/pieza/agregar', 'Web::bitacoraPiezaAgregar/$1');
    $routes->POST('placa/(:num)/pieza/(:num)/quitar', 'Web::bitacoraPiezaQuitar/$1/$2');
    $routes->POST('placa/(:num)/pieza/(:num)/actualizar', 'Web::bitacoraPiezaActualizar/$1/$2');
    $routes->POST('placa/(:num)/actualizar-versiones', 'Web::bitacoraActualizarVersiones/$1');

    // Fotos de la plataforma del laminador (fase 43): de dónde partía la
    // impresión. Alta y baja inmediatas, fuera del guardado general de la
    // bitácora — mismo patrón que las referencias de una variante.
    $routes->POST('placa/(:num)/imagen', 'Web::subirImagenPlaca/$1');
    $routes->POST('placa-imagen/(:num)/borrar', 'Web::borrarImagenPlaca/$1');
    $routes->GET('placa-imagen/(:num)/imagen', 'Web::imagenPlaca/$1');

    // Igual, pero de cómo quedó UNA pieza dentro de la placa (fase 44): la
    // mejor posición impresa, con su nota y su veredicto.
    $routes->POST('placa-version/(:num)/imagen', 'Web::subirImagenPlacaVersion/$1');
    $routes->POST('placa-version-imagen/(:num)/borrar', 'Web::borrarImagenPlacaVersion/$1');
    $routes->GET('placa-version-imagen/(:num)/imagen', 'Web::imagenPlacaVersion/$1');
});

// ---- Silo: archivo de material fotográfico/vídeo resultante. Cara web
// (sesión de navegador, filtro 'auth'); la API del agente .py va aparte
// más abajo (silo/agente, sin sesión, token propio). ----
// Fuera del grupo: su filtro es el mismo permiso, pero sin base de datos (ver SoloSiloMedia).
$routes->GET('silo/media/(:num)', 'Web::media/$1', ['filter' => 'siloMedia', 'namespace' => 'App\Controllers\Silo']);

$routes->group('silo', ['filter' => 'admin', 'namespace' => 'App\Controllers\Silo'], static function ($routes) {
    $routes->GET('/', 'Web::index');
    $routes->GET('crear', 'Web::create');
    $routes->POST('crear', 'Web::store');
    $routes->POST('parsear-bloque', 'Web::parsearBloque');

    $routes->GET('vocabulario', 'Web::vocabulario');
    $routes->POST('vocabulario/renombrar/(:num)', 'Web::renombrarVocabulario/$1');
    $routes->POST('vocabulario/(:num)/borrar', 'Web::borrarVocabulario/$1');

    $routes->GET('ayuda', 'Web::ayuda');
    $routes->GET('ayuda/sesion', 'Web::ayudaSesion');

    // Preparar una sesión (reserva ID y nombre) e ID que no tienen carpeta.
    $routes->GET('nueva', 'Nueva::index');
    $routes->POST('nueva', 'Nueva::guardar');
    $routes->GET('nueva/(:num)', 'Nueva::ver/$1');
    $routes->GET('nueva/(:num)/corregir', 'Nueva::index/$1');
    $routes->POST('nueva/(:num)/corregir', 'Nueva::guardar/$1');
    $routes->POST('nueva/(:num)/anular', 'Nueva::anular/$1');
    $routes->GET('ids', 'Nueva::ids');
    $routes->POST('ids/(:num)', 'Nueva::explicar/$1');
    $routes->GET('mi-pc', 'Web::miPc');
    $routes->GET('ranking', 'Web::ranking');
    $routes->GET('datos-faltan', 'Web::datosFaltan');
    $routes->GET('tareas', 'Web::tareas');
    $routes->GET('avisos', 'Web::avisos');

    $routes->GET('unidades', 'Web::unidades');
    $routes->POST('unidades/crear', 'Web::crearUnidad');
    $routes->POST('unidades/nivel2/recalcular', 'Web::recalcularNivel2');
    $routes->POST('unidades/(:num)/actualizar', 'Web::actualizarUnidad/$1');
    $routes->POST('unidades/(:num)/borrar', 'Web::borrarUnidad/$1');
    $routes->GET('unidades/(:num)/fichero-control', 'Web::ficheroControlUnidad/$1');
    $routes->POST('unidades/(:num)/solicitar-escaneo', 'Web::solicitarEscaneo/$1');
    $routes->GET('unidades/(:num)', 'Web::verUnidad/$1');

    $routes->GET('galeria', 'Web::galeria');
    $routes->GET('(:num)', 'Web::show/$1');
    $routes->GET('(:num)/editar', 'Web::edit/$1');
    $routes->POST('(:num)/actualizar', 'Web::update/$1');
    $routes->POST('(:num)/borrar', 'Web::delete/$1');
    $routes->POST('ubicacion/(:num)/borrar', 'Web::borrarUbicacion/$1');
    $routes->POST('reubicacion/(:num)/hecha', 'Web::reubicacionHecha/$1');
});

// ---- Silo: API del agente .py (escaneo real de disco). Sin filtro 'auth'
// (no hay sesión de navegador aquí) — token Bearer propio, silo.apiToken
// en .env, ver App\Filters\SiloApiAuth y silo-agente/agente.py. ----
$routes->group('silo/agente', ['filter' => 'siloApi', 'namespace' => 'App\Controllers\Silo'], static function ($routes) {
    $routes->POST('handshake', 'Agente::handshake');
    $routes->POST('escaneo', 'Agente::escaneo');
    $routes->POST('altas', 'Agente::altas');
    $routes->POST('piezas/(:num)/proxies', 'Agente::subirProxy/$1');
    $routes->POST('piezas/(:num)/proxies/listar', 'Agente::listarProxies/$1');
    $routes->POST('unidades/(:num)/sincronizada', 'Agente::unidadSincronizada/$1');
    $routes->POST('catalogo', 'Agente::catalogo');
    $routes->POST('catalogo/restaurar', 'Agente::restaurarCatalogo');
    $routes->POST('tareas/(:num)/resultado', 'Agente::tareaResultado/$1');
    // Propagación física: silo --copiar / --renombrar (SiloCopiaService).
    $routes->POST('destinos', 'Agente::destinos');
    $routes->POST('unidades/(:num)/plan-copia', 'Agente::planCopia/$1');
    $routes->POST('unidades/(:num)/resultado-copia', 'Agente::resultadoCopia/$1');
    // Alta de USB con el disco delante: silo --alta (crea o vincula + mide).
    $routes->POST('unidades/alta', 'Agente::alta');
    $routes->POST('unidades/(:num)/vincular', 'Agente::vincular/$1');
});

// ---- Forja: brutos y proyectos en curso. El resumen lo manda forja-agente/forja.py
// con el mismo token que el agente de Silo (silo.apiToken). ----
$routes->group('forja', ['filter' => 'admin', 'namespace' => 'App\Controllers\Forja'], static function ($routes) {
    $routes->GET('/', 'Web::index');
    $routes->GET('ayuda', 'Web::ayuda');
    $routes->GET('carpetas', 'Web::carpetas');
});
$routes->group('forja/agente', ['filter' => 'siloApi', 'namespace' => 'App\Controllers\Forja'], static function ($routes) {
    $routes->POST('censo', 'Agente::inicio');
    $routes->POST('censo/(:num)/carpetas', 'Agente::carpetas/$1');
    $routes->POST('censo/(:num)/fin', 'Agente::fin/$1');
});

// ---- Cuenta: gestión del propio usuario (cambio de contraseña) ----
$routes->group('cuenta', ['filter' => 'auth'], static function ($routes) {
    $routes->GET('/', 'AuthController::account', ['as' => 'account']);
    $routes->POST('password', 'AuthController::updatePassword');
});

$routes->POST('cuenta/copia-limpia', 'CopiaLimpia::descargar', ['filter' => 'admin']);

// ---- Usuarios: alta y gestión de cuentas y grupos, solo admin ----
$routes->group('cuenta/usuarios', ['filter' => 'admin'], static function ($routes) {
    $routes->GET('/', 'Usuarios::index');
    $routes->POST('crear', 'Usuarios::crear');
    $routes->POST('(:num)/grupo', 'Usuarios::grupo/$1');
    $routes->POST('(:num)/activo', 'Usuarios::activo/$1');
    $routes->POST('(:num)/password', 'Usuarios::password/$1');
    $routes->POST('(:num)/borrar', 'Usuarios::borrar/$1');
});

// Inventario en el dominio principal (rutas definidas arriba).
$routes->group('inventario', $opcionesInventario, $rutasInventario);
