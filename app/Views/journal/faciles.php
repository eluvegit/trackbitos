<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= base_url('assets/css/ficha-variante.css') ?>?v=14">
<link rel="stylesheet" href="<?= base_url('assets/css/journal.css') ?>?v=10">
<?php $fecha = fn ($v) => !empty($v) && $v !== '0000-00-00 00:00:00' ? date('Y-m-d', strtotime($v)) : ''; ?>
<div class="fv jq" id="jz">
    <div class="jn-top">
        <a class="jf-volver" href="<?= site_url('journal') ?>"><i class="bi bi-chevron-left"></i>Journal</a>
    </div>
    <h1 class="jq-h1"><i class="bi bi-lightning-charge-fill jz-ic"></i> Fáciles</h1>

    <?php if (empty($items)): ?>
        <p class="jn-vacio" style="display:block">Todavía no hay nada con rayo. Toca el <i class="bi bi-lightning-charge-fill"></i> de una tarea o subtarea en el Journal y aparecerá aquí.</p>
    <?php endif; ?>
    <div class="jo-lista">
        <?php foreach ($items as $it): $t = $it['tarea']; $s = $it['sub']; ?>
            <div class="jo-fila jz-fila" data-tipo="<?= $s ? 'subtarea' : 'tarea' ?>" data-id="<?= (int) ($s['id'] ?? $t['id']) ?>"
                 <?php if (!$s): ?>
                 data-start="<?= $fecha($t['start_time'] ?? null) ?>" data-time="<?= (int) ($t['time_spent'] ?? 0) ?>"
                 data-note="<?= esc($t['note'] ?? '', 'attr') ?>"
                 data-estrella="<?= empty($t['is_current']) ? '0' : '1' ?>" data-foco="<?= empty($t['en_foco']) ? '0' : '1' ?>"
                 <?php endif; ?>>
                <button type="button" class="jn-ck js-hecha" aria-label="Marcar como hecha"><i class="bi bi-circle"></i></button>
                <a class="nm" href="<?= site_url('journal/edit/' . $t['id']) ?>"><?= esc($s['title'] ?? $t['title']) ?>
                    <small><span class="jn-dot" style="background:<?= esc($it['color'], 'attr') ?>"></span><?= esc($t['category']) ?><?= $s ? ' · ' . esc($t['title']) : '' ?><?php if (!empty($t['is_current'])): ?> <i class="bi bi-star-fill jz-est"></i><?php endif; ?></small>
                </a>
                <button type="button" class="jn-rayo on js-rayo" title="Quitar de fáciles"><i class="bi bi-lightning-charge-fill"></i></button>
                <button type="button" class="jq-play js-play" data-id="<?= (int) $t['id'] ?>" data-title="<?= esc($t['title'], 'attr') ?>" title="Empezar"><i class="bi bi-play-fill"></i></button>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?= view('journal/_reloj') ?>
<script>
(() => {
    const URL = '<?= site_url('journal') ?>';
    const post = (ruta, body) => fetch(URL + ruta, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : null,
    }).then(r => r.json()).then(d => { if (!d.success) throw new Error(); return d; });

    // Tocar otra vez lo deshace. Al terminar una tarea el servidor le quita la
    // estrella y el foco, así que al reabrirla se le devuelven.
    async function marcar(fila) {
        const x = fila.dataset;
        if (x.tipo === 'subtarea') return !!(await post('/subtasks/' + x.id + '/toggle')).is_done;
        const reabrir = fila.classList.contains('hecha');
        const d = await post('/tasks/' + x.id + '/completar', {
            start_time: x.start, time_spent: x.time, note: x.note, reopen: reabrir ? 1 : 0,
        });
        if (reabrir && x.estrella === '1') {
            await post('/toggle-current/' + x.id);
            if (x.foco === '1') await post('/focalizar/toggle/' + x.id);
        }
        return !!d.is_done;
    }

    document.getElementById('jz').addEventListener('click', async e => {
        const b = e.target.closest('button');
        const fila = e.target.closest('.jz-fila');
        if (!b || !fila) return;
        if (b.matches('.js-play')) {
            window.JReloj && window.JReloj.empezar(b.dataset.id, b.dataset.title);
            return;
        }
        b.disabled = true;
        try {
            if (b.matches('.js-hecha')) {
                const hecha = await marcar(fila);
                fila.classList.toggle('hecha', hecha);
                b.querySelector('i').className = 'bi ' + (hecha ? 'bi-check-circle-fill' : 'bi-circle');
            } else {
                const d = await post('/facil/' + fila.dataset.tipo + '/' + fila.dataset.id);
                b.classList.toggle('on', !!d.facil);
                b.title = d.facil ? 'Quitar de fáciles' : 'Volver a marcar como fácil';
            }
        } catch (err) {
            alert('No se pudo guardar.');
        } finally {
            b.disabled = false;
        }
    });
})();
</script>
<?= $this->endSection() ?>
