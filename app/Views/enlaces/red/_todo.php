<?php
/**
 * Frente de Descubre: «Todo lo que tienes sobre esto» (recopilación completa,
 * por subtemas) y el documento que escribe la IA con todo ello.
 * Estilos y JS aquí mismo para no depender de la caché de enlaces-red.css/js.
 *
 * @var array      $f         frente
 * @var array|null $todo      ver App\Services\EnlacesRecopilacion
 * @var array|null $doc
 * @var array      $todoItems enlaces elegidos, por id
 * @var int        $nuevos    enlaces nuevos o cambiados desde la última revisión que podrían ser del tema
 */
$nuevos = (int) ($nuevos ?? 0);
use App\Services\EnlacesRecopilacion;

$id      = (int) $f['id'];
$hecho   = $todo && $todo['estado'] === 'hecho';
$grupos  = $hecho ? EnlacesRecopilacion::porSubtema($todo) : [];
$n       = $hecho ? count($todo['elegidos']) : 0;
$docOk   = $doc && ($doc['estado'] ?? '') === 'hecho' && ($doc['de'] ?? '') === ($todo['at'] ?? '');
$docMedio = $doc && ! $docOk && ($doc['de'] ?? '') === ($todo['at'] ?? '');
$docFalta = $docOk && isset($doc['n']) ? max(0, $n - (int) $doc['n']) : 0; // añadidos después de escribirlo
$chips = static function (array $ids) use ($todoItems): string {
    $s = '';
    foreach ($ids as $i) {
        if (isset($todoItems[$i])) {
            $e  = $todoItems[$i];
            $s .= '<a class="er-doc-ref" href="' . esc(red_url($e), 'attr') . '" target="_blank" rel="noopener" title="' . esc(trim((string) $e['titulo']), 'attr') . '">'
                . esc(mb_strimwidth(trim((string) $e['titulo']) ?: enl_dominio($e['url']), 0, 42, '…')) . '</a>';
        }
    }

    return $s ? '<span class="er-doc-refs">' . $s . '</span>' : '';
};
?>
<style>
.er-todo-sub { display: flex; align-items: baseline; gap: 8px; margin: 18px 0 8px; font-size: 15px; font-weight: 600; }
.er-todo-sub small { font-family: var(--fv-mono); font-size: 12px; color: var(--fv-text-3); font-weight: 400; }
.er-todo-res { margin: 0 0 4px; font-size: 13.5px; color: var(--fv-text-2); }
.er-todo-res b { color: var(--fv-text); }
.er-todo details > summary { cursor: pointer; list-style: none; }
.er-todo details > summary::-webkit-details-marker { display: none; }
.er-todo details > summary::before { content: '▸'; display: inline-block; width: 14px; color: var(--fv-text-3); transition: transform .15s; }
.er-todo details[open] > summary::before { transform: rotate(90deg); }
.er-progreso { height: 4px; border-radius: 2px; background: var(--fv-inset); overflow: hidden; flex: 1 1 120px; max-width: 220px; }
.er-progreso > i { display: block; height: 100%; width: 0; background: var(--fv-accent); transition: width .3s; }
.er-doc { max-width: 78ch; }
.er-doc h2 { font-size: 22px; font-weight: 650; letter-spacing: -.02em; margin: 4px 0 10px; }
.er-doc h3 { font-size: 16px; font-weight: 600; margin: 26px 0 6px; padding-top: 14px; border-top: 1px solid var(--fv-border); }
.er-doc p { font-size: 14.5px; line-height: 1.6; color: var(--fv-text-2); margin: 0 0 10px; }
.er-doc .er-doc-resumen { font-size: 15.5px; color: var(--fv-text); }
.er-doc ul, .er-doc ol { margin: 0 0 8px; padding-left: 20px; }
.er-doc li { font-size: 14.5px; line-height: 1.55; color: var(--fv-text); margin: 0 0 10px; }
.er-doc-refs { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
.er-doc-ref { font-size: 11.5px; line-height: 1.3; padding: 2px 7px; border-radius: 999px; background: var(--fv-inset); border: 1px solid var(--fv-border); color: var(--fv-text-2); text-decoration: none; }
.er-doc-ref:hover { color: var(--fv-accent); border-color: var(--fv-accent); }
.er-doc-aviso { font-size: 12px; color: var(--fv-text-3); margin: 14px 0 0; }
@media print {
    body * { visibility: hidden; }
    .er-doc, .er-doc * { visibility: visible; }
    .er-doc { position: absolute; left: 0; top: 0; max-width: none; color: #000; }
    .er-doc p, .er-doc li, .er-doc .er-doc-resumen { color: #000; }
    .er-doc-ref { color: #333; background: none; border-color: #999; }
}
</style>

<div class="fv-panel er-panel er-todo" id="erTodo">
    <h3 class="er-h3"><i class="bi bi-collection"></i> Todo lo que tienes sobre esto</h3>
    <?php if ($hecho && $n): ?>
        <p class="er-todo-res"><b><?= $n ?> enlaces</b> en <?= count($grupos) ?> apartados. Queda guardado: los enlaces que guardes después se añaden solos al abrir esta página.</p>
        <?php $primero = true; foreach ($grupos as $s => $ids): ?>
            <details<?= $primero ? ' open' : '' ?>>
                <summary class="er-todo-sub"><?= esc($todo['subtemas'][$s] ?? 'Otros') ?> <small><?= count($ids) ?></small></summary>
                <div class="er-rejilla"><?php foreach ($ids as $i) echo red_item($todoItems[$i] ?? null); ?></div>
            </details>
        <?php $primero = false; endforeach; ?>
    <?php elseif ($hecho): ?>
        <p class="er-nada">No he encontrado nada que trate de esto. Prueba a contar el tema con otras palabras en «Cambiar lo que te conté».</p>
    <?php elseif ($todo): ?>
        <p class="er-nada">La búsqueda se quedó a medias: dale a «Seguir» y continúa donde iba.</p>
    <?php else: ?>
        <p class="er-nada">Busco en toda tu colección todo lo relacionado (no solo lo que tenga la palabra exacta) y te lo ordeno por apartados. Tarda uno o dos minutos.</p>
    <?php endif; ?>
    <div class="er-acc">
        <button type="button" class="fv-btn<?= $hecho ? '' : ' fv-btn-pri' ?>" data-paso="recopilar" data-rehacer="<?= $hecho ? '1' : '' ?>">
            <i class="bi bi-search"></i><span><?= $hecho ? 'Volver a buscar' : ($todo ? 'Seguir' : 'Reúne todo lo que tengo') ?></span>
        </button>
        <span class="er-progreso" hidden><i></i></span>
        <span class="er-estado" role="status"></span>
        <?php if ($hecho): ?><small>Al día <?= esc(enl_hace($todo['revisado'] ?? $todo['at'])) ?></small><?php endif; ?>
    </div>
    <?php if ($hecho && $nuevos): ?>
        <button type="button" hidden data-paso="recopilar" data-nuevos="1" data-auto></button>
    <?php endif; ?>
</div>

<?php if ($hecho && $n): ?>
<div class="fv-panel er-panel" id="erDoc">
    <?php if ($docOk): ?>
        <article class="er-doc">
            <h2><?= esc($f['titulo']) ?></h2>
            <p class="er-doc-resumen"><?= nl2br(esc($doc['resumen'])) ?></p>
            <?php if ($doc['empezar']): ?>
                <h3>Por dónde empezar</h3>
                <ol><?php foreach ($doc['empezar'] as $p): ?><li><?= esc($p['texto']) ?><?= $chips($p['enlaces']) ?></li><?php endforeach; ?></ol>
            <?php endif; ?>
            <?php foreach ($doc['secciones'] as $sec): ?>
                <h3><?= esc($sec['titulo']) ?></h3>
                <p><?= nl2br(esc($sec['intro'])) ?></p>
                <ul><?php foreach ($sec['puntos'] as $p): ?><li><?= esc($p['texto']) ?><?= $chips($p['enlaces']) ?></li><?php endforeach; ?></ul>
            <?php endforeach; ?>
            <?php if (trim((string) $doc['huecos']) !== ''): ?>
                <h3>Lo que te falta</h3>
                <p><?= nl2br(esc($doc['huecos'])) ?></p>
            <?php endif; ?>
            <?php if ($docFalta): ?><p class="er-hueco"><b>Hay <?= $docFalta ?> enlace<?= $docFalta === 1 ? '' : 's' ?> nuevo<?= $docFalta === 1 ? '' : 's' ?></b> en la lista que este documento aún no incluye. Dale a «Reescribir» para tenerlo al día.</p><?php endif; ?>
            <p class="er-doc-aviso">Escrito por la IA a partir de la ficha, la descripción y tus notas de cada enlace: no ha visto los vídeos. Ábrelos para ampliar.</p>
        </article>
    <?php else: ?>
        <h3 class="er-h3"><i class="bi bi-journal-text"></i> Documento</h3>
        <p class="er-nada"><?= $docMedio ? 'El documento se quedó a medias: dale a «Seguir escribiendo».' : 'Te escribo un documento con lo que enseñan estos ' . $n . ' enlaces: ideas y técnicas por apartados, por dónde empezar y qué te falta, con cada enlace citado donde toca.' ?></p>
    <?php endif; ?>
    <div class="er-acc">
        <button type="button" class="fv-btn<?= $docOk ? '' : ' fv-btn-pri' ?>" data-paso="documento" data-rehacer="">
            <i class="bi bi-pencil-square"></i><span><?= $docOk ? 'Reescribir' : ($docMedio ? 'Seguir escribiendo' : 'Escríbeme el documento') ?></span>
        </button>
        <?php if ($docOk): ?>
            <button type="button" class="fv-btn" onclick="window.print()"><i class="bi bi-printer"></i>Imprimir o PDF</button>
            <a class="fv-btn" href="<?= site_url('enlaces/descubre/frente/' . $id . '/documento.md') ?>"><i class="bi bi-download"></i>Descargar .md</a>
        <?php endif; ?>
        <span class="er-progreso" hidden><i></i></span>
        <span class="er-estado" role="status"></span>
        <?php if ($docOk && ! empty($f['documento_at'])): ?><small><?= esc(enl_hace($f['documento_at'])) ?></small><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
(() => {
    const base = '<?= site_url('enlaces/descubre/frente/' . $id) ?>/';
    document.querySelectorAll('[data-paso]').forEach((b) => b.addEventListener('click', async () => {
        const acc = b.closest('.er-acc') || b.parentElement.querySelector('.er-acc');
        const est = acc.querySelector('.er-estado');
        const bar = acc.querySelector('.er-progreso');
        const que = b.dataset.paso;
        let rehacer = b.dataset.rehacer === '1';
        if (rehacer && que === 'recopilar' && !confirm('¿Buscar otra vez desde cero? El documento actual se descartará.')) return;
        if (que === 'documento' && b.textContent.includes('Reescribir') && !confirm('¿Escribir el documento otra vez?')) return;
        acc.querySelectorAll('button, a').forEach((x) => { x.disabled = true; x.classList.add('disabled'); });
        bar.hidden = false;
        let fallos = 0;
        for (let vuelta = 0; vuelta < 80; vuelta++) {
            est.textContent = que === 'recopilar'
                ? (vuelta === 0 && (rehacer || b.textContent.includes('Reúne')) ? 'Pensando qué buscar…' : est.textContent || 'Revisando…')
                : (est.textContent || 'Escribiendo…');
            let j;
            try {
                const cuerpo = new URLSearchParams(rehacer ? { rehacer: '1' } : (b.dataset.nuevos && vuelta === 0 ? { nuevos: '1' } : {}));
                const r = await fetch(base + que, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: cuerpo, credentials: 'same-origin' });
                try { j = await r.json(); } catch (e) { j = null; }
                if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : (r.redirected || (r.ok && !j) ? 'la sesión ha caducado, recarga la página' : 'error ' + r.status));
            } catch (e) {
                if (++fallos >= 3) { est.textContent = 'Se ha parado: ' + e.message + '. Dale otra vez y sigue donde iba.'; break; }
                est.textContent = 'Reintentando… (' + e.message + ')';
                await new Promise((ok) => setTimeout(ok, 2500));
                continue;
            }
            fallos = 0;
            rehacer = false;
            if (que === 'recopilar') {
                bar.firstElementChild.style.width = (j.total ? Math.round(100 * j.vistos / j.total) : 100) + '%';
                est.textContent = b.dataset.nuevos
                    ? 'Mirando ' + j.total + ' enlaces nuevos… ' + (j.anadidos ? j.anadidos + ' añadidos' : '')
                    : 'Revisados ' + j.vistos + ' de ' + j.total + ' · ' + j.elegidos + ' tratan del tema';
            } else {
                bar.firstElementChild.style.width = Math.round(100 * j.hechas / j.total) + '%';
                est.textContent = 'Escrito ' + j.hechas + ' de ' + j.total + ' partes…';
            }
            if (j.estado === 'hecho') {
                if (b.dataset.nuevos && !j.anadidos) { est.textContent = 'Al día: nada nuevo de este tema.'; bar.hidden = true; break; }
                est.textContent = 'Listo.'; location.reload(); return;
            }
        }
        acc.querySelectorAll('button, a').forEach((x) => { x.disabled = false; x.classList.remove('disabled'); });
    }));
    // Lo guardado desde la última vez: se revisa solo al abrir la página
    const auto = document.querySelector('[data-auto]');
    if (auto) auto.click();
})();
</script>
