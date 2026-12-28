<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
    /*
     * Cómo se hace una placa, de principio a fin, también lo de fuera de
     * Trackbitos (laminador, máquina, lavado, curado). Se rellena poco a poco,
     * según el usuario va contando su proceso: lo contado va en `pasos`; lo
     * que falta, como pregunta en `falta`. Al contestarse una pregunta se
     * borra de `falta` y se escribe como paso. No inventar pasos: o los hace
     * la app, o los ha contado él, o salen de sus bitácoras (con $de).
     */
    $a = static fn (string $ruta, string $texto): string => '<a href="' . esc(site_url($ruta), 'attr') . '">' . esc($texto) . '</a>';
    // De qué bitácoras sale un paso.
    $de = static fn (int ...$placas): string => ' <span class="gp-de">' . implode(' ', array_map(
        static fn (int $n): string => '<a href="' . esc(site_url('piezas/placa/' . $n . '/bitacora/editar'), 'attr') . '" title="Apuntado en la placa #' . $n . '">#' . $n . '</a>',
        $placas
    )) . '</span>';

    $sitios = [
        'app'    => ['Trackbitos', 'bi-window'],
        'pc'     => ['Ordenador', 'bi-pc-display'],
        'taller' => ['Taller', 'bi-tools'],
    ];

    // [id, título, icono, dónde, pasos[] (HTML), falta[] (texto)]
    $fases = [
        ['elegir', 'Elegir qué piezas van', 'bi-grid-3x3-gap', 'app', [
            'En la ' . $a('piezas/galeria', 'Galería') . ' pulsa <b>Añadir a la placa</b> en cada pieza, o carga las de un ' . $a('piezas/pedidos', 'pedido') . '.',
            '<b>Crear placa</b>: queda en ' . $a('piezas/placas', 'Placas') . ' con su bitácora.',
            'Si vas a probar algo, escribe la pregunta en la bitácora antes de imprimir.',
        ], [
            '¿Cómo decides qué entra: pedidos, stock bajo, pruebas?',
        ]],
        ['stl', 'Sacar los STL', 'bi-file-earmark-arrow-down', 'pc', [
            'En la terminal, <code>stl p &lt;número de placa&gt;</code>.',
        ], [
            '¿Revisas algo de los STL antes de laminar?',
        ]],
        ['colocar', 'Colocar las piezas en Chitubox', 'bi-aspect-ratio', 'pc', [
            'Brazos, piernas y libros, en vertical: salen más limpios y nítidos.' . $de(15, 39, 40),
            'Las cabezas, no del todo verticales: se llenan de árboles a los dos lados.' . $de(9),
            'Las raquetas, con la parte ancha abajo.' . $de(40),
            'Las caras rectas, inclinadas; lo cuadrado, apoyado por una esquina.' . $de(61),
            'Deja aire entre piezas: lo que Chitubox marca en rojo está demasiado junto.' . $de(40),
            'No juntes mucha superficie a la misma altura: la succión arranca las piezas. Con la mitad de brazos y más separados salió todo.' . $de(49, 50),
            'Los bordes de la plataforma se pueden aprovechar.' . $de(21, 52),
        ], [
            '¿Por dónde empiezas a colocar y cómo repartes grandes y pequeñas?',
        ]],
        ['soportes', 'Poner los soportes y laminar', 'bi-layers', 'pc', [
            'Pon soportes en todos los voladizos y extremos: ahí es donde más piezas se han perdido.' . $de(15, 18, 61),
            'En dioramas y piezas grandes, mete alguno grueso; muchos pequeños solos fallan.' . $de(59),
            'Si va una pared fina de pie, dale algún soporte lateral.' . $de(18, 29),
            'Los árboles automáticos de Chitubox salen muy gordos: ajústalos o ponlos a mano.' . $de(13, 45),
            'Mira que no quede ninguna zona en gris: no se imprime. Repara la pieza y vuelve a analizarla.' . $de(13, 14),
        ], [
            '¿Qué medidas de soporte usas ahora (punta, grosor, altura sobre la base)?',
            '¿Qué más compruebas antes de laminar?',
        ]],
        ['receta', 'Resina y receta', 'bi-droplet-half', 'app', [
            'En la bitácora elige la resina: entra su exposición y sus tiempos de descanso. Se definen en ' . $a('piezas/resinas', 'Resinas') . '. Pon los mismos en el laminador.',
            'Pon el número de capas y la impresora: sale cuánto va a tardar.',
            'Si los soportes salen blandos o se sueltan, falta exposición.' . $de(18, 46, 54),
            'Si las piezas se rompen al quitar el soporte, sobra.' . $de(19),
            'Si no agarra a la plataforma, sube la base; si cuesta despegarla, bájala. Con 38 s costaba bastante.' . $de(53, 56),
        ], [
            '¿Cómo eliges la resina o la mezcla para cada placa?',
        ]],
        ['enviar', 'Guardar el fichero y enviar la placa', 'bi-send', 'app', [
            'En la placa, <b>Enviar</b>: elige OLD o NEW, y copia el nombre para ponérselo al fichero en Chitubox.',
            'Sube el fichero a Drive.',
            'Pega el enlace, ajusta a qué hora ponerla y envía el correo.',
        ], [
            '¿Quién recibe el correo y pone la máquina?',
            '¿El fichero va siempre en USB?',
        ]],
        ['resina', 'Preparar la resina', 'bi-eyedropper', 'taller', [
            'Si haces mezcla, pésala: a ojo ha salido mal. Con 66 g de elástica F80, los soportes aguantan y se quitan con la mano.' . $de(18, 35),
            'Fíltrala: una viruta en la cubeta dobla el film y tira toda la placa.' . $de(5, 8),
            'Calcula que gastarás alrededor de un tercio más de lo que dice el programa.' . $de(36),
            'Al rellenar una mezcla, repón también algo de elástica.' . $de(29),
        ], [
            '¿Los 66 g de F80 son por cada kilo de resina?',
            '¿Con qué filtras y cada cuánto?',
            '¿Agitas el bote o remueves la cubeta antes de empezar?',
        ]],
        ['maquina', 'Preparar la máquina e imprimir', 'bi-printer', 'taller', [
            'Comprueba que el calentamiento del tanque está encendido. En frío tarda en calentar.' . $de(13, 68),
            'Mira cómo están el film y la pantalla.' . $de(5, 15),
            'Si te has equivocado de fichero, puedes cancelar nada más arrancar.' . $de(9),
        ], [
            '¿En qué orden lo haces: plataforma, cubeta, resina, USB?',
            '¿Hasta dónde llenas la cubeta?',
            '¿Cada cuánto nivelas o cambias el film?',
            '¿Miras algo durante las primeras capas?',
        ]],
        ['lavar', 'Sacar la plataforma y lavar', 'bi-moisture', 'taller', [
            'Gira la plataforma para que escurra sobre el cubo. Si se queda 20 minutos escurriendo no pasa nada.' . $de(8, 15),
            'Doble barreño en la mesa: el pequeño, para quitar las piezas.' . $de(8),
        ], [
            '¿Con qué lavas, cuánto tiempo y en cuántos pasos?',
            '¿Lavas con las piezas pegadas a la plataforma o ya sueltas?',
            '¿Cómo las secas antes de curar?',
        ]],
        ['despegar', 'Despegar y quitar los soportes', 'bi-scissors', 'taller', [
            'Quita los soportes antes de curar: salen con la mano y es más cómodo.' . $de(24, 26),
            'En las piezas delicadas, quita los soportes sin despegarlos de su base, o ayúdate de agua caliente.' . $de(39, 47),
            'También puedes cortar por debajo con segueta. Con la placa entera ya curada va más rápido, aunque puede saltar algo.' . $de(39, 40),
        ], [
            '¿Cuál de las dos formas usas normalmente ahora, a mano o con segueta?',
            '¿Con qué despegas de la plataforma?',
        ]],
        ['curar', 'Curar', 'bi-brightness-high', 'taller', [
            'Unos 5 minutos.' . $de(17),
        ], [
            '¿Sigues con 5 minutos en la resina blanca?',
            '¿Les das la vuelta a mitad?',
            '¿Lijas o repasas algo después?',
        ]],
        ['recoger', 'Dejar la máquina lista', 'bi-stars', 'taller', [
            'Deja la máquina de curado para el principio de la siguiente sesión: cura los trapos de filtrar la resina.' . $de(14),
        ], [
            '¿Vacías la cubeta o dejas la resina dentro hasta la próxima?',
            '¿Cómo limpias la plataforma, y qué haces si ha quedado algo pegado al film?',
            '¿Qué haces con los soportes y con el líquido de lavar cuando está sucio?',
        ]],
        ['anotar', 'Anotar y dar de alta', 'bi-journal-check', 'app', [
            'En la bitácora: tiempo real, <b>copias</b> y <b>fallidas</b>, y el veredicto.',
            'Contesta las preguntas que dejaste y apunta en conclusiones lo aprendido.',
            '<b>Dar de alta en inventario</b>. Desde ahí sigue la ' . $a('piezas/ayuda/stock', 'guía para cuadrar el stock') . '.',
        ], [
            '¿En qué te fijas para decidir si salió bien, regular o hay que repetirla?',
        ]],
    ];
    $porContar = array_sum(array_map(static fn ($f) => count($f[5]), $fases));
