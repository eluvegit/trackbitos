<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-unidades.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Unidades: los discos de Silo por nivel, lo que ocupan y si su copia está al
 * día. Pulsar una tarjeta abre su edición; «N carpetas» entra en ella.
 *
 * @var array $porNivel          nivel => unidades
 * @var array $piezasPorUnidad   @var array $usadoPorUnidad   @var array $excedePorUnidad
 * @var array $tareasPorUnidad   último escaneo pedido (Maestros)
 * @var array $copiaPorUnidad    SiloCopiaService::pendiente() (USB y espejos)
 * @var array $pendientePorCopia nivel => lo que no cabe en ninguna unidad
 * @var array $bucketsPorUnidad  años o categorías de cada una, en texto
 */
$niveles = [
    1 => ['Maestro', 'El original. Es el único que se escanea.'],
    2 => ['Copia por año', 'Cada USB guarda unos años seguidos.'],
    3 => ['Copia por temática', 'Cada disco guarda una o varias categorías enteras.'],
];

// Lo que hay que hacer con un comando, reunido arriba.
$porCopiar = $sinDisco = [];
foreach ($porNivel as $lista) {
    foreach ($lista as $u) {
        $copia = $copiaPorUnidad[$u['id']] ?? null;
        if ($copia === null) { continue; }
        if (($u['vinculada_en'] ?? null) === null) {
            $sinDisco[] = silo_unidad_nombre($u);
        } elseif (! $copia['al_dia']) {
            $porCopiar[] = silo_unidad_nombre($u);
        }
    }
}
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas(['Unidades']) ?>
            <div class="fv-acciones">
                <a class="fv-gbtn" href="<?= site_url('silo/mi-pc') ?>"><i class="bi bi-pc-display"></i>Mi PC</a>
                <a class="fv-gbtn" href="<?= site_url('silo/ayuda') ?>#como-recalcular"><i class="bi bi-question-circle"></i>Ayuda</a>
            </div>
        </div>
        <div class="sv-titular">
            <h1>Unidades</h1>
            <form method="post" action="<?= site_url('silo/unidades/nivel2/recalcular') ?>" onsubmit="return confirm('Vuelve a decidir qué carpetas van a cada USB, entre los que ya están dados de alta. No crea ni borra unidades: lo que no quepa queda pendiente. ¿Seguir?')">
                <?= csrf_field() ?>
                <button type="submit" class="fv-btn"><i class="bi bi-arrow-repeat"></i>Recalcular reparto</button>
            </form>
        </div>
    </div>

    <?php foreach (['success' => 'ok', 'error' => 'err'] as $clave => $clase): ?>
        <?php if (session($clave)): ?><div class="fv-flash fv-flash-<?= $clase ?>" role="status"><?= esc(session($clave)) ?></div><?php endif; ?>
    <?php endforeach; ?>

    <?php if ($porCopiar || $sinDisco): ?>
        <div class="su-hacer">
            <?php foreach ([[$porCopiar, 'por poner al día', 'silo --copiar'], [$sinDisco, 'sin disco vinculado, fuera del reparto', 'silo --alta']] as [$cuales, $texto, $comando]): ?>
                <?php if (! $cuales) { continue; } ?>
                <div class="sv-panel destaca">
                    <p><b><?= count($cuales) ?> <?= $texto ?></b><br><span class="t2"><?= esc(implode(', ', $cuales)) ?></span></p>
                    <div class="sv-comando"><code><?= $comando ?></code><button type="button" class="fv-btn fv-btn-pri" data-copiar="<?= $comando ?>">Copiar</button></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php foreach ($niveles as $nivel => [$titulo, $nota]): ?>
        <section class="su-nivel">
            <header>
                <h2><?= $titulo ?> <span><?= count($porNivel[$nivel]) ?></span></h2>
                <p><?= $nota ?></p>
                <?php if ($nivel === 2 && count($porNivel[2]) > 1): ?>
                    <div class="sp-seg" role="group" aria-label="Orden de los USB">
                        <button type="button" data-orden="alta" class="on" aria-pressed="true">Por alta</button>
                        <button type="button" data-orden="cronologico" aria-pressed="false">Por años</button>
                    </div>
                <?php endif; ?>
            </header>

            <div class="su-rejilla" data-fila-nivel="<?= $nivel ?>">
                <?php foreach ($porNivel[$nivel] as $u): ?>
                    <?php
                    $id     = (int) $u['id'];
                    $nombre = silo_unidad_nombre($u);
                    $cap    = $u['capacidad_bytes'] !== null ? (int) $u['capacidad_bytes'] : null;
                    $form   = silo_capacidad_formulario($cap);
                    $usado  = (int) ($usadoPorUnidad[$id] ?? 0);
                    $excede = $excedePorUnidad[$id] ?? false;
                    $n      = (int) ($piezasPorUnidad[$id] ?? 0);
                    $guarda = $nivel !== 1 ? (($bucketsPorUnidad[$id] ?? '') ?: (string) ($u['agrupador'] ?? '')) : '';
                    [$estado, $color, $explica] = silo_unidad_estado($u, $copiaPorUnidad[$id] ?? null, $tareasPorUnidad[$id] ?? null, $n);

                    // Primer año que guarda, para ordenar: «sin fecha» va
                    // primero, como en el reparto; las vacías, al final.
                    $primero = str_contains($guarda, 'sin_fecha') ? '0' : (preg_match('/\d{4}/', $guarda, $m) ? $m[0] : '');
                    ?>
                    <article class="sv-panel su-unidad" data-unidad data-id="<?= $id ?>" data-nivel="<?= $nivel ?>" data-numero="<?= (int) $u['numero'] ?>" data-nombre="<?= esc($nombre, 'attr') ?>"
                             data-primer-anio="<?= $primero ?>" data-etiqueta="<?= esc($u['etiqueta'] ?? '', 'attr') ?>" data-tipo-fisico="<?= esc($u['tipo_fisico'] ?? '', 'attr') ?>"
                             data-identificacion="<?= esc($u['identificacion_fisica'] ?? '', 'attr') ?>" data-medida="<?= ($u['vinculada_en'] ?? null) !== null ? '1' : '' ?>"
                             data-agrupador="<?= esc($u['agrupador'] ?? '', 'attr') ?>" data-espejo-de="<?= (int) ($u['espejo_de'] ?? 0) ?: '' ?>"
                             data-capacidad="<?= esc($form['valor'], 'attr') ?>" data-capacidad-unidad="<?= esc($form['unidad'], 'attr') ?>" data-piezas="<?= $n ?>">
                        <div class="su-cab">
                            <span class="su-dibujo"><?= silo_icono_unidad($u['tipo_fisico'] ?? null) ?></span>
                            <div>
                                <button type="button" class="su-nombre" title="Editar"><?= esc($nombre) ?></button>
                                <span class="fv-estado <?= $color ?>" title="<?= esc($explica, 'attr') ?>"><?= esc($estado) ?></span>
                            </div>
                            <i class="bi bi-pencil"></i>
                        </div>
                        <?php if ($guarda !== '' || $u['espejo_de'] !== null): ?>
                            <p class="su-guarda"><?= esc($u['espejo_de'] !== null ? 'Espejo del Maestro' : str_replace('sin_fecha', 'sin fecha', $guarda)) ?></p>
                        <?php endif; ?>
                        <?= view('silo/_uso', ['usado' => $u['espejo_de'] !== null ? null : $usado, 'cap' => $cap, 'excede' => $excede], ['saveData' => false]) ?>
                        <?php if ($n): ?><a class="su-dentro" href="<?= site_url('silo/unidades/' . $id) ?>"><?= $n ?> <?= $n === 1 ? 'carpeta' : 'carpetas' ?><i class="bi bi-arrow-right"></i></a><?php endif; ?>
                    </article>
                <?php endforeach; ?>

                <?php $pend = $pendientePorCopia[$nivel] ?? null; ?>
                <?php if ($pend && $pend['bytes'] > 0): ?>
                    <div class="sv-panel su-pendiente" data-fija>
                        <b><?= esc(silo_tamano_corto($pend['bytes'])) ?></b>
                        <strong>Pendiente de almacenar</strong>
                        <p><?= (int) $pend['piezas'] ?> <?= (int) $pend['piezas'] === 1 ? 'carpeta no cabe' : 'carpetas no caben' ?> en ningún disco. Añade uno y pulsa «Recalcular reparto».</p>
                    </div>
                <?php endif; ?>

                <?php if ($nivel === 1): ?>
                    <button type="button" class="su-anadir" data-fija id="su-alta"><i class="bi bi-plus-lg"></i><b>Añadir Maestro</b></button>
                <?php else: ?>
                    <button type="button" class="su-anadir" data-fija data-copiar="silo --alta"><i class="bi bi-usb-drive"></i><b>Añadir USB</b><span>Conéctalo y ejecuta <code>silo --alta</code></span><em>Copiar comando</em></button>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<dialog class="su-dialogo" id="su-dialogo" aria-labelledby="su-titulo">
    <form method="post" id="su-form" class="fv sv">
        <?= csrf_field() ?>
        <input type="hidden" name="nivel">
        <header><h2 id="su-titulo" tabindex="-1" autofocus></h2><button type="button" class="fv-gbtn" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></header>

        <label>Etiqueta<input class="fv-input" name="etiqueta" placeholder="La de su pegatina: A64-1" autocomplete="off"></label>

        <fieldset class="su-tipos">
            <legend>Qué es</legend>
            <?php foreach (['usb' => 'USB', 'hdd_interno' => 'Disco interno', 'hdd_externo' => 'Disco externo'] as $valor => $texto): ?>
                <input type="radio" class="btn-check" name="tipo_fisico" id="su-t-<?= $valor ?>" value="<?= $valor ?>">
                <label class="sv-chip" for="su-t-<?= $valor ?>"><?= silo_icono_unidad($valor, 28) ?><?= $texto ?></label>
            <?php endforeach; ?>
        </fieldset>

        <div class="su-dos">
            <label>Capacidad
                <span class="su-cap"><input class="fv-input" type="number" name="capacidad_valor" min="0.001" step="any" aria-label="Capacidad"><select class="fv-input" name="capacidad_unidad" aria-label="GB o TB"><option value="gb">GB</option><option value="tb">TB</option></select></span>
                <small data-si="medida">Medida en el propio disco: no se cambia a mano.</small>
            </label>
            <label data-si="copia"><span id="su-agr"></span><input class="fv-input" name="agrupador" autocomplete="off"></label>
            <label data-si="maestro">Espejo de
                <select class="fv-input" name="espejo_de">
                    <option value="">Ninguno: es un Maestro</option>
                    <?php foreach ($porNivel[1] as $m): ?><?php if ($m['espejo_de'] === null): ?><option value="<?= (int) $m['id'] ?>"><?= esc(silo_unidad_nombre($m)) ?></option><?php endif; ?><?php endforeach; ?>
                </select>
            </label>
        </div>

        <label data-si="edicion">Cómo reconocerlo<textarea class="fv-input" name="identificacion_fisica" rows="2" placeholder="Color, marca, dónde lo guardas, nº de serie"></textarea></label>

        <footer>
            <button type="submit" class="fv-btn fv-btn-pri">Guardar</button>
            <button type="submit" class="fv-btn" data-si="escaneable" form="su-escanear"><i class="bi bi-arrow-repeat"></i>Pedir escaneo</button>
            <a class="fv-gbtn" data-si="edicion" id="su-control" title="El fichero que identifica este disco"><i class="bi bi-file-earmark-code"></i>.silo_unit.json</a>
            <button type="submit" class="fv-gbtn peligro" data-si="edicion" form="su-borrar"><i class="bi bi-trash"></i>Borrar</button>
        </footer>
    </form>
    <form method="post" id="su-escanear"><?= csrf_field() ?></form>
    <form method="post" id="su-borrar"><?= csrf_field() ?></form>
