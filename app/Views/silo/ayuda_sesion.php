<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-ayuda.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
    /*
     * Procedimiento: de una sesión acabada en otro disco a verla en la web, y
     * qué repetir cuando cambia. La referencia (conceptos, comandos) está en
     * silo/ayuda. $anio: las dos cifras
     * del año actual; $ultimoId: el ID más alto de ese año, o null.
     *
     * Lo que dice aquí sale de silo-agente/agente.py y copias-web/copias.py:
     * si cambian (letra J:, formatos, cómo detectan cambios), cambia esto.
     */
    $cmd = static fn (string $c): string => '<div class="ps-cmd"><code>' . esc($c) . '</code>'
        . '<button type="button" data-copiar="' . esc($c, 'attr') . '" aria-label="Copiar ' . esc($c, 'attr') . '" title="Copiar"><i class="bi bi-clipboard"></i></button></div>';
    $a = static fn (string $ruta, string $texto): string => '<a href="' . esc(site_url($ruta), 'attr') . '">' . esc($texto) . '</a>';

    $siguiente = $ultimoId !== null ? (string) ($ultimoId + 1) : $anio . '0001';
    $ejemplo   = $siguiente . ' 20261220 Encargo, Sesión De Danza (Fotos), Arte Por Danza (Jerez), Lucia';

    $sitios = ['disco' => ['Explorador', 'bi-folder2-open'], 'pc' => ['Terminal', 'bi-terminal'], 'web' => ['Trackbitos', 'bi-window']];

    // [id, título, dónde, HTML, «Está bien si…» (HTML)]
    $pasos = [
        ['preparar', 'Deja la sesión lista en el otro disco', 'disco',
            '<ul>
                <li>Solo lo que quieras guardar: la selección acabada, no los descartes.</li>
                <li><b>Todo suelto en una carpeta, sin subcarpetas.</b> Lo que esté en una subcarpeta no se cataloga, no se ve en la web y <b>tampoco se copia a los USB</b>.</li>
                <li>Las fotos HEIC (iPhone), pásalas antes a JPG: no se pueden convertir para la web.</li>
                <li>DNG, RAF y PSD se guardan y se copian a los USB, pero no se ven en la web. Si quieres verlos, añade también su JPG.</li>
            </ul>',
            'al abrir la carpeta ves directamente las fotos y los vídeos.'],
        ['id', 'Mira qué ID le toca', 'web',
            ($ultimoId !== null
                ? '<p>El último usado este año es <b>' . esc((string) $ultimoId) . '</b>, así que el siguiente es <b class="ps-id">' . esc($siguiente) . '</b>.</p>'
                : '<p>Aún no hay ninguna de este año, así que es la primera: <b class="ps-id">' . esc($siguiente) . '</b>.</p>')
            . '<p>Las dos primeras cifras son el <b>año en que la metes en Silo</b>, no el de la sesión: una de 2019 que incorpores este año también empieza por ' . esc($anio) . '. Las otras cuatro son la cuenta, que empieza de nuevo cada año.</p>'
            . '<p>Si en <code>J:\</code> tienes carpetas nuevas que aún no has escaneado, cuenta también con ellas.</p>
            <p class="ps-ojo"><b>No repitas nunca un ID.</b> Si dos carpetas lo comparten, la segunda sustituye a la primera en el catálogo.</p>',
            'ninguna carpeta de <code>J:\</code> empieza por ese número.'],
        ['copiar', 'Cópiala al Maestro con un «_» delante', 'disco',
            '<p>Conecta el Maestro y comprueba que es la unidad <b>J:</b>. La conversión para la web solo mira en <code>J:\</code>.</p>
            <p>Copia la carpeta entera a la raíz de <code>J:\</code>, no dentro de otra, con un nombre provisional:</p>
            <div class="ps-nombre">J:\_sesion danza lucia</div>
            <p>Con el <code>_</code> delante Silo la ignora, así que no la cataloga a medio copiar. <b>Copia, no muevas:</b> el original se queda donde está hasta el último paso.</p>',
            'en Propiedades, las dos carpetas tienen el mismo número de archivos y el mismo tamaño.'],
        ['nombre', 'Ponle su nombre definitivo', 'disco',
            '<p>De ese nombre salen la fecha, la categoría, el lugar y las personas:</p>
            <div class="ps-nombre">' . esc($ejemplo) . '</div>
            <div class="ps-tabla"><table>
                <tr><th>ID</th><td>El del paso 2, y un espacio.</td></tr>
                <tr><th>Fecha</th><td>La de la sesión: <code>AAAAMMDD</code>. Si no sabes el día, <code>AAAAMM</code>; si no sabes nada, <code>sinfecha</code>.</td></tr>
                <tr><th>Categoría</th><td>Una de las que ya usas (Recuerdos, Stock, Encargo, Viaje, Evento…). Míralas en ' . $a('silo/vocabulario', 'Vocabulario') . ': «Sesion» y «Sesiones» serían dos distintas.</td></tr>
                <tr><th>Tema</th><td>Qué es. Al final, entre paréntesis, lo que lleva: <code>(Fotos)</code>, <code>(Vídeos)</code>, <code>(Montajes)</code> o <code>(Fotos + Vídeos)</code>.</td></tr>
                <tr><th>Lugar</th><td>Sin comas dentro: <code>Arte Por Danza (Jerez)</code>.</td></tr>
                <tr><th>Personas</th><td>Las que quieras, separadas por comas.</td></tr>
            </table></div>
            <p>El orden es fijo. Si falta un dato, deja su hueco: <code>Encargo, Retratos (Fotos), , Lucia</code> no tiene lugar.</p>',
            'el nombre empieza por el ID y ya no lleva <code>_</code>.'],
        ['catalogar', 'Métela en el catálogo', 'pc',
            '<p>Abre PowerShell, en cualquier carpeta:</p>' . $cmd('silo') .
            '<p>Lee el Maestro, da de alta la sesión con sus miniaturas y decide a qué USB le toca ir. Todavía no copia nada a los USB ni sube las fotos.</p>',
            'sale «generando proxies» con el nombre de tu carpeta, y no aparece como <code>saltada</code> ni como <code>ERROR</code>.'],
        ['subir', 'Conviértela y súbela a Hostinger', 'pc',
            $cmd('silo --web subir') .
            '<p>Hace copias ligeras (fotos y vídeos a 720p) y sube solo lo que falta. Los originales no se tocan ni se suben. Las fotos van rápido; los vídeos largos tardan bastante más.</p>
            <p>Si se corta, repite el mismo comando: sigue por donde iba. Para ver antes cuánto hay pendiente, sin hacer nada: <code>silo --web ver</code>.</p>',
            'termina con «<b>Comprobado: está todo en Hostinger</b>» y no lista ninguna que no se haya podido convertir.'],
        ['ver', 'Compruébala en la web', 'web',
            '<p>Abre ' . $a('silo/galeria', 'Recuerdos') . ', ordena por <b>Últimas añadidas</b> y entra en la sesión. Abre una foto y, si hay, un vídeo.</p>
            <p>Solo se ve con tu usuario administrador: no es un enlace que puedas pasar a un cliente.</p>',
            'el número de fotos y vídeos coincide con el de la carpeta.'],
        ['usb', 'Haz las copias de seguridad', 'pc',
            $cmd('silo --copiar') .
            '<p>Te pide los USB de uno en uno, por el nombre de su pegatina. Deja conectado el Maestro: los ficheros salen de ahí.</p>
            <p>Si en ' . $a('silo/unidades', 'Unidades') . ' sale como «pendiente de almacenar», no cabe en ningún USB: ' . $a('silo/ayuda#pendiente', 'qué hacer') . '.</p>',
            'al repetir <code>silo --copiar</code> dice «<b>Todas las copias están al día</b>» y, en la ficha de la sesión (botón <i class="bi bi-info-lg"></i>), salen el Maestro, la copia por año y la copia por temática. Mira las dos cosas: la ficha enseña los USB que le tocan aunque aún no se haya copiado.'],
        ['limpiar', 'Ahora sí, borra la del otro disco', 'disco',
            '<p>Solo si los pasos 6, 7 y 8 han salido bien. Hostinger <b>no es una copia de seguridad</b>: allí solo hay versiones reducidas.</p>
            <p>Desde este momento la buena es la de <code>J:\</code>. Cualquier cambio se hace ahí.</p>',
            'la sesión está en el Maestro y en dos USB.'],
    ];

    // Limpieza de copias web que ya no corresponden a nada: la usan varios casos.
    $huerfanas = '<a href="#huerfanas">copias web sobrantes</a>';

    // [id, título, icono, claves para el buscador, HTML]
    $casos = [
        ['anadir', 'He añadido fotos o vídeos', 'bi-plus-square', 'añadir nuevas mas fotos entregar',
            '<p>Mételos en la carpeta de <code>J:\</code>, sueltos, y ejecuta los tres:</p>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar')
            . '<p>Solo se convierte, se sube y se copia lo nuevo.</p>'],
        ['editar', 'He retocado fotos y se llaman igual', 'bi-brush', 'editar retocar modificar reeditar sustituir foto lightroom photoshop mismo nombre no cambia sigue saliendo la antigua',
            '<p>Sustitúyelas en <code>J:\</code> con el mismo nombre:</p>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar')
            . '<p><b>¿La web sigue enseñando la antigua?</b> Recarga la página. Si no cambia, es que la nueva pesa exactamente lo mismo: la conversión nota los cambios por el <b>tamaño del fichero</b>. Borra su copia en el PC, <code>C:\ServBay\silo-fotos\ID\nombre.jpg.avif</code>, y repite <code>silo --web subir</code>.</p>'],
        ['video', 'He cambiado un vídeo', 'bi-film', 'video montaje nueva version sustituir resumen',
            '<p>Igual que una foto: sustitúyelo en <code>J:\</code> y ejecuta los tres comandos.</p>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar')
            . '<p>Los de más de 5 minutos llevan además un resumen de 1 minuto, que se rehace solo. Si el nuevo ya no llega a 5 minutos, el resumen viejo se queda en Hostinger y se seguiría ofreciendo: borra allí <code>nombre.mp4.resumen.webm</code> (' . $huerfanas . ').</p>'],
        ['quitar', 'He quitado fotos', 'bi-dash-square', 'borrar quitar eliminar fotos sobrantes purgar',
            '<p>Bórralas de la carpeta de <code>J:\</code>:</p>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar --purgar')
            . '<p>Con <code>silo</code> dejan de verse en la web. <code>--purgar</code> las borra también de los USB; sin él, se quedan allí. Ojo: los <b>ficheros</b> sueltos los borra sin preguntar; solo pide escribir BORRAR para <b>carpetas</b> enteras. Para ver antes qué borraría, añade <code>--dry-run</code>.</p>
            <p>Sus copias web se quedan guardadas sin verse: ' . $huerfanas . '.</p>'],
        ['fichero', 'He cambiado el nombre de algunas fotos', 'bi-input-cursor-text', 'renombrar ficheros fotos nombre archivo',
            $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar')
            . '<p>Para la web son fotos nuevas: se convierten y suben otra vez. En los USB solo se renombran. Las copias web con el nombre viejo sobran: ' . $huerfanas . '.</p>'],
        ['nombre-carpeta', 'He corregido el tema, el lugar o las personas', 'bi-pencil', 'renombrar carpeta nombre sesion tema lugar personas titulo',
            '<p>Renombra la carpeta en <code>J:\</code> <b>sin tocar el ID</b>:</p>'
            . $cmd('silo') . $cmd('silo --renombrar')
            . '<p>No hay que subir nada: las fotos de Hostinger van por ID. <code>--renombrar</code> pide los USB y les cambia el nombre, sin copiar y sin necesitar el Maestro.</p>
            <p class="ps-ojo">No lo corrijas con «Reclasificar» en la web: el siguiente <code>silo</code> vuelve a poner lo que diga el nombre de la carpeta.</p>'],
        ['fecha', 'He corregido la fecha o la categoría', 'bi-calendar-event', 'fecha año categoria cambiar mover sin fecha dias',
            '<p>Renombra la carpeta en <code>J:\</code>, sin tocar el ID:</p>'
            . $cmd('silo') . $cmd('silo --copiar --purgar')
            . '<p>Al cambiar de año o de categoría puede tocarle otro USB: <code>--copiar</code> la lleva al nuevo. Si el USB antiguo no te lo pide, limpia su copia nombrándolo: <code>silo --copiar A64-1 --purgar</code>.</p>
            <p><b>Si has cambiado el año</b>, puede que la galería enseñe fotos como «sin fecha»: descarta las que se alejan más de un año de la fecha de la carpeta, y eso no se recalcula solo. Borra <code>C:\ServBay\silo-fotos\ID\indice.json</code> y ejecuta <code>silo --web subir</code>.</p>'],
        ['rehacer', 'He rehecho la sesión entera', 'bi-arrow-repeat', 'rehacer entera nueva edicion resubir todo sustituir sesion completa',
            '<p>Mantén el <b>mismo ID</b> y cambia solo el contenido:</p>
            <ol>
                <li>Copia la versión nueva a <code>J:\</code> con un <code>_</code> delante y comprueba que está completa.</li>
                <li>Vacía la carpeta antigua y mete dentro los ficheros nuevos. No escanees con la carpeta vacía.</li>
                <li>Ejecuta los tres:</li>
            </ol>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar --purgar')
            . '<p>Lo que ya no exista con el mismo nombre deja ' . $huerfanas . '. Borra al final la carpeta con <code>_</code>.</p>'],
        ['cambiar-id', 'Me equivoqué de ID', 'bi-123', 'id equivocado cambiar numero duplicado repetido',
            '<p>Evítalo si puedes: para Silo es <b>otra sesión</b>. La ficha antigua desaparece, con sus notas, y todo se convierte, se sube y se copia de nuevo.</p>
            <p>Si dos carpetas comparten ID no hay otra: cambia el de la más reciente por el siguiente libre.</p>'
            . $cmd('silo') . $cmd('silo --web subir') . $cmd('silo --copiar --purgar')
            . '<p>Quedan ' . $huerfanas . ' del ID antiguo, salvo que siga usándolo la otra carpeta.</p>'],
        ['borrar', 'Quiero borrar la sesión', 'bi-trash', 'borrar eliminar sesion entera quitar de la web',
            '<ol>
                <li>Borra la carpeta de <code>J:\</code> y ejecuta <code>silo</code>. Desaparece del catálogo y de la web.</li>
                <li>Abre ' . $a('silo/ids', 'ID sin carpeta') . ': ahí sale su número, con los USB donde estaba copiada. <b>Apunta por qué la has borrado.</b></li>
                <li>Bórrala de esos USB, <b>nombrándolos</b> (sin nombre los da por al día y no los pide):</li>
            </ol>'
            . $cmd('silo --copiar A64-1 T500-1 --purgar')
            . '<p>Por último, limpia sus ' . $huerfanas . '. No uses «Eliminar del catálogo» en la web: mientras la carpeta siga en <code>J:\</code>, el siguiente <code>silo</code> la vuelve a dar de alta.</p>'],
        ['hueco', 'Falta un número y no sé por qué', 'bi-question-diamond', 'hueco id sin carpeta falta numero descuido borrada recuperar motivo',
            '<p>Todos los números sin carpeta están en ' . $a('silo/ids', 'ID sin carpeta') . ', con el nombre que tenían y los USB donde estaban, si consta. Los que no tienen motivo avisan en ' . $a('silo/avisos', 'Avisos') . '.</p>
            <ul>
                <li><b>Fue un descuido:</b> copia la carpeta desde el USB a <code>J:\</code> y ponle el nombre que sale en la lista, con el ID delante (en el USB lo lleva al final). Ejecuta <code>silo</code>. Hazlo <b>antes</b> de usar <code>--purgar</code>.</li>
                <li><b>Fue a propósito:</b> apunta el motivo y deja de avisar.</li>
            </ul>
            <p>Un número borrado no se vuelve a usar: en los USB o en Hostinger pueden quedar restos suyos.</p>'],
        ['huerfanas', 'Limpiar copias web sobrantes', 'bi-eraser', 'huerfanas sobrantes limpiar hostinger ftp filezilla espacio ya no estan en j',
            '<p>Son copias de ficheros borrados o renombrados. No se ven en la web, solo ocupan: puedes dejarlas. <code>silo --web ver</code> dice cuántas hay.</p>
            <p>Para borrarlas, <b>primero en el PC</b>; si no, la siguiente subida las repone:</p>
            <ol>
                <li>En el PC: <code>C:\ServBay\silo-fotos\ID\</code> y <code>C:\ServBay\silo-videos\ID\</code>.</li>
                <li>En Hostinger, con FileZilla: <code>/trackbitos/writable/silo-web/fotos/ID/</code> y <code>…/videos/ID/</code>.</li>
            </ol>
            <p>Si la sesión sigue existiendo, borra solo los ficheros que sobran, no la carpeta entera ni su <code>indice.json</code>.</p>'],
    ];

    // Qué ejecutar según el cambio: [ancla, cambio, silo, web, usb]
    $resumen = [
        ['anadir', 'Añadir fotos o vídeos', true, true, '--copiar'],
        ['editar', 'Retocar con el mismo nombre', true, true, '--copiar'],
        ['quitar', 'Quitar fotos', true, true, '--copiar --purgar'],
        ['fichero', 'Renombrar fotos', true, true, '--copiar'],
        ['nombre-carpeta', 'Tema, lugar o personas', true, false, '--renombrar'],
        ['fecha', 'Fecha o categoría', true, 'Si cambia el año', '--copiar --purgar'],
        ['rehacer', 'Rehacerla entera', true, true, '--copiar --purgar'],
        ['cambiar-id', 'Cambiar el ID', true, true, '--copiar --purgar'],
        ['borrar', 'Borrar la sesión', true, false, '--copiar USB --purgar'],
    ];

    // [síntoma, solución (HTML)]
    $fallos = [
        ['La sesión no aparece en el catálogo', 'Mira el motivo en ' . $a('silo/avisos', 'Avisos') . '. Casi siempre es el nombre: falta el ID o la fecha, conserva el <code>_</code>, o la carpeta no está en la raíz de <code>J:\</code>.'],
        ['Está en el catálogo, pero sin fotos grandes', 'Falta el paso 6: <code>silo --web subir</code>.'],
        ['Faltan algunas fotos', 'Mira si están en una subcarpeta, o si son HEIC, DNG, RAF o PSD.'],
        ['«No está conectado J:»', 'El Maestro no está enchufado o Windows le ha dado otra letra. Cámbiasela a J: en Administración de discos.'],
        ['«No se han podido convertir»', 'Abre el original en <code>J:\</code>. Si no se abre, está dañado: vuelve a copiarlo del otro disco.'],
        ['«Se ha cortado la subida»', 'Repite <code>silo --web subir</code>. Lo ya subido no se repite.'],
        ['Al copiar: «cambió en el Maestro desde el último escaneo»', 'Ejecuta <code>silo</code> y después otra vez <code>silo --copiar</code>.'],
    ];
?>

<div class="fv sv ayuda">
<div class="sv-cab">
    <div class="fv-top">
        <nav class="fv-crumbs"><a class="miga" href="<?= site_url('silo') ?>">Silo</a><i class="bi bi-chevron-right"></i><a class="miga" href="<?= site_url('silo/ayuda') ?>">Ayuda</a><i class="bi bi-chevron-right"></i><span class="t1">Sesiones</span></nav>
    </div>
    <h1>Meter o cambiar una sesión</h1>
</div>

<div class="sy">
<nav class="sy-indice" aria-label="Apartados">
    <a class="ir" href="#guiado"><i class="bi bi-plus-circle"></i>Es nueva</a>
    <a class="ir" href="#pasos"><i class="bi bi-list-ol"></i>A mano</a>
    <a class="ir" href="#cambios"><i class="bi bi-pencil"></i>La he cambiado</a>
    <?php foreach ($casos as [$id, $titulo]): ?><a class="ir sub" href="#<?= $id ?>"><?= esc($titulo) ?></a><?php endforeach; ?>
    <a class="ir" href="#fallos"><i class="bi bi-life-preserver"></i>Algo no sale</a>
</nav>
<div class="sy-cuerpo ps">
    <section id="guiado">
        <h2>Es nueva</h2>
        <div class="ps-tres">
            <div class="sv-panel">
                <h2><i class="bi bi-folder2-open"></i>1. Déjala lista</h2>
                <p>En una carpeta del otro disco, <b>todo suelto, sin subcarpetas</b>.</p>
                <p><a href="#paso-preparar">Qué meter y qué no</a></p>
            </div>
            <div class="sv-panel">
                <h2><i class="bi bi-window"></i>2. Prepárala en la web</h2>
                <p>Te reserva el ID y monta el nombre de la carpeta.</p>
                <p><?= $a('silo/nueva', 'Abrir Nueva sesión') ?></p>
            </div>
            <div class="sv-panel destaca">
                <h2><i class="bi bi-terminal"></i>3. Pega el comando</h2>
                <p>Con el Maestro en <b>J:</b>, en PowerShell. Por ejemplo:</p>
                <?= $cmd('silo --nueva ' . $siguiente) ?>
            </div>
        </div>
        <p>Copia la carpeta al Maestro, compara cada fichero con el original, le pone el nombre y la mete en el catálogo. Al final pregunta si la sube a Hostinger y si hace las copias en los USB. Si se corta, repite el mismo comando.</p>
        <p>Sin número, <code>silo --nueva</code> enseña las que tengas preparadas. El original no se toca: bórralo tú cuando se cumpla <a href="#paso-limpiar">esto</a>.</p>
    </section>

    <section id="pasos">
        <details class="ps-plegable">
        <summary><div><h2>Lo mismo, a mano</h2><small>Los nueve pasos, por si el comando falla. Los pasos 6 a 9 valen también si le dijiste que no a sus preguntas.</small></div><i class="bi bi-chevron-down"></i></summary>
        <ol class="ps-pasos">
            <?php foreach ($pasos as $i => [$id, $titulo, $donde, $html, $bien]): ?>
                <li id="paso-<?= $id ?>">
                    <span class="ps-num" aria-hidden="true"><?= $i + 1 ?></span>
                    <div>
                        <div class="ps-paso-cab">
                            <h3><?= esc($titulo) ?></h3>
                            <span class="ps-donde"><i class="bi <?= $sitios[$donde][1] ?>"></i> <?= $sitios[$donde][0] ?></span>
                        </div>
                        <?= $html ?>
                        <div class="ps-bien"><i class="bi bi-check2-circle"></i><span><b>Está bien si</b> <?= $bien ?></span></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        </details>
    </section>

    <section id="cambios">
        <h2>Ya estaba y la he cambiado</h2>
        <p>Los cambios se hacen siempre en la carpeta de <code>J:\</code>, nunca en un USB ni en la web. Si la has retocado en otro disco, lleva primero el resultado a <code>J:\</code>. Después, según el cambio y en este orden:</p>
        <div class="ps-tabla ps-resumen" tabindex="0" role="region" aria-label="Qué ejecutar según el cambio">
            <table>
                <thead><tr><th>Qué has cambiado</th><th>1. Catálogo</th><th>2. Web</th><th>3. USB</th></tr></thead>
                <tbody>
                <?php foreach ($resumen as [$ancla, $que, , $web, $usb]): ?>
                    <tr>
                        <td><a href="#<?= $ancla ?>"><?= esc($que) ?></a></td>
                        <td><code>silo</code></td>
                        <td><?= $web === false ? 'No hace falta' : ($web === true ? '<code>silo --web subir</code>' : esc($web)) ?></td>
                        <td><code>silo <?= esc($usb) ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <label class="visually-hidden" for="ps-q">Buscar un caso</label>
        <div class="sy-buscar" style="margin-bottom: 12px"><i class="bi bi-search"></i>
        <input type="search" class="fv-input" id="ps-q" placeholder="Busca tu caso: retocar, renombrar, vídeo, borrar…" autocomplete="off"></div>
        <?php foreach ($casos as [$id, $titulo, $icono, $claves, $html]): ?>
            <details class="ps-caso" id="<?= $id ?>" data-claves="<?= esc($claves, 'attr') ?>">
                <summary><i class="bi <?= $icono ?>"></i> <?= esc($titulo) ?> <i class="bi bi-chevron-down"></i></summary>
                <div><?= $html ?></div>
            </details>
        <?php endforeach; ?>
        <p id="ps-vacio" hidden>Ningún caso coincide. Prueba con otra palabra.</p>
    </section>

    <section id="fallos">
        <h2>Algo no sale</h2>
        <div class="ps-tabla">
            <table>
                <thead><tr><th>Qué pasa</th><th>Qué hacer</th></tr></thead>
                <tbody>
                <?php foreach ($fallos as [$que, $sol]): ?>
                    <tr><td><?= esc($que) ?></td><td><?= $sol ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p>Para lo demás (USB nuevos, reparto, restaurar), la <?= $a('silo/ayuda', 'ayuda general de Silo') ?>.</p>
    </section>
</div>
</div>
</div>

<script>
(function () {
    // Un enlace a un caso lo abre, también al llegar con el ancla puesta.
    const casos = [...document.querySelectorAll('.ps-caso')], q = document.getElementById('ps-q');
    const normal = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const textos = new Map(casos.map(c => [c, normal(c.textContent + ' ' + c.dataset.claves)]));

    function filtrar() {
        const palabras = normal(q.value.trim()).split(/\s+/).filter(Boolean);
        let n = 0;
        casos.forEach(c => { c.hidden = !palabras.every(p => textos.get(c).includes(p)); if (!c.hidden) n++; });
        document.getElementById('ps-vacio').hidden = n > 0;
    }
    function abrir(hash) {
        const paso = /^#(pasos$|paso-)/.test(hash) && document.querySelector(hash);
        if (paso) { document.querySelector('.ps-plegable').open = true; paso.scrollIntoView(); return; }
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