?>

<div class="fv gp">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><a href="<?= site_url('piezas/ayuda') ?>">Ayuda</a><i class="bi bi-chevron-right"></i><span>Cómo se hace una placa</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/placas') ?>" class="fv-gbtn"><i class="bi bi-printer"></i> Placas</a>
            <a href="<?= site_url('piezas/resinas') ?>" class="fv-gbtn"><i class="bi bi-droplet-half"></i> Resinas</a>
        </div>
    </div>

    <div class="fv-hero">
        <h1>Cómo se hace una placa</h1>
        <div class="fv-meta">
            <span>De elegir las piezas a tenerlas en el inventario, dentro y fuera de Trackbitos. Los números #… son las placas donde lo apuntaste.</span>
            <?php if ($porContar): ?><span class="fv-dot"></span><span class="fv-estado e-warn"><?= $porContar ?> cosas por contar</span><?php endif; ?>
        </div>
    </div>

    <ol class="gp-fases">
        <?php foreach ($fases as $i => [$id, $titulo, $icono, $donde, $pasos, $falta]): ?>
            <li class="fv-panel gp-fase" id="<?= $id ?>">
                <h2><span class="fv-mono"><?= $i + 1 ?></span><i class="bi <?= $icono ?>"></i> <?= esc($titulo) ?>
                    <span class="gp-sitio s-<?= $donde ?>"><i class="bi <?= $sitios[$donde][1] ?>"></i> <?= esc($sitios[$donde][0]) ?></span></h2>
                <?php if ($pasos): ?>
                    <ul class="gp-pasos">
                        <?php foreach ($pasos as $paso): ?><li><?= $paso ?></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($falta): ?>
                    <div class="gp-falta">
                        <b>Por contar</b>
                        <ul><?php foreach ($falta as $f): ?><li><?= esc($f) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</div>

