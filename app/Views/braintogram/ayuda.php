<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
    $css = static fn (string $f): string => base_url('assets/css/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/css/' . $f) ?: 1);
    $a   = static fn (string $ruta, string $texto): string => '<a href="' . esc(site_url($ruta), 'attr') . '">' . esc($texto) . '</a>';

    // id => [título, icono, cómo lo entiende, para qué, frases, conversación [quién, html], supuestos [si pasa esto, hace esto (html)]]
    $temas = [
        'compra' => ['Lista de la compra', 'bi-cart3', 'Lo interpreta la IA', 'Dicta lo que falta, quita algo, mira la lista o ponla a cero.',
            ['Me falta leche, huevos y pan', 'Apunta lejía del Lidl', 'Quita la leche de la compra', 'Lista de la compra', 'Limpia la lista', 'Borra la lista del Lidl'],
            [
                ['yo', 'Me falta leche y pilas'],
                ['bot', "🛒 <b>Ya tenías apuntado</b>\n<b>Mercadona</b>\n- Bacon\n\n➕ <b>Quieres añadir</b>\n<b>Mercadona</b>\n- Leche entera 1l\n- Pilas\n\n«sí» lo añade · «de cero» borra lo anterior y deja solo lo nuevo · «no» no toca nada"],
                ['yo', 'Sí'],
                ['bot', "✅ Apuntado: Leche entera 1l, Pilas.\n\n🛒 <b>Lista de la compra</b> (3)\n<b>Mercadona</b>\n- Bacon\n- Leche entera 1l\n- Pilas"],
            ],
            [
                ['La lista está vacía', 'Lo apunta directamente y te la enseña.'],
                ['Ya había cosas apuntadas', 'Te las enseña y espera: <b>«sí»</b> añade, <b>«de cero»</b> borra lo anterior de todos los súper y deja solo lo que acabas de dictar, <b>«no»</b> no toca nada.'],
                ['Acabas de apuntar algo', 'Durante 15 minutos, lo siguiente que dictes entra sin volver a preguntar.'],
                ['Dictas más sin haber contestado', 'No se pierde: lo junta con lo anterior y te vuelve a preguntar por todo.'],
                ['Contestas más tarde', 'Un «sí» suelto solo vale justo después de la pregunta. Durante una hora puedes responder citando su mensaje; después, díctalo otra vez.'],
                ['Está en el catálogo', 'Marca ese producto como que falta. Si encajan varios, elige tu favorito.'],
                ['No está en el catálogo', 'Lo apunta suelto, en el súper que digas. Si no dices ninguno, en el primero de tu lista de supermercados.'],
                ['Ya estaba apuntado', 'Te lo dice y no lo repite.'],
                ['Dices una cantidad', 'En los productos del catálogo no se guarda, y te avisa. En los sueltos va junto al nombre: «Servilletas (2 paquetes)».'],
                ['«Quita la leche de la compra»', 'La quita al momento, sin confirmar, y te enseña cómo queda. Si esperaba tu «sí», también la quita de lo dictado.'],
                ['Quitas algo que puede ser varias cosas', 'Te pregunta cuál. Si no está en la lista, te lo dice.'],
                ['«Limpia la lista» o «quita todo»', 'Te enseña lo que va a borrar, también lo ya marcado como comprado, y espera tu «sí». Si nombras un súper, solo ese.'],
                ['Un súper está oculto', 'El bot no lo ve ni lo toca. Se cambia en ' . $a('compras/supermercados/gestionar', 'Ordenar y ocultar') . '.'],
            ]],
        'tareas' => ['Tareas', 'bi-check2-square', 'Con «tarea» delante, al momento', 'Añade, mira, mueve, termina o borra tareas de tus niveles y de Hoy.',
            ['Tarea para hoy llamar al taller', 'Tarea nivel 3 ordenar el armario', 'Mis tareas', 'Tareas de hoy', 'Borra la tarea del taller'],
            [
                ['yo', 'Tarea para hoy llamar al taller'],
                ['bot', "✅ Tarea añadida\n\nLlamar al taller\n☀️ Hoy\n\n<i>[Hecha] [Quitar de hoy] [Mover] [Borrar]</i>"],
                ['yo', 'Tareas de hoy'],
                ['bot', "☀️ Hoy (2)\n\n1. ⭐ Enviar el pedido (+2)\n2. Llamar al taller\n\nPulsa un número para abrirla."],
            ],
            [
                ['No dices dónde va', 'Entra en el primer nivel. Va a Hoy solo si dices «para hoy».'],
                ['Pides «mis tareas»', 'Te deja elegir la lista con botones.'],
                ['Pulsas un número de la lista', 'Abre esa tarea con sus pasos y notas, y botones para terminarla, moverla o borrarla.'],
                ['Respondes a una tarea', '«hecha», «para hoy», «nivel 2» o «borra» se aplican a esa.'],
                ['Encajan varias', 'Te pregunta cuál con botones.'],
                ['Te equivocas', 'Al terminar o borrar sale un botón «Deshacer».'],
                ['Ves +1, +2…', 'Son los días que lleva en Hoy. No caduca.'],
                ['Llega la hora de un aviso', 'Te escribe con botones: hecha, para hoy, en 1 hora o mañana. El aviso se pone en ' . $a('tareas', 'Tareas') . '.'],
            ]],
        'notas' => ['Apuntar una nota o una idea', 'bi-sticky', 'Con «nota» o «idea» delante, al momento', 'Lo que se te ocurra, tal cual, sin categorías. Se guarda en Notas.',
            ['Idea: un diorama con la mochila y la lupa', 'Nota llamar al del taller', 'Mis notas', 'Busca nota taller'],
            [
                ['yo', 'Idea: un diorama con la mochila y la lupa'],
                ['bot', "📝 Nota #7 guardada.\n" . esc(site_url('notas/7')) . "\n\nResponde a este mensaje para añadir algo, «hecha» si ya está, «tarea» para convertirla en tarea o «borra» para archivarla."],
                ['yo', 'Con la luz desde abajo'],
                ['bot', '➕ Nota #7 ampliada.'],
            ],
            [
                ['Empiezas por «nota» o «idea»', 'Se guarda siempre, sin interpretar nada, aunque nombres piezas, comida o lleve un enlace.'],
                ['No lo dices', '«Se me ha ocurrido…» o «apunta que…» también valen: ahí decide la IA. Si quieres ir sobre seguro, empieza por «nota».'],
                ['El bot no sabe qué hacer con un mensaje', 'Lo guarda como nota y te lo dice. Las preguntas y los mensajes de una o dos palabras, no.'],
                ['Respondes a la nota o a la confirmación', 'Tu respuesta se añade a la nota. Si respondes «hecha», la da por hecha; si respondes «borra», la archiva (sigue en Archivadas, donde puedes recuperarla o borrarla del todo).'],
                ['Editas el mensaje en Telegram', 'La nota se corrige.'],
                ['Pulsas el enlace de la confirmación', 'Abre esa nota en la web, para editarla o pasarla a Journal.'],
                ['Pides «mis notas»', 'Te enseña las 10 últimas.'],
                ['Buscas una', '«Busca nota taller», «busca la nota del coche» o «mis notas sobre resina». Valen palabras sueltas y a medias, y mira también en las hechas y las archivadas. Si solo hay una, te la enseña entera y puedes responderle.'],
                ['Escribes #algo en la nota', 'Queda como etiqueta: en la web la pulsas y salen todas las que la llevan. Es opcional.'],
                ['Quieres convertirla en tarea', 'Respóndele «tarea», «tarea para hoy» o «tarea nivel 2». También en ' . $a('notas', 'Notas') . ', donde además puedes pasarla a Journal.'],
            ]],
        'salidas' => ['Alguien se lleva piezas', 'bi-box-arrow-right', 'Lo interpreta la IA', 'Prepara un albarán en borrador. El stock no se toca hasta que dices «sí».',
            ['Esther se lleva 3 brazos desnudos y un paño de cristo', 'Quita la lupa del albarán', 'Añade una lupa al albarán 12'],
            [
                ['yo', 'Esther se lleva 3 brazos desnudos y un paño de cristo'],
                ['bot', "📋 <b>Albarán #12</b> · Esther · 4 unidades\n\n1. <b>3 ×</b> Brazos normales desnudos — caja de pendientes · quedarán 52\n2. <b>1 ×</b> Paño cristo — E2H8 · quedarán 4"],
                ['yo', 'Los brazos son 4'],
                ['bot', "📋 <b>Albarán #12</b> · Esther · 5 unidades\n…"],
                ['yo', 'Sí'],
                ['bot', "✅ <b>Albarán #12 confirmado</b>\nSalen 5 unidades · Esther."],
            ],
            [
                ['«sí»', 'Confirma y resta las piezas del stock.'],
                ['«no»', 'Descarta el borrador. El stock no se toca.'],
                ['«deshacer»', 'Después de confirmar: las piezas vuelven a su sitio y el albarán, a borrador.'],
                ['Quieres cambiar algo', '«los brazos son 4», «quita la 2», «añade una lupa», «es para Pintura», «la 1 es del hueco». Te lo enseña otra vez entero.'],
                ['Sale una línea con ❓', 'No sabe qué pieza es. Acláralo o quítala: hasta entonces no se puede confirmar.'],
                ['Contestas más tarde', 'Cita el mensaje del albarán, o di «… del albarán» (el último que te enseñó, hasta un día después) o «… del albarán 12».'],
                ['Dices solo «quita la lupa»', 'Justo después de un albarán, va al albarán. El resto del tiempo, a la compra. Si dices «de la compra» o «del albarán», no hay confusión.'],
                ['El albarán ya está confirmado', 'No se puede cambiar: responde antes «deshacer».'],
                ['Salen más de las que constan', 'Avisa, pero te deja confirmar y la pieza queda en negativo.'],
                ['Lo dejas a medias', 'Sigue en borrador en ' . $a('piezas/salidas', 'Albaranes') . '.'],
                ['Más detalle', $a('piezas/ayuda/bot#salida', 'Ayuda del bot en Piezas') . '.'],
            ]],
        'pedidos' => ['Apuntar un pedido de piezas', 'bi-bag-plus', 'Lo interpreta la IA', 'Dicta para quién es y qué lleva. Se crea al momento, en Nuevos, y no toca el stock.',
            ['Pedido para Marta: 3 brazos desnudos y un casco vikingo', 'Pedido urgente para el viernes, 20 mochilas', 'Añade una lupa al pedido 12', 'Quita la lupa del pedido de Marta'],
            [
                ['yo', 'Pedido para Marta: 3 brazos desnudos, un casco vikingo y un sombrero'],
                ['bot', "🧾 <b>Pedido #45 apuntado</b> · Marta · 5 unidades\n\n1. <b>3 ×</b> Brazos normales desnudos · hay 55\n2. ✏️ <b>1 ×</b> Casco vikingo\n3. ❓ <b>1 ×</b> Sombrero → ¿Sombrero pañuelo nazareno / Sombrero invierno?"],
                ['yo', 'La 3 es la de invierno, y es para el viernes'],
                ['bot', "🧾 <b>Pedido #45 cambiado</b> · Marta · 5 unidades\n📅 Entrega en 4 días\n…"],
            ],
            [
                ['Sale una línea con ✏️', 'Esa pieza no está en el catálogo. Queda apuntada como texto y en la web puedes crearla desde la línea.'],
                ['Sale una línea con ❓', 'Encaja con varias. Dile cuál es, o elígela en la web cuando quieras: el pedido ya está guardado.'],
                ['Quieres cambiar algo', 'Justo después, o citando el mensaje: «la 1 son 4», «quita la 2», «añade una lupa», «es para Ana», «para el viernes», «es urgente».'],
                ['Pides un cambio en una pieza', '«2 capas, pero más largas»: lo apunta como nota de esa línea.'],
                ['Te acuerdas más tarde', '«Añade una lupa al pedido 12» o «… al pedido de Marta». Sin decir cuál, es el último que te enseñó (hasta un día después).'],
                ['«borra»', 'Justo después de crearlo, lo quita. Más tarde, «borra el pedido 12»: solo si lo dictaste en el último día y está sin empezar.'],
                ['Editas el mensaje', 'No cambia el pedido ni crea otro.'],
                ['Quieres verlo', 'En ' . $a('piezas/pedidos', 'Pedidos') . ', en la columna Nuevos.'],
            ]],
        'piezas' => ['Consultar piezas', 'bi-puzzle', 'Buscar usa la IA; lo demás, al momento', 'Cuántas hay, dónde están, qué imprimir y qué huecos quedan.',
            ['Busca la mochila', '¿Qué hay en el E1H2?', '¿Qué imprimo hoy?', 'Huecos libres'],
            [
                ['yo', 'Busca la mochila'],
                ['bot', "🧩 <b>Mochila</b>\nAccesorios de ropa · S-84916\n📦 3 unidades en stock\n📍 Hueco <b>E1H2</b> (estuche E1, hueco H2)"],
            ],
            [
                ['No sabes el nombre exacto', 'Vale uno aproximado, un sinónimo, la referencia, un hueco o una categoría.'],
                ['Encuentra hasta 4 piezas', 'Una ficha con foto de cada una. Si son más, te da una lista.'],
                ['«¿Qué imprimo?»', 'Lo que falta para pedidos y mínimos, por orden de urgencia.'],
                ['«Huecos libres»', 'Los huecos de los estuches sin ninguna pieza asignada.'],
                ['Más detalle', $a('piezas/ayuda/bot#buscar', 'Buscar') . ' · ' . $a('piezas/ayuda/bot#imprimir', 'Qué imprimir') . ' · ' . $a('piezas/ayuda/bot#huecos', 'Huecos libres') . '.'],
            ]],
        'calendario' => ['Calendario', 'bi-calendar3', 'Lo interpreta la IA', 'Consulta, crea, mueve y borra eventos de Google Calendar.',
            ['¿Qué tengo mañana?', 'Dentista el jueves a las 10', 'Mueve el dentista al viernes a las 12', 'Borra el dentista'],
            [
                ['yo', 'Dentista el jueves a las 10'],
                ['bot', "✅ Evento creado: Dentista\n📅 07/01/2027 a las 10:00 (60 min)\n⚠️ Ya tenías: Reunión a esa hora"],
            ],
            [
                ['No dices la hora', 'Lo pone a las 09:00.'],
                ['No dices cuánto dura', 'Una hora.'],
                ['Ya tenías algo a esa hora', 'Lo crea igual y te avisa.'],
                ['Mueves un evento sin decir la hora', 'Mantiene la hora y la duración que tenía.'],
                ['Mueves o borras escribiendo', 'Lo hace al momento, sin preguntar.'],
                ['Mueves o borras por audio', 'Te enseña qué ha entendido. Responde <b>«sí» citando ese mensaje</b>, el mismo día. Si no contestas, no hace nada.'],
                ['Encajan varios eventos', 'No toca ninguno y te los enumera. Repítelo con más detalle.'],
                ['No lo encuentra', 'Busca por palabras del título, desde ayer hasta dentro de 180 días.'],
                ['Se acerca un evento', 'Te avisa él solo en la media hora anterior. Los de todo el día no avisan.'],
            ]],
        'recordatorios' => ['Recordatorios', 'bi-bell', 'Lo interpreta la IA', 'Consulta los avisos de Trackbitos: ITV, DNI, revisiones, coche, lentillas…',
            ['¿Qué recordatorios tengo?', '¿Cuándo caduca el DNI?'],
            [
                ['yo', '¿Cuándo caduca el DNI?'],
                ['bot', "📋 Recordatorios:\n- DNI (Documentación) — Quedan 4m"],
            ],
            [
                ['Preguntas por uno', 'Busca en el título y en la categoría.'],
                ['Quieres crear, cambiar o renovar uno', 'Desde el bot no se puede. Se hace en ' . $a('recordatorios', 'Recordatorios') . '.'],
                ['Lo confundes con el calendario', 'Son cosas distintas: las citas con hora van al calendario; los trámites y revisiones, aquí.'],
                ['Hay alguno para hoy o esta semana', 'Te manda él solo un resumen diario, con los que tienen activado el aviso.'],
            ]],
        'enlaces' => ['Guardar un enlace', 'bi-link-45deg', 'La IA le pone título', 'Pega o comparte un enlace: lo lee, le pone título, categorías y etiquetas, y lo guarda en Enlaces.',
            [],
            [
                ['yo', 'https://ejemplo.com/lamparas para el salón'],
                ['bot', "🔗 «Lámparas de papel hechas a mano»\n   https://ejemplo.com/lamparas\n   📂 Decoración\n   🏷 lámparas, papel\n\nResponde a este mensaje para añadir una nota."],
            ],
            [
                ['Escribes algo junto al enlace', 'Se guarda como nota, y la IA la tiene en cuenta.'],
                ['Respondes al enlace o a la confirmación', 'Tu respuesta se añade como nota. Si el título de la IA estaba sin confirmar, lo rehace con esa pista.'],
                ['Ya lo tenías', 'Te lo dice y no lo duplica.'],
                ['Mandas varios a la vez', 'Los guarda todos. Prepara 5 al momento y el resto en la próxima tanda.'],
                ['La IA no le pone título', 'Se guarda igual y se lo pone más tarde.'],
                ['El enlace es directo a una imagen', 'Va a Inspiración, no a Enlaces.'],
                ['Quieres revisar lo que ha puesto', 'En ' . $a('enlaces/revision/filas', 'Enlaces › Revisión') . '.'],
            ]],
        'fotos' => ['Guardar una foto', 'bi-image', 'La clasifica la IA', 'Manda una imagen: la guarda en Inspiración con título, categorías y etiquetas.',
            [],
            [
                ['yo', '🖼 <i>foto</i>'],
                ['bot', "🖼 «Estantería de madera con plantas»\n   📂 Decoración\n   🏷 madera, plantas\n\nResponde a este mensaje para decirme para qué la quieres."],
            ],
            [
                ['Escribes un pie de foto', 'Se guarda como nota. Si lleva un enlace, queda como fuente de la foto y además entra en Enlaces.'],
                ['Respondes a la foto o a la confirmación', 'Tu respuesta se añade como nota.'],
                ['Mandas un álbum', 'Guarda todas y contesta una sola vez. El pie vale para todas.'],
                ['Ya la tenías', 'Te lo dice y no la duplica.'],
                ['La mandas como archivo', 'También vale, y conserva la calidad. Máximo 20 MB.'],
                ['Cambias el pie después de enviarla', 'No se guarda. Responde a la foto con la nota.'],
                ['Quieres verlas', 'En ' . $a('inspiracion', 'Inspiración') . '.'],
            ]],
        'audio' => ['Hablarle por audio', 'bi-mic', 'Vale para todo lo que se escribe', 'Mantén pulsado el micrófono de Telegram y díselo igual que lo escribirías.',
            [],
            [
                ['yo', '🎤 <i>audio</i>'],
                ['bot', "🎤 «me falta pan y leche»\n\n✅ Apuntado: …"],
            ],
            [
                ['Quieres saber qué ha entendido', 'La respuesta empieza siempre con lo que ha oído.'],
                ['Ha entendido mal una cosa de la compra', '«Quita… de la compra» y sigue: no hace falta repetirlo todo.'],
                ['Contestas «sí» por audio', 'Vale igual que escrito.'],
                ['Respondes con un audio a un enlace o una foto', 'Se guarda como nota, ya pasado a texto.'],
                ['Dura más de 5 minutos', 'No lo admite.'],
            ]],
    ];

    $comandos = [
        ['/hoy', 'Lo que tienes hoy en el calendario y tus tareas de hoy'],
        ['/tareas', 'Tus tareas: eliges Hoy o un nivel con un botón'],
        ['/compra', 'La lista de la compra'],
        ['/notas', 'Las 10 últimas notas. Con algo detrás, busca: «/notas taller»'],
        ['/imprimir', 'Qué piezas imprimir'],
        ['/huecos', 'Huecos libres en los estuches'],
        ['/recordatorios', 'Todos los recordatorios'],
        ['/ayuda', 'La chuleta con todas las frases. También vale escribir «ayuda»'],
    ];

    $problemas = [
        ['Contesta «No he entendido la petición»', 'Dilo de otra forma. Si la frase era clara, repítela: también sale cuando falla la conexión con la IA.'],
        ['Contesta «Ha fallado algo por dentro»', 'Debajo viene el error exacto. Cópialo: con eso se localiza.'],
        ['Contesta «No he podido…»', 'Suele ser la IA, que no ha respondido. No se ha cambiado nada: repítelo.'],
        ['No contesta nada', 'Mira en ' . $a('braintogram', 'Braintogram') . ' si ha llegado tu mensaje. Si no aparece, Telegram no está llegando a la web. Si aparece cortado, el chat no está autorizado o has pasado el límite.'],
        ['Has mandado muchos mensajes seguidos', 'Admite 20 por minuto, y 120 fotos. Los que se pasan se ignoran sin avisar.'],
        ['Un «sí» no hace nada', 'Ha pasado otro mensaje por medio. Responde citando el mensaje al que contestas.'],
        ['Editas un mensaje ya enviado', 'El bot lo vuelve a atender como si fuera nuevo, salvo los que llevan enlace o foto. Si era una nota, la corrige. Es mejor escribir otro.'],
        ['No sale el botón Menú', 'Hay que registrarlo una vez en el servidor con <code>php spark braintogram:menu</code>. Después, cierra y abre el chat.'],
    ];
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $css('ficha-variante.css') ?>">

