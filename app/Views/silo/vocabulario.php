<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-listas.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Vocabulario: las palabras que salen de los nombres de carpeta. Pinchar una
 * enseña sus carpetas; las que no usa ninguna se pueden borrar.
 *
 * @var array $porTipo tipo => SiloVocabularioModel::porTipoConUsos()
 */
$titulos = ['categoria' => ['Categorías', 'collection'], 'evento' => ['Eventos', 'calendar-event'], 'lugar' => ['Lugares', 'geo-alt'], 'persona' => ['Personas', 'people'], 'tema' => ['Temas', 'folder2']];
$sinUso  = 0;
foreach ($porTipo as $items) {
    $sinUso += count(array_filter($items, static fn ($i) => (int) $i['usos'] === 0));
}
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top"><?= silo_migas(['Vocabulario']) ?></div>
        <h1>Vocabulario</h1>
    </div>

    <?php foreach (['success' => 'ok', 'error' => 'err'] as $clave => $clase): ?>
        <?php if (session($clave)): ?><div class="fv-flash fv-flash-<?= $clase ?>" role="status"><?= esc(session($clave)) ?></div><?php endif; ?>
    <?php endforeach; ?>

    <div class="sl-buscar">
        <div class="sy-buscar"><i class="bi bi-search"></i><input type="search" class="fv-input" id="sl-q" autocomplete="off" aria-label="Buscar en el vocabulario" placeholder="Un lugar, una persona, un tema"></div>
        <?php if ($sinUso): ?><button type="button" class="sv-chip" id="sl-sin" aria-pressed="false">Sin usar <b><?= $sinUso ?></b></button><?php endif; ?>
    </div>

    <div class="sl-voc">
        <?php foreach ($porTipo as $tipo => $items): ?>
            <?php if (! $items) { continue; } ?>
            <section class="sv-panel" data-tipo="<?= esc($tipo, 'attr') ?>">
                <h2><i class="bi bi-<?= $titulos[$tipo][1] ?? 'tag' ?>"></i><?= esc($titulos[$tipo][0] ?? $tipo) ?><small><?= count($items) ?></small></h2>
                <ul>
                    <?php foreach ($items as $item): ?>
                        <?php $usos = (int) $item['usos']; ?>
                        <li class="<?= $usos ? '' : 'nada' ?>" data-t="<?= esc($item['nombre'], 'attr') ?>">
                            <?php if ($usos): ?>
                                <a href="<?= esc(site_url('silo') . '?' . http_build_query([$tipo === 'categoria' ? 'categoria_id' : 'atributo_id' => $item['id']]), 'attr') ?>" title="<?= esc(($item['descripcion'] ?? '') ?: 'Ver sus carpetas', 'attr') ?>"><?= esc($item['nombre']) ?><b><?= $usos ?></b></a>
                            <?php else: ?>
                                <span><?= esc($item['nombre']) ?></span>
                                <form method="post" action="<?= site_url('silo/vocabulario/' . $item['id'] . '/borrar') ?>" onsubmit="return confirm('¿Borrar «' + this.closest('li').dataset.t + '»? No se puede deshacer.')">
                                    <?= csrf_field() ?>
                                    <button type="submit" title="Borrar: no la usa ninguna carpeta" aria-label="Borrar <?= esc($item['nombre'], 'attr') ?>"><i class="bi bi-x-lg"></i></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="sv-panel sv-vacio" id="sl-vacio" hidden>Nada con ese nombre.</div>
</div>
<script>
(function () {
    const q = document.getElementById('sl-q'), sin = document.getElementById('sl-sin');
    const normal = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const filas = [...document.querySelectorAll('.sl-voc li')].map(li => [li, normal(li.dataset.t)]);
    function filtrar() {
        const t = normal(q.value.trim()), solo = sin && sin.classList.contains('puesto');
        filas.forEach(([li, texto]) => { li.hidden = !texto.includes(t) || (solo && !li.classList.contains('nada')); });
        let hay = false;
        document.querySelectorAll('.sl-voc section').forEach(s => { s.hidden = !s.querySelector('li:not([hidden])'); hay = hay || !s.hidden; });
        document.getElementById('sl-vacio').hidden = hay;
    }
    q.addEventListener('input', filtrar);
    if (sin) sin.addEventListener('click', () => { sin.setAttribute('aria-pressed', sin.classList.toggle('puesto')); filtrar(); });
})();
</script>
<?= $this->endSection() ?>
