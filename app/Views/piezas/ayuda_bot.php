<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
    $a = static fn (string $ruta, string $texto): string => '<a href="' . esc(site_url($ruta), 'attr') . '">' . esc($texto) . '</a>';

    // id => [título, icono, para qué, al momento (sin IA), frases, respuesta de ejemplo, detalles]
    $peticiones = [
        'buscar' => ['Buscar una pieza', 'bi-search', 'Cuántas hay y en qué hueco están, con su foto.', false,
            ['Búscame la mochila', '¿Cuántos bolígrafos me quedan?', '¿Qué hay en el E1H2?', 'S-84916'],
            "🧩 <b>Mochila</b>\nAccesorios de ropa · S-84916\n📦 3 unidades en stock\n📍 Hueco <b>E1H2</b> (estuche E1, hueco H2)",
            [
                'Vale el nombre aproximado, un sinónimo, la referencia, un hueco o una categoría.',
                'Hasta 4 piezas, una ficha con foto de cada una. Si son más, una lista: concreta y te enseña la ficha.',
                'Si hay unidades en las cajas de impresas o de pedido, lo dice aparte.',
            ]],
        'imprimir' => ['Qué imprimir', 'bi-printer', 'Lo que falta para pedidos y mínimos, por orden de urgencia.', true,
            ['¿Qué imprimo hoy?', '¿Qué hay que imprimir?'],
            "🖨 <b>Para imprimir: 8 unidades</b>\n\n🔴 <b>Para pedidos</b>\n• <b>1 ×</b> Raqueta de pádel — pedido #29 ⭐\n\n🟡 <b>Bajo mínimo</b>\n• <b>7 ×</b> Mochila — 3 de 10",
            [
                'El stock se reparte primero a los pedidos abiertos; lo que sobra cuenta para el mínimo de cada pieza.',
                'Descuenta las placas de los últimos 14 días que aún no están dadas de alta.',
                'Los pedidos en texto libre solo los lista: para que cuenten, enlaza la pieza en ' . $a('piezas/pedidos', 'Pedidos') . '.',
                '🧪 es una versión sin validar: prueba una antes. 📌 es la nota del pedido.',
            ]],
        'huecos' => ['Huecos libres', 'bi-grid-3x3-gap', 'Los estuches que hay y dónde queda sitio.', true,
            ['Huecos libres', '¿Qué huecos libres hay?'],
            "📍 <b>4 huecos libres</b>\n\n🔴 <b>Estuche E1</b> · Pequeños Vertical\nCompleto (11 huecos)\n\n🟢 <b>Estuche E5</b> · XL\n4 de 10 libres: E5H3, E5H4, E5H5, E5H10",
            [
                'Libre es que no tiene ninguna pieza asignada. Si su pieza está a 0, el hueco sigue siendo suyo.',
            ]],
    ];

    $respuestas = [
        ['«sí»', 'Confirma el albarán y resta las piezas del stock. Avisa de lo que queda bajo mínimo.'],
        ['«los brazos son 4», «quita la 2», «añade una lupa»', 'Cambia la lista y te la vuelve a enseñar entera.'],
        ['«es para Pintura»', 'Pone o cambia quién se las lleva.'],
        ['«la 1 es del hueco»', 'Cambia de dónde sale.'],
        ['«no»', 'Descarta el borrador. El stock no se toca.'],
        ['«deshacer»', 'Después de confirmar: las piezas vuelven a su sitio y el albarán a borrador.'],
    ];

    $problemas = [
        ['Contesta «No he entendido la petición»', 'Dilo de otra forma. Si la frase era clara, repítela: también sale cuando falla la conexión con la IA.'],
        ['Contesta «Ha fallado algo por dentro»', 'Debajo viene el error exacto. Cópialo: con eso se localiza.'],
        ['No contesta nada', 'Mira en ' . $a('braintogram', 'Braintogram') . ' si ha llegado tu mensaje. Si no aparece, Telegram no está llegando a la web.'],
        ['Un «sí» no confirma', 'Un «sí» suelto solo vale justo después del albarán. Más tarde, responde citando el mensaje del albarán.'],
        ['El audio sale mal transcrito', 'El bot repite lo que ha entendido al principio de la respuesta. Los audios pueden durar hasta 5 minutos.'],
    ];