<style>
    .gp-fases { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; max-width: 820px; }
    .gp-fase { scroll-margin-top: 20px; }
    .gp-fase h2 { display: flex; align-items: center; gap: 10px; font-size: 17px; font-weight: 600; margin: 0 0 10px; }
    .gp-fase h2 .fv-mono { color: var(--fv-accent); font-size: 14px; }
    .gp-fase h2 > .bi { color: var(--fv-text-3); }
    .gp-sitio { margin-left: auto; flex: none; font-size: 12px; font-weight: 500; padding: 2px 9px; border-radius: 999px; border: 1px solid var(--fv-border-2); color: var(--c); }
    .s-app { --c: #ff8a5c; } .s-pc { --c: #6ea8fe; } .s-taller { --c: #3ddbb0; }
    .gp-de { white-space: nowrap; font-size: 12px; }
    .gp-pasos .gp-de a { color: var(--fv-text-3); text-decoration: none; }
    .gp-pasos .gp-de a:hover { color: var(--fv-accent); }
    .gp-pasos { margin: 0; padding-left: 20px; display: grid; gap: 6px; font-size: 14px; line-height: 1.5; }
    .gp-pasos a { color: var(--fv-accent); }
    .gp-falta { border: 1px dashed var(--fv-border-2); border-radius: 10px; padding: 10px 14px; font-size: 13px; color: var(--fv-text-2); }
    .gp-pasos + .gp-falta { margin-top: 12px; }
    .gp-falta b { color: var(--fv-text-3); font-weight: 600; }
    .gp-falta ul { margin: 4px 0 0; padding-left: 18px; display: grid; gap: 3px; }
</style>

<?= $this->endSection() ?>