</dialog>

<script>
(function () {
    const $ = id => document.getElementById(id), base = <?= json_encode(site_url('silo/unidades') . '/', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;
    const dialogo = $('su-dialogo'), f = $('su-form'), c = f.elements;
    let piezas = 0, nombre = '';

    // d = data-* de la tarjeta; sin él, alta de un Maestro.
    function abrir(d) {
        f.reset();
        const nivel = d ? +d.nivel : 1, medida = !!(d && d.medida);
        const ver = { copia: nivel !== 1, maestro: !!d && nivel === 1, edicion: !!d, escaneable: !!d && nivel === 1 && !d.espejoDe, medida };
        dialogo.querySelectorAll('[data-si]').forEach(e => { e.hidden = !ver[e.dataset.si]; });
        nombre = d ? d.nombre : '';
        piezas = d ? +d.piezas : 0;
        $('su-titulo').textContent = nombre || 'Añadir Maestro';
        $('su-agr').textContent = nivel === 3 ? 'Categoría' : 'Año';
        f.action = base + (d ? d.id + '/actualizar' : 'crear');
        c.nivel.value = nivel;
        if (d) {
            c.etiqueta.value = d.etiqueta;
            c.capacidad_valor.value = d.capacidad;
            c.capacidad_unidad.value = d.capacidadUnidad || 'gb';
            c.agrupador.value = d.agrupador;
            c.espejo_de.value = d.espejoDe;
            [...c.espejo_de.options].forEach(o => { o.disabled = o.value !== '' && o.value === d.id; });
            c.identificacion_fisica.value = d.identificacion;
            const tipo = d.tipoFisico && $('su-t-' + d.tipoFisico);
            if (tipo) tipo.checked = true;
            $('su-control').href = base + d.id + '/fichero-control';
            $('su-escanear').action = base + d.id + '/solicitar-escaneo';
            $('su-borrar').action = base + d.id + '/borrar';
        }
        c.capacidad_valor.readOnly = medida;
        c.capacidad_unidad.disabled = medida;
        dialogo.showModal();
    }
    document.querySelectorAll('[data-unidad]').forEach(t => t.addEventListener('click', e => { if (!e.target.closest('a')) abrir(t.dataset); }));
    $('su-alta').addEventListener('click', () => abrir(null));
    dialogo.querySelector('[data-cerrar]').addEventListener('click', () => dialogo.close());
    // Solo si se pulsa fuera de verdad, no al soltar fuera un texto que se estaba seleccionando.
    dialogo.addEventListener('mousedown', e => { if (e.target === dialogo) dialogo.close(); });
    $('su-borrar').addEventListener('submit', e => {
        if (!confirm(piezas ? `${nombre} tiene ${piezas} carpeta(s) apuntadas. ¿Borrar la unidad del catálogo? El disco no se toca.` : `¿Borrar ${nombre}? Está vacía.`)) e.preventDefault();
    });

    // «Editar» desde la ficha de una unidad llega con #editar-55.
    const pide = location.hash.match(/^#editar-(\d+)$/), tarjeta = pide && document.querySelector(`[data-unidad][data-id="${pide[1]}"]`);
    if (tarjeta) { history.replaceState(null, '', location.pathname); abrir(tarjeta.dataset); }

    // Orden de los USB por año; se recuerda en este navegador.
    const fila = document.querySelector('[data-fila-nivel="2"]'), botones = [...document.querySelectorAll('[data-orden]')], CLAVE = 'silo.unidades.ordenN2';
    function ordenar(modo) {
        const anio = t => t.dataset.primerAnio === '' ? 9999 : +t.dataset.primerAnio, num = t => +t.dataset.numero;
        const fija = fila.querySelector('[data-fija]');
        [...fila.querySelectorAll('[data-unidad]')].sort((a, b) => (modo === 'cronologico' ? anio(a) - anio(b) : 0) || num(a) - num(b)).forEach(t => fila.insertBefore(t, fija));
        botones.forEach(b => { const si = b.dataset.orden === modo; b.classList.toggle('on', si); b.setAttribute('aria-pressed', si); });
    }
    botones.forEach(b => b.addEventListener('click', () => { ordenar(b.dataset.orden); try { localStorage.setItem(CLAVE, b.dataset.orden); } catch (e) {} }));
    try { if (botones.length && localStorage.getItem(CLAVE) === 'cronologico') ordenar('cronologico'); } catch (e) {}

    document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', async () => {
        const t = b.querySelector('em') || b, antes = t.textContent;
        try { await navigator.clipboard.writeText(b.dataset.copiar); } catch (e) { return; }
        t.textContent = 'Copiado';
        setTimeout(() => { t.textContent = antes; }, 1200);
    }));
})();
</script>
<?= $this->endSection() ?>
