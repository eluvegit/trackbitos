<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-ayuda.css', 'forja.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
    /*
     * Procedimiento de Forja, de la tarjeta de la cámara a Silo. Cada paso dice
     * lo que se hace HOY y lleva su estado: al programar algo de
     * docs/forja-plan.md, cambia aquí su estado y su texto. Lo que aún es un
     * supuesto está en $supuestos.
     *
     * $siguiente: primer RW libre de este año según los discos censados.
     */
    $cmd = static fn (string $c): string => '<div class="ps-cmd"><code>' . esc($c) . '</code>'
        . '<button type="button" data-copiar="' . esc($c, 'attr') . '" aria-label="Copiar ' . esc($c, 'attr') . '" title="Copiar"><i class="bi bi-clipboard"></i></button></div>';
    $a = static fn (string $ruta, string $texto): string => '<a href="' . esc(site_url($ruta), 'attr') . '">' . esc($texto) . '</a>';
    $luego = static fn (string $html): string => '<p class="fj-luego"><b>Más adelante:</b> ' . $html . '</p>';

    $sitios  = ['disco' => ['Explorador', 'bi-folder2-open'], 'pc' => ['Terminal', 'bi-terminal'], 'web' => ['Trackbitos', 'bi-window'], 'edicion' => ['Edición', 'bi-sliders']];
    $estados = ['ya' => 'Ya funciona', 'mano' => 'De momento a mano', 'falta' => 'Por hacer'];

    // [id, título, dónde, estado, HTML de hoy, «Está bien si…»]
    $pasos = [
        ['crear', 'Crea la carpeta del proyecto', 'disco', 'mano',
            '<p>En el disco de trabajo, <code>H:\RAWS 2026</code> o la del año. El siguiente número libre, según los discos censados, es <b class="ps-id">' . esc($siguiente) . '</b>.</p>
            <div class="ps-nombre">' . esc($siguiente) . ' 20270115 Stock, Mujer en la calle (fotos + videos), Centro de Jerez, Anna</div>
            <p>El formato es el de Silo con <code>RW</code> delante: fecha, categoría, tema y contenido, lugar y personas. Dentro van las 16 subcarpetas de siempre, de <code>00 [RENDER FINAL]</code> a <code>15 FICHEROS Backup</code>.</p>
            <p class="ps-ojo"><b>El script «Crear Proyecto» aún pone <code>PRAW</code> y solo cuenta las de su carpeta.</b> Si lo usas, corrige el prefijo y el número antes de meter nada dentro: después ya no conviene renombrar.</p>'
            . $luego('la carpeta se creará desde Trackbitos, con su número y enlazada con Sesiones.'),
            'el número no sale al buscarlo en ' . $a('forja', 'Forja') . '.'],
        ['descargar', 'Descarga la tarjeta, dos veces', 'disco', 'mano',
            '<ul>
                <li>Las fotos a <code>11 RAW Fotografias</code>, los vídeos a <code>12 RAW Videos</code> con sus <code>.XML</code>, y el audio a <code>10 RAW Audios</code>.</li>
                <li>Copia lo mismo en <b>otro disco físico</b>. <code>C:</code> no vale: es el mismo aparato que <code>H:</code>.</li>
            </ul>
            <p class="ps-ojo"><b>No formatees la tarjeta</b> hasta tener las dos copias.</p>'
            . $luego('un comando hará las dos copias, comparará cada archivo y dirá «puedes formatear».'),
            'las dos carpetas tienen el mismo número de archivos y el mismo tamaño que la tarjeta.'],
        ['editar', 'Edita con todo dentro de la carpeta', 'edicion', 'ya',
            '<ul>
                <li>El catálogo de Capture One o Lightroom, en <code>14 FICHEROS Catalogo Foto</code>.</li>
                <li>El proyecto de DaVinci, exportado a <code>13 FICHEROS Proyecto Video</code>. Su base de datos está en otro sitio: sin exportarlo, el montaje no viaja con la carpeta.</li>
                <li>Los TIFF de Photoshop, donde los deja Capture One, junto a su RAW.</li>
            </ul>
            <p>A partir de aquí, <b>no renombres ni muevas la carpeta</b>: los programas guardan la ruta completa.</p>',
            'si copiaras solo esa carpeta a otro PC, no echarías nada en falta.'],
        ['cribar', 'Marca lo que no sirve', 'edicion', 'mano',
            '<p>Marca como rechazadas las fotos en Lightroom o Capture One. <b>Solo marcar, todavía no borres.</b> Nunca se descarta una sesión entera, solo lo que sobra dentro.</p>
            <p>Si una foto tiene TIFF, la retocaste: piénsatelo antes de rechazarla.</p>'
            . $luego('Forja leerá esas marcas y pasará lo rechazado a cuarentena en todas las copias. Los vídeos se marcarán en una pantalla con fotogramas.'),
            'lo que queda sin marcar es lo que querrías conservar.'],
        ['final', 'Deja el resultado en 00 [RENDER FINAL]', 'disco', 'mano',
            '<p>Fotos, vídeos y montajes acabados, <b>todo suelto</b>: es lo que irá a Silo. Si más adelante acabas algo más, ponlo en una subcarpeta y sigue ' . '<a href="#ampliar">este caso</a>' . '. De las fotos, mejor la versión con palabras clave.</p>
            <p>Lo intermedio (redimensionadas, pruebas, para redes) se queda en los <code>EXPORT</code>.</p>',
            'al abrirla ves solo lo que guardarías para siempre.'],
        ['silo', 'Mételo en Silo', 'pc', 'ya',
            '<p>Prepáralo en ' . $a('silo/nueva', 'Nueva sesión') . ' y pega el comando que te da. Como carpeta de origen, elige <code>00 [RENDER FINAL]</code>.</p>
            <p>El número de Silo es otro: <code>RW260014</code> es el bruto y <code>260014</code>, sin letras, es un resultado distinto. El procedimiento completo está en la ' . $a('silo/ayuda/sesion', 'ayuda de Silo') . '.</p>
            <p>Apunta el número de Silo en un texto dentro de <code>01 DOCS Proyecto</code>.</p>'
            . $luego('Forja guardará qué carpetas de Silo salieron de cada RW.'),
            '<code>silo --copiar</code> dice «Todas las copias están al día».'],
        ['volcar', 'Pasa el proyecto a volcado y a su copia', 'disco', 'mano',
            '<p>Cierra antes Capture One, Lightroom y DaVinci. Copia la carpeta <code>RW</code> entera a <b>dos discos distintos</b>, el de volcado y el de copia.</p>
            <p>Con FreeFileSync, usa <b>Actualizar</b> y no <b>Espejo</b>: el espejo borra en el destino lo que ya no esté en el origen.</p>
            <p>Después, censa los dos discos:</p>' . $cmd('forja')
            . $luego('lo hará el comando, comparando los archivos enteros. Faltan por elegir los discos.'),
            'al buscar el proyecto en ' . $a('forja', 'Forja') . ', cada carpeta con fotos o vídeo sale «También en» los otros dos discos.'],
        ['vaciar', 'Vacía el disco de trabajo', 'disco', 'mano',
            '<p>Vuelve a censar <code>H:</code> para comparar lo que hay ahora, no lo de hace días:</p>' . $cmd('forja H:')
            . '<p>Borra la carpeta de <code>H:</code> solo si los pasos 6 y 7 han salido bien. Empieza por un proyecto, abre su catálogo desde el disco de volcado y comprueba que encuentra las fotos; si no, enlázalas allí.</p>
            <p class="ps-ojo">El censo compara una <b>huella rápida</b>: el principio y el final de cada archivo. Sirve para orientarte, no prueba que la copia esté entera.</p>'
            . $luego('Forja comprobará los archivos enteros y solo entonces propondrá vaciar.'),
            'el resultado está en Silo y el bruto en dos discos que no son <code>H:</code>.'],
    ];

    // [id, título, icono, claves, estado, HTML]
    $casos = [
        ['ampliar', 'Añado vídeos o un montaje más tarde', 'bi-plus-square', 'añadir actualizar silo montaje video despues faltan nuevos', 'mano',
            '<p>Entran en Silo como <b>carpeta nueva</b>, con su propio número. La que ya estaba no se toca, así no hay que mover copias en los USB.</p>
            <ol>
                <li>Ponlos en una subcarpeta, por ejemplo <code>00 [RENDER FINAL]\Montaje</code>.</li>
                <li>Prepara la entrada en ' . $a('silo/nueva', 'Nueva sesión') . ', con la fecha de la sesión.</li>
                <li>Pega el comando que te da y elige esa subcarpeta como origen.</li>
                <li>Apunta el número nuevo en <code>01 DOCS Proyecto</code>, junto al primero.</li>
            </ol>
            <p>Si son cuatro fotos olvidadas, puedes añadirlas a la carpeta que ya está en <code>J:\\</code>: ' . $a('silo/ayuda/sesion#anadir', 'cómo hacerlo') . '.</p>'
            . $luego('Forja enseñará juntas todas las carpetas de Silo que salieron del mismo RW.')],
        ['corregido', 'He corregido un montaje que ya está en Silo', 'bi-film', 'version nueva sustituir video montaje corregir mismo nombre', 'mano',
            '<p>Decide cuál es la buena. Si es la nueva, sustitúyela en <code>J:\</code> con el mismo nombre y sigue ' . $a('silo/ayuda/sesion#video', 'He cambiado un vídeo') . '.</p>'
            . $luego('si coincide el nombre pero no el contenido, te enseñará las dos para que elijas.')],
        ['jpg', 'Los JPG ya están en Silo, ¿los borro de RW?', 'bi-images', 'jpg jpeg duplicado sobra limpiar render final export borrar', 'falta',
            '<p><b>Todavía no.</b> Falta poder comprobar que son las mismas fotos. La regla será esta:</p>
            <ul>
                <li>La buena es la de Silo. En <code>RW</code> quedan los RAW, los TIFF, el catálogo y el proyecto.</li>
                <li>Se compara la imagen, no el nombre. Da igual que una lleve palabras clave y la otra no.</li>
                <li>Se podrá quitar si está en el Maestro y en un USB, y conservas su RAW (y su TIFF, si lo tiene).</li>
                <li>Si la de <code>RW</code> es mejor o es otra edición, avisa y eliges.</li>
            </ul>'],
        ['tiff', 'He retocado una foto en Photoshop', 'bi-brush', 'tiff tif photoshop retoque capture one psd', 'ya',
            '<p>El TIFF es tu trabajo y no se puede rehacer desde el RAW: trátalo como un original. Déjalo junto a su RAW, porque Capture One lo enlaza ahí, y no lo borres aunque el JPG esté en Silo.</p>'],
        ['renombrar', 'Quiero renombrar o mover una carpeta RW', 'bi-pencil', 'cambiar nombre mover ruta enlace roto catalogo no encuentra fotos offline praw', 'mano',
            '<p>Evítalo si ya tiene catálogo o proyecto. Si no hay más remedio:</p>
            <ol>
                <li>Cierra los programas y renombra la carpeta.</li>
                <li>Abre el catálogo y enlaza de nuevo la carpeta de fotos.</li>
                <li>En DaVinci, vuelve a enlazar los clips.</li>
            </ol>
            <p>Si algo no enlaza, devuelve a la carpeta su nombre anterior. Las <code>PRAW</code> antiguas pueden quedarse así: se cambiarán todas de una vez, más adelante.</p>'],
        ['antigua', 'Sesión antigua, solo RAW y un catálogo general', 'bi-archive', 'antiguo lightroom capture one raws 2013 2018 catalogo general disco', 'mano',
            '<p><b>No la muevas ni la conviertas a RW.</b> Su sitio es donde el catálogo la espera. Censa su disco y búscala en ' . $a('forja', 'Forja') . ' por el nombre de la carpeta.</p>'
            . $luego('se cruzará con los catálogos, para saber cuáles faltan y en qué disco está cada una.')],
        ['varias', 'De un proyecto salen varias carpetas de Silo', 'bi-diagram-3', 'varios resultados uno a muchos vhs cinta cumpleaños dividir', 'mano',
            '<p>Es normal, sobre todo en VHS. Prepara una entrada en ' . $a('silo/nueva', 'Nueva sesión') . ' por cada resultado y apunta todos los números en <code>01 DOCS Proyecto</code>.</p>'],
        ['vhs', 'Es una cinta VHS', 'bi-cassette', 'vhs cinta remasterizar restaurar digitalizar mpg recuerdos', 'falta',
            '<p>Tendrá sus propias carpetas: originales digitalizados, restauración, DaVinci, recursos y renders. Mientras se decide:</p>
            <ul>
                <li>Los <code>.mpg</code> digitalizados son <b>recuerdos</b>: no se criban y necesitan dos copias.</li>
                <li>El resultado va a Silo con la fecha de lo grabado, no la del render.</li>
            </ul>'],
        ['viaje', 'Me llevo el trabajo en un SSD', 'bi-briefcase', 'viaje ssd portatil fuera llevar sincronizar', 'mano',
            '<p>Copia la carpeta <code>RW</code> al SSD y <b>no la toques en el PC hasta volver</b>. A la vuelta, cópiala con <b>Actualizar</b> en FreeFileSync. Si has cambiado los dos lados, no copies nada encima: compáralos antes.</p>'
            . $luego('un botón «Me llevo el SSD» marcará la sesión como de viaje y evitará pisarla.')],
        ['lleno', 'El disco de trabajo está lleno', 'bi-device-hdd', 'espacio lleno sin sitio h liberar', 'mano',
            '<p>Lo que libera sitio sin riesgo es pasar un proyecto acabado por los pasos 7 y 8. Para ver cuál ocupa más, pulsa el disco en ' . $a('forja', 'Forja') . '.</p>
            <p>No borres RAW ni originales con prisa: primero, las dos copias.</p>'],
        ['copia', 'Hay algo en rojo: falta una copia', 'bi-files', 'copia incompleta falta backup bk pareja original rojo por copiar check gris dos discos', 'mano',
            '<p>La regla es <b>original y una copia, en dos discos físicos distintos</b>. ' . $a('forja', 'Forja') . ' dice qué falta, pero todavía no copia:</p>
            <ol>
                <li>Conecta los dos discos, mejor en los puertos de atrás, y mira qué letra es cada uno con <code>forja --conectados</code>.</li>
                <li>En el árbol, pulsa <b>Solo sin copia</b> para ver las carpetas.</li>
                <li>Copia <b>solo lo que falta</b>, del original a la copia y en la misma ruta. Si la copia ya tiene un archivo con ese nombre, no lo pises: mira el caso siguiente.</li>
                <li>Comprueba lo copiado comparando el contenido, no solo el tamaño y la fecha. En FreeFileSync, la comparación <b>Contenido del archivo</b>.</li>
                <li>Vuelve a censar la copia. El rojo tiene que desaparecer.</li>
            </ol>
            <p>Si hay algo <b>en la copia y no en el original</b>, no lo borres: puede ser lo único que queda de algo que se perdió.</p>'],
        ['edicion-vieja', 'La copia tiene una versión vieja del archivo', 'bi-clock-history', 'edicion editada sustituir version anterior xmp tif dng actualizar copia', 'mano',
            '<p>Pasa cuando editas el original después de copiarlo. Antes de sustituir nada:</p>
            <ol>
                <li>Comprueba que la del original es la más nueva.</li>
                <li>Guarda la vieja en una carpeta <code>_VERSIONES ANTERIORES</code> con la fecha, en el mismo disco.</li>
                <li>Copia la nueva en su sitio y compruébala.</li>
            </ol>
            <p>Así se hizo con las 372 de <code>BKRAW-23</code> el 2 de enero de 2027. Las viejas salen en azul; cuándo borrarlas lo decides tú.</p>
            <p>En los discos del ordenador anterior, Windows puede decir <b>Acceso denegado</b> al mover un archivo. Copia la vieja en vez de moverla.</p>'],
        ['azul', 'Está en un solo disco, pero no me preocupa', 'bi-info-circle', 'azul asumir ignorar anomalia rojo no importa motivo', 'ya',
            '<p>Anótalo con su motivo y pasará de rojo a azul. Vale para una carpeta entera o para un archivo:</p>' . $cmd('forja --asumir "SSD 2" "Escritorio\prueba.jpg" "Imagen de prueba"')
            . '<p>Con el motivo vacío, <code>""</code>, vuelve a contar. Si marcas una carpeta, lo que metas después en ella también saldrá en azul.</p>'],
        ['catalogos', 'Qué copio de un catálogo de Lightroom o Capture One', 'bi-journal-album', 'catalogo lightroom capture one cache previews lrdata copiar', 'mano',
            '<p>La <b>versión actual</b>, con el programa cerrado. Las vistas previas y la caché no hacen falta: el programa las vuelve a crear. Los catálogos de cada proyecto ya viajan dentro de su carpeta <code>RW</code>.</p>'],
        ['no-forja', 'Una carpeta no es de Forja', 'bi-slash-circle', 'fuera cursos videos caseros excluir no censar', 'ya',
            '<p>Se saca de la lista y no se vuelve a censar. En el disco no se toca nada:</p>' . $cmd('forja --fuera "My Book" "CURSOS"')],
        ['salud', 'Un disco hace ruidos o da errores', 'bi-activity', 'smart salud clic temperatura cable puerto error desconecta', 'mano',
            '<p>Cambia primero el cable y el puerto: los de atrás dan menos problemas. Si sigue, no escribas en él y mira su estado SMART en PowerShell <b>como administrador</b>, con la letra del disco:</p>' . $cmd('smartctl -a E:')
            . '<p>Malas señales: <code>Reallocated</code>, <code>Pending</code> o <code>Uncorrectable</code> por encima de 0. En ese caso, copia primero lo que esté en rojo.</p>'],
        ['cambios', 'He movido o borrado cosas después de censar', 'bi-arrow-repeat', 'repetir censo actualizar desactualizado otra vez', 'ya',
            '<p>La web enseña lo que había el día del censo. Vuelve a censar ese disco: solo lee lo que ha cambiado.</p>' . $cmd('forja')],
        ['que-disco-es', 'No sé qué disco es cada letra', 'bi-question-circle', 'letra unidad identificar ficha json conectado cual es', 'ya',
            '<p>Las letras cambian, así que Forja no se fía de ellas. Pregúntale qué hay conectado:</p>' . $cmd('forja --conectados')
            . '<p>Para censar puedes usar el nombre en vez de la letra:</p>' . $cmd('forja BKRAW-23')
            . '<p>Para dejar en cada disco conectado una ficha con su nombre, <code>.forja_disco.json</code>:</p>' . $cmd('forja --identificar')
            . '<p>La ficha se queda en el disco aunque lo conectes a otro ordenador. Si ya tiene una, no la pisa. Si la ficha y el aparato no cuadran (un clon, otra caja), avisa y no toca nada.</p>
            <p>En los discos que también son de Silo convive con la suya, <code>.silo_unit.json</code>.</p>'],
        ['disco-nuevo', 'Estreno un disco', 'bi-usb-drive', 'nuevo disco pegatina etiqueta nombre comprar', 'ya',
            '<p>Ponle una pegatina, conéctalo y ejecuta <code>forja</code>. Cuando pregunte, escribe lo mismo que en la pegatina.</p>' . $cmd('forja')
            . '<p>Después, déjale su ficha:</p>' . $cmd('forja --identificar') . '
            <p>Si va a ser copia de otro, dímelo para apuntar la pareja: el comando aún no lo pregunta.</p>'],
    ];

    // [síntoma, solución]
    $fallos = [
        ['Se ha desconectado o lo he cortado a medias', 'Repite <code>forja</code> con ese disco. Las huellas ya leídas no se repiten.'],
        ['El disco no sale en la lista', 'Espera unos segundos y pulsa Enter para volver a mirar. Si tampoco lo ve el Explorador, prueba otro cable u otro puerto.'],
        ['«El resumen no ha llegado a Trackbitos»', 'El censo está guardado en el PC. Repite el envío con <code>forja --web</code>.'],
        ['«Sin poder leer»', 'Una carpeta de Windows es normal. Si son fotos o vídeos, el disco puede estar fallando: no escribas nada en él y copia primero lo que solo esté ahí.'],
        ['Sale en rojo y sé que tiene copia', 'Ese otro disco aún no está censado, o el archivo no es idéntico.'],
        ['No me acuerdo de qué tiene un disco', 'Búscalo en ' . $a('forja', 'Forja') . ', o escribe <code>forja --informe VID23</code>. No hace falta conectarlo.'],
    ];

    // [supuesto, lo que falta por decidir]
    $supuestos = [
        ['Trabajo en <code>H:</code>, solo con las sesiones en curso', '—'],
        ['Cada proyecto acabado, en dos discos: volcado y copia', 'Qué discos. Se decide con el censo hecho.'],
        ['Lo nuevo es <code>RW</code> con 16 subcarpetas; lo antiguo se queda como está', 'Cuándo se renombran las <code>PRAW</code>.'],
        ['Lo que va a Silo es <code>00 [RENDER FINAL]</code>', 'En casi todos los proyectos de 2025 está vacía: habrá que buscar sus finales en los <code>EXPORT</code>.'],
        ['Lo que se termina después entra en Silo como carpeta nueva', '—'],
        ['Lo descartado pasa por cuarentena antes de borrarse', 'Cuánto dura. De momento, 60 días.'],
        ['Los recuerdos, los RAW con retoque y los TIFF no se criban', '—'],
        ['El VHS es un proyecto aparte, con una carpeta por cinta', 'Sus subcarpetas.'],
        ['iDrive y Amazon Photos se apuntan, no se comprueban', 'Qué hay subido en cada uno.'],
    ];
    $estado = static fn (string $e): string => '<span class="fj-hoy ' . $e . '">' . $estados[$e] . '</span>';
?>

<div class="fv sv ayuda fj">
<div class="sv-cab">
    <div class="fv-top">
        <nav class="fv-crumbs" aria-label="Dónde estás"><a class="miga" href="<?= site_url('forja') ?>">Forja</a><i class="bi bi-chevron-right"></i><span class="t1" aria-current="page">Ayuda</span></nav>
    </div>
    <h1>De la tarjeta a Silo</h1>
</div>

<div class="sy">
<nav class="sy-indice" aria-label="Apartados">
    <a class="ir" href="#idea"><i class="bi bi-lightbulb"></i>La idea</a>
    <a class="ir" href="#censo"><i class="bi bi-device-hdd"></i>Censar un disco</a>
    <a class="ir" href="#colores"><i class="bi bi-check2-all"></i>Colores y checks</a>
    <a class="ir" href="#pasos"><i class="bi bi-list-ol"></i>Una sesión, paso a paso</a>
    <a class="ir" href="#casos"><i class="bi bi-signpost-split"></i>¿Y si…?</a>
    <?php foreach ($casos as [$id, $titulo]): ?><a class="ir sub" href="#<?= $id ?>"><?= esc($titulo) ?></a><?php endforeach; ?>
    <a class="ir" href="#fallos"><i class="bi bi-life-preserver"></i>Algo no sale</a>
    <a class="ir" href="#supuestos"><i class="bi bi-question-diamond"></i>Por decidir</a>
</nav>
<div class="sy-cuerpo ps">
    <section id="idea">
        <h2>La idea</h2>
        <p><b>Forja guarda los brutos</b> y el trabajo de edición, en carpetas <code>RW260014 …</code>. <b>Silo guarda el resultado</b>, en carpetas <code>260014 …</code>. Los números no coinciden: de un bruto pueden salir varios resultados.</p>
        <div class="fj-camino" role="img" aria-label="Tarjeta, disco de trabajo, y de ahí el resultado a Silo y el bruto a volcado y copia">
            <span><i class="bi bi-sd-card"></i>Tarjeta</span><i class="bi bi-arrow-right"></i>
            <span class="on"><i class="bi bi-lightning-charge"></i>Trabajo <small>H:</small></span><i class="bi bi-arrow-right"></i>
            <span><i class="bi bi-archive"></i>Silo <small>resultado</small></span><b>+</b>
            <span><i class="bi bi-hdd-stack"></i>Volcado y copia <small>bruto</small></span>
        </div>
        <p>Forja se está construyendo. Cada paso cuenta lo que se hace hoy y lleva su marca: <?= $estado('ya') ?> <?= $estado('mano') ?> <?= $estado('falta') ?></p>
    </section>

    <section id="censo">
        <h2>Censar un disco <?= $estado('ya') ?></h2>
        <div class="ps-tres">
            <div class="sv-panel">
                <h2><i class="bi bi-plug"></i>1. Conéctalo</h2>
                <p>De uno en uno, también los de copia. El censo <b>solo lee</b>: no cambia nada en el disco.</p>
            </div>
            <div class="sv-panel destaca">
                <h2><i class="bi bi-terminal"></i>2. Lánzalo</h2>
                <p>En PowerShell. Elige la letra y después su pegatina.</p>
                <?= $cmd('forja') ?>
            </div>
            <div class="sv-panel">
                <h2><i class="bi bi-window"></i>3. Míralo aquí</h2>
                <p>Al terminar aparece en <?= $a('forja', 'Forja') ?>, comparado con los demás.</p>
            </div>
        </div>
        <p>Un disco mecánico con muchas fotos puede tardar media hora o más. Puedes cortar con Ctrl+C y seguir otro día. Mientras tanto, no muevas ni renombres nada en él.</p>
    </section>

    <section id="colores">
        <h2>Colores y checks</h2>
        <p>Todo debe estar en <b>dos discos físicos</b>. Se calcula con lo que había el día de cada censo.</p>
        <ul>
            <li><i class="bi bi-folder-check fj-verde" aria-hidden="true"></i> <b>Verde:</b> está en otro disco.</li>
            <li><i class="bi bi-folder-minus fj-azul" aria-hidden="true"></i> <b>Azul:</b> está en un solo disco, pero ya lo has mirado y no preocupa. <a href="#azul">Cómo se marca</a>.</li>
            <li><i class="bi bi-folder-fill fj-roja" aria-hidden="true"></i> <b>Rojo:</b> está en un solo disco y hay que copiarlo. <a href="#copia">Cómo se copia</a>.</li>
        </ul>
        <p>Arriba, los discos van agrupados por parejas y en grises: el <b>original</b> en blanco, la <b>copia</b> en contorno. La barra de debajo dice lo lleno que está cada disco: <b>verde</b> si le queda mucho sitio y cada vez más <b>roja</b> según se llena. No tiene que ver con las copias.</p>
        <p>Junto al nombre de cada disco, como en WhatsApp:</p>
        <ul>
            <li><i class="bi bi-check2-all fj-verde" aria-hidden="true"></i> <b>Doble check verde:</b> todo lo suyo está en dos discos.</li>
            <li><i class="bi bi-check2 fj-verde" aria-hidden="true"></i> <b>Un check verde:</b> solo falta lo azul.</li>
            <li><i class="bi bi-check2 fj-gris" aria-hidden="true"></i> <b>Un check gris:</b> queda algo por copiar.</li>
        </ul>
    </section>

    <section id="pasos">
        <h2>Una sesión, paso a paso</h2>
        <ol class="ps-pasos">
            <?php foreach ($pasos as $i => [$id, $titulo, $donde, $est, $html, $bien]): ?>
                <li id="paso-<?= $id ?>">
                    <span class="ps-num" aria-hidden="true"><?= $i + 1 ?></span>
                    <div>
                        <div class="ps-paso-cab">
                            <h3><?= esc($titulo) ?></h3>
                            <span class="ps-donde"><i class="bi <?= $sitios[$donde][1] ?>"></i> <?= $sitios[$donde][0] ?></span>
                            <?= $estado($est) ?>
                        </div>
                        <?= $html ?>
                        <div class="ps-bien"><i class="bi bi-check2-circle"></i><span><b>Está bien si</b> <?= $bien ?></span></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section id="casos">
        <h2>¿Y si…?</h2>
        <label class="visually-hidden" for="ps-q">Buscar un caso</label>
        <div class="sy-buscar" style="margin-bottom: 12px"><i class="bi bi-search"></i>
        <input type="search" class="fv-input" id="ps-q" placeholder="Busca tu caso: montaje, JPG, TIFF, renombrar, viaje…" autocomplete="off"></div>
        <?php foreach ($casos as [$id, $titulo, $icono, $claves, $est, $html]): ?>
            <details class="ps-caso" id="<?= $id ?>" data-claves="<?= esc($claves, 'attr') ?>">
                <summary><i class="bi <?= $icono ?>"></i> <?= esc($titulo) ?> <i class="bi bi-chevron-down"></i></summary>
                <div><p><?= $estado($est) ?></p><?= $html ?></div>
            </details>
        <?php endforeach; ?>
        <p id="ps-vacio" hidden>Ningún caso coincide. Prueba con otra palabra.</p>
    </section>

    <section id="fallos">
        <h2>Algo no sale</h2>
        <div class="ps-tabla"><table>
            <thead><tr><th>Qué pasa</th><th>Qué hacer</th></tr></thead>
            <tbody><?php foreach ($fallos as [$que, $sol]): ?><tr><td><?= esc($que) ?></td><td><?= $sol ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    </section>

    <section id="supuestos">
        <h2>Por decidir</h2>
        <p>Esta ayuda da por buenas estas ideas. Si cambia alguna, cambia el procedimiento.</p>
        <div class="ps-tabla"><table>
            <thead><tr><th>Se da por hecho</th><th>Falta decidir</th></tr></thead>
            <tbody><?php foreach ($supuestos as [$que, $falta]): ?><tr><td><?= $que ?></td><td><?= $falta ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    </section>
</div>
</div>
</div>

<script>
(function () {
    const casos = [...document.querySelectorAll('.ps-caso')], q = document.getElementById('ps-q');
    const normal = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const textos = new Map(casos.map(c => [c, normal(c.textContent + ' ' + c.dataset.claves)]));
    function filtrar() {
        const palabras = normal(q.value.trim()).split(/\s+/).filter(Boolean);
        let n = 0;
        casos.forEach(c => { c.hidden = !palabras.every(p => textos.get(c).includes(p)); if (!c.hidden) n++; });
        document.getElementById('ps-vacio').hidden = n > 0;
    }
    // Un enlace a un caso lo abre, también al llegar con el ancla puesta.
    function abrir(hash) {
        const c = casos.find(x => '#' + x.id === hash);
        if (!c) return;
        if (c.hidden) { q.value = ''; filtrar(); }
        c.open = true;
        c.scrollIntoView();
    }
    q.addEventListener('input', filtrar);
    document.querySelectorAll('.sy a[href^="#"]').forEach(a => a.addEventListener('click', () => setTimeout(() => abrir(a.hash))));
    abrir(location.hash);
    document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(b.dataset.copiar);
            b.innerHTML = '<i class="bi bi-check2"></i>';
            setTimeout(() => { b.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1200);
        } catch (e) {}
    }));
})();
</script>
<?= $this->endSection() ?>