?>

<div class="fv ab">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><a href="<?= site_url('piezas/ayuda') ?>">Ayuda</a><i class="bi bi-chevron-right"></i><span>Bot de Telegram</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/salidas') ?>" class="fv-gbtn"><i class="bi bi-receipt"></i> Albaranes</a>
            <a href="<?= site_url('piezas/existencias') ?>" class="fv-gbtn"><i class="bi bi-boxes"></i> Stock</a>
        </div>
    </div>

    <div class="fv-hero">
        <h1>Piezas desde Telegram</h1>
        <div class="fv-meta"><span>Escríbele al bot o mándale un audio. Pulsa una frase para copiarla.</span></div>
    </div>

    <section class="fv-panel ab-salida" id="salida">
        <div class="fv-ph"><i class="bi bi-box-arrow-right t3"></i><h3>Alguien se lleva piezas</h3><span class="der ab-modo">Lo interpreta la IA</span></div>
        <div class="ab-dos">
            <div>
                <p class="ab-que">Dicta todas las piezas de una vez. El bot prepara un solo albarán en borrador y <b>no toca el stock hasta que dices «sí»</b>.</p>
                <div class="ab-frases">
                    <?php foreach (['Esther se lleva 3 brazos desnudos, un paño de cristo y un sombrero', 'Me llevo dos mochilas', 'Mando a pintura el torso XL'] as $f): ?>
                        <button type="button" class="ab-frase" data-copiar="<?= esc($f, 'attr') ?>" title="Copiar"><span><?= esc($f) ?></span><i class="bi bi-copy"></i></button>
                    <?php endforeach; ?>
                </div>
                <h4>Qué puedes contestarle</h4>
                <dl class="ab-resp">
                    <?php foreach ($respuestas as [$di, $hace]): ?>
                        <dt><?= esc($di) ?></dt><dd><?= esc($hace) ?></dd>
                    <?php endforeach; ?>
                </dl>
            </div>
            <div>
                <div class="ab-chat" aria-label="Ejemplo de conversación">
                    <div class="ab-yo">Esther se lleva 3 brazos desnudos, un paño de cristo y un sombrero</div>
                    <div class="ab-bot"><?= "📋 <b>Albarán #12</b> · Esther · 5 unidades\n\n1. <b>3 ×</b> Brazos normales desnudos — caja de impresas · quedarán 52\n2. <b>1 ×</b> Paño cristo — E2H8 · quedarán 4\n3. ❓ <b>1 ×</b> sombrero → ¿Sombrero pañuelo nazareno / Sombrero invierno?" ?></div>
                    <div class="ab-yo">El de nazareno</div>
                    <div class="ab-bot"><?= "📋 <b>Albarán #12</b> · Esther · 5 unidades\n…\n3. <b>1 ×</b> Sombrero pañuelo nazareno — caja de pedido · quedarán 0" ?></div>
                    <div class="ab-yo">Sí</div>
                    <div class="ab-bot"><?= "✅ <b>Albarán #12 confirmado</b>\nSalen 5 unidades · Esther.\n\n🟡 Paño cristo queda bajo mínimo: 4 de 5" ?></div>
                </div>
            </div>
        </div>
        <ul class="ab-notas">
            <li><b>De dónde salen:</b> primero de la caja de pedido, luego de la de impresas y por último del hueco. Si es otro sitio, dilo: «3 brazos del hueco».</li>
            <li><b>❓ es una duda:</b> hasta que la aclares o la quites, no se puede confirmar.</li>
            <li><b>Si salen más de las que constan,</b> avisa pero te deja confirmar, y la pieza queda en negativo.</li>
            <li><b>Es un albarán normal:</b> si lo dejas a medias, sigue en borrador en <?= $a('piezas/salidas', 'Albaranes') ?>.</li>
        </ul>
    </section>

    <div class="ab-rej">
        <?php foreach ($peticiones as $id => [$titulo, $icono, $que, $directo, $frases, $ejemplo, $detalles]): ?>
            <section class="fv-panel" id="<?= $id ?>">
                <div class="fv-ph"><i class="bi <?= $icono ?> t3"></i><h3><?= esc($titulo) ?></h3><span class="der ab-modo"><?= $directo ? 'Al momento, sin IA' : 'Lo interpreta la IA' ?></span></div>
                <p class="ab-que"><?= esc($que) ?></p>
                <div class="ab-frases">
                    <?php foreach ($frases as $f): ?>
                        <button type="button" class="ab-frase" data-copiar="<?= esc($f, 'attr') ?>" title="Copiar"><span><?= esc($f) ?></span><i class="bi bi-copy"></i></button>
                    <?php endforeach; ?>
                </div>
                <div class="ab-chat"><div class="ab-bot"><?= $ejemplo ?></div></div>
                <ul class="ab-notas">
                    <?php foreach ($detalles as $d): ?><li><?= $d ?></li><?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>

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
    .ab-rej { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 16px; align-items: start; }
    .ab-dos { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 28px; }
    .ab .fv-panel { scroll-margin-top: 80px; min-width: 0; }
    .ab-modo { color: var(--fv-text-3); font-size: 12px; }
    .ab-que { margin: 0 0 12px; font-size: 14px; color: var(--fv-text-2); }
    .ab-que b, .ab-notas b { color: var(--fv-text); font-weight: 500; }
    .ab h4 { margin: 20px 0 8px; font-size: 13px; font-weight: 600; color: var(--fv-text); }
    .ab-frases { display: grid; gap: 2px; margin: 0 -8px; }
    .ab .ab-frase { display: flex; align-items: center; gap: 10px; width: 100%; padding: 7px 8px; border: 0; border-radius: 6px; background: none; color: var(--fv-text); font-size: 14px; text-align: left; }
    .ab .ab-frase:hover, .ab .ab-frase:focus-visible { background: var(--fv-hover); }
    .ab-frase span { flex: 1; min-width: 0; }
    .ab-frase .bi { color: var(--fv-text-3); font-size: 13px; }
    .ab-frase.copiada .bi { color: var(--fv-ok); }
    .ab-chat { display: grid; gap: 8px; margin: 14px 0 0; padding: 12px; border-radius: 10px; background: var(--fv-inset); font-size: 13px; line-height: 1.5; }
    .ab-dos .ab-chat { margin-top: 0; }
    .ab-bot, .ab-yo { max-width: 92%; padding: 8px 11px; border-radius: 10px; overflow-wrap: anywhere; }
    .ab-bot { justify-self: start; white-space: pre-line; background: var(--fv-raised); color: var(--fv-text-2); }
    .ab-bot b { color: var(--fv-text); font-weight: 600; }
    .ab-yo { justify-self: end; border: 1px solid var(--fv-border-2); color: var(--fv-text); }
    .ab-notas { list-style: none; margin: 14px 0 0; padding: 12px 0 0; border-top: 1px solid var(--fv-border); display: grid; gap: 7px; font-size: 13px; color: var(--fv-text-2); }
    .ab-resp, .ab-prob { margin: 0; font-size: 13.5px; }
    .ab-resp dt, .ab-prob dt { color: var(--fv-text); font-weight: 500; }
    .ab-resp dd, .ab-prob dd { margin: 0 0 10px; color: var(--fv-text-2); }
    .ab-notas a, .ab-prob a { color: var(--fv-text); text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--fv-text-3); }
    @media (max-width: 900px) {
        .ab-rej, .ab-dos { grid-template-columns: minmax(0, 1fr); }
        .ab-dos { gap: 18px; }
    }
</style>
<script>
document.querySelectorAll('.ab-frase').forEach(function (b) {
    b.addEventListener('click', function () {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(b.dataset.copiar).then(function () {
            var i = b.querySelector('.bi');
            b.classList.add('copiada');
            i.className = 'bi bi-check-lg';
            setTimeout(function () { b.classList.remove('copiada'); i.className = 'bi bi-copy'; }, 1500);
        });
    });
});
</script>

<?= $this->endSection() ?>