<div class="fv ab">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('braintogram') ?>">Braintogram</a><i class="bi bi-chevron-right"></i><span>Ayuda</span></nav>
    </div>

    <div class="fv-hero">
        <h1>Qué puedes pedirle al bot</h1>
        <div class="fv-meta"><span>Escríbele o mándale un audio. Pulsa una frase para copiarla.</span></div>
    </div>

    <nav class="ab-indice" aria-label="Temas">
        <?php foreach ($temas as $id => $t): ?><a href="#<?= $id ?>"><i class="bi <?= $t[1] ?>"></i><?= esc($t[0]) ?></a><?php endforeach; ?>
        <a href="#menu"><i class="bi bi-list"></i>Botón Menú</a>
        <a href="#problemas"><i class="bi bi-wrench-adjustable"></i>Si algo no va</a>
    </nav>

    <?php foreach ($temas as $id => [$titulo, $icono, $modo, $que, $frases, $chat, $supuestos]): ?>
        <section class="fv-panel" id="<?= $id ?>">
            <div class="fv-ph"><i class="bi <?= $icono ?> t3"></i><h3><?= esc($titulo) ?></h3><span class="der ab-modo"><?= esc($modo) ?></span></div>
            <div class="ab-dos">
                <div>
                    <p class="ab-que"><?= esc($que) ?></p>
                    <?php if ($frases): ?>
                        <div class="ab-frases">
                            <?php foreach ($frases as $f): ?>
                                <button type="button" class="ab-frase" data-copiar="<?= esc($f, 'attr') ?>" title="Copiar"><span><?= esc($f) ?></span><i class="bi bi-copy"></i></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="ab-chat ab-chat-sep" aria-label="Ejemplo de conversación">
                        <?php foreach ($chat as [$quien, $html]): ?><div class="ab-<?= $quien ?>"><?= $html ?></div><?php endforeach; ?>
                    </div>
                </div>
                <dl class="ab-resp">
                    <?php foreach ($supuestos as [$pasa, $hace]): ?>
                        <dt><?= esc($pasa) ?></dt><dd><?= $hace ?></dd>
                    <?php endforeach; ?>
                </dl>
            </div>
        </section>
    <?php endforeach; ?>

    <div class="ab-rej ab-rej-fin">
        <section class="fv-panel" id="menu">
            <div class="fv-ph"><i class="bi bi-list t3"></i><h3>Botón Menú</h3><span class="der ab-modo">Al momento, sin IA</span></div>
            <p class="ab-que">Está junto a la caja de texto de Telegram. Al tocar un comando se envía solo.</p>
            <dl class="ab-resp">
                <?php foreach ($comandos as [$c, $que]): ?>
                    <dt><?= esc($c) ?></dt><dd><?= esc($que) ?>.</dd>
                <?php endforeach; ?>
            </dl>
            <p class="ab-que">Usarlo no hace perder un «sí» que tengas pendiente.</p>
        </section>

        <section class="fv-panel" id="problemas">
            <div class="fv-ph"><i class="bi bi-wrench-adjustable t3"></i><h3>Si algo no va</h3></div>
            <dl class="ab-prob">
                <?php foreach ($problemas as [$pasa, $haz]): ?>
                    <dt><?= esc($pasa) ?></dt><dd><?= $haz ?></dd>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>
</div>

<style>
    .ab-indice { display: flex; flex-wrap: wrap; gap: 8px; }
    .ab-indice a { display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border: 1px solid var(--fv-border); border-radius: 8px; color: var(--fv-text-2); font-size: 13px; text-decoration: none; }
    .ab-indice a:hover, .ab-indice a:focus-visible { background: var(--fv-hover); color: var(--fv-text); }
    .ab-indice .bi { color: var(--fv-text-3); }
    .ab-dos .ab-chat.ab-chat-sep { margin-top: 14px; }
    .ab-rej.ab-rej-fin { margin-top: 0; }
    .ab-resp dd b { color: var(--fv-text); font-weight: 500; }
    .ab-resp a { color: var(--fv-text); text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--fv-text-3); }
</style>
<?= $this->include('layouts/_ayuda_bot') ?>
<?= $this->endSection() ?>
