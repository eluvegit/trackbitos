<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/**
 * Enlaces — importar desde el HTML exportado de Telegram (estilo fv).
 * El controlador deja en el flash «msg» un resumen de texto + una tabla HTML
 * (ya escapada) con las primeras filas: aquí se separan y se pintan aparte.
 */
$msg = (string) session()->getFlashdata('msg');
$corte = strpos($msg, '<');
$resumen = trim($corte === false ? $msg : substr($msg, 0, $corte));
$tabla = $corte === false ? '' : substr($msg, $corte);
$cifras = [];
if ($resumen !== '' && preg_match_all('/([\p{L} ]+):\s*(\d+)/u', $resumen, $m, PREG_SET_ORDER)) {
    foreach ($m as [, $k, $v]) $cifras[trim($k)] = (int) $v;
}
$simulacion = str_contains($resumen, 'Simulación');
?>
<div class="fv rc estrecho">
    <?= view('enlaces/_cabecera', [
        'activa' => 'importar',
        'titulo' => 'Importar',
        'sub'    => '<span>Enlaces desde un chat exportado de Telegram (los que te mandas a ti mismo).</span>',
        'sinMsg' => true,
    ]) ?>

    <?php if ($resumen !== ''): ?>
        <section class="rc-sec">
            <div class="fv-ph"><h3>Resultado</h3><?php if ($simulacion): ?><span class="fv-estado e-info">Simulación: no se guardó nada</span><?php endif; ?></div>
            <?php if ($cifras): ?>
                <div class="rc-cifras">
                    <?php foreach ($cifras as $k => $v): ?>
                        <div class="rc-cifra"><span class="k<?= $k === 'Insertados' && $v ? ' e-ok' : ($k === 'Errores' && $v ? ' e-bad' : '') ?>"><?= esc($k) ?></span><span class="v" style="font-size:22px"><?= $v ?></span></div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="fv-flash fv-flash-ok en-flash-inf"><i class="bi bi-info-circle"></i><?= esc($resumen) ?></div>
            <?php endif; ?>
            <?php if ($tabla !== ''): ?>
                <?php // HTML generado por Enlaces::importarUpload() con los valores ya escapados. ?>
                <details class="fv-panel en-preview"<?= $simulacion ? ' open' : '' ?>><summary class="t2" style="cursor:pointer;font-size:13px">Primeras filas</summary><?= $tabla ?></details>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?= view('enlaces/_preparar', ['faltan' => $faltan ?? []]) ?>

    <?php if ($ultima): $dia = date('d/m/Y', strtotime($ultima['dia'])); ?>
        <div class="fv-flash fv-flash-ok en-flash-inf"><i class="bi bi-calendar-check"></i><span>
            <?php if ($ultima['hasta']): ?>Importado hasta el <b><?= date('d/m/Y \a \l\a\s H:i', strtotime($ultima['hasta'])) ?></b>. En Telegram, exporta desde el <b><?= $dia ?></b>: lo de ese día que ya pasó por aquí se salta solo.
            <?php else: ?>Tu última importación fue el <b><?= $dia ?></b>. En Telegram, exporta desde ese día.<?php endif; ?>
        </span></div>
    <?php endif; ?>

    <form class="rc-form" action="<?= site_url('enlaces/importar') ?>" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="fv-panel">
            <label class="en-subir" id="enSubir">
                <i class="bi bi-filetype-html"></i>
                <span id="enSubirTxt"><b>Elige el archivo</b> o arrástralo aquí</span>
                <span class="t3" style="font-size:12px"><code>messages.html</code> y, si hay más, <code>messages2.html</code>… todos a la vez</span>
                <input type="file" name="html_file[]" accept=".html,.htm,text/html" multiple required>
            </label>
            <label class="rc-inter">
                <input type="checkbox" value="1" name="dry_run" checked>
                <span><b>Solo simular</b><small>No guarda nada: sirve para ver cuántos enlaces detecta antes de importar de verdad.</small></span>
            </label>
            <?php if (!empty($ultima['hasta'])): ?>
                <label class="rc-inter">
                    <input type="checkbox" value="1" name="todo">
                    <span><b>Leer también los mensajes antiguos</b><small>Para otro chat o para recuperar algo. Pueden volver enlaces que borraste.</small></span>
                </label>
            <?php endif; ?>
            <div class="rc-info"><i class="bi bi-info-circle"></i><span>Los que ya tienes se saltan, y los enlaces a imágenes no se importan.</span></div>
        </div>
        <div class="rc-pie"><div class="der"><button type="submit" class="fv-btn fv-btn-pri"><i class="bi bi-upload"></i>Procesar</button></div></div>
    </form>

    <?php if (!empty($faltaInfo)): ?>
        <section class="fv-panel en-completar" id="enCompletar">
            <div><b>Miniatura y autor</b><span class="t3" id="enCompTxt">Faltan <?= (int) $faltaInfo ?> enlaces. Deja esta página abierta mientras se piden; si la cierras, sigue otro día por donde iba.</span></div>
            <button type="button" class="fv-btn" id="enCompBtn"><i class="bi bi-image"></i><span>Completar</span></button>
        </section>
    <?php endif; ?>
</div>

<script>
(() => {
    // Completar miniatura y autor: de uno en uno y con pausa, para que Instagram no nos bloquee.
    const comp = document.getElementById('enCompBtn');
    if (comp) {
        const info = document.getElementById('enCompTxt');
        let activo = false, seguidos = 0;
        const parar = txt => { activo = false; comp.lastChild.textContent = 'Completar'; info.textContent = txt; };
        const paso = async () => {
            if (!activo) return;
            let d;
            try {
                const r = await fetch('<?= site_url('enlaces/info/siguiente') ?>', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!r.ok) throw 0;
                d = await r.json();
            } catch { parar('Se ha cortado la conexión. Dale otra vez para seguir.'); return; }
            if (!activo) return;
            if (!d.faltan) { parar('Hecho: no queda ninguno por pedir.'); comp.hidden = true; return; }
            if (d.estado === 'fin') { parar(`Los ${d.faltan} que faltan son de ${(d.descansan || []).join(' y ')}, que ahora nos bloquea. Prueba dentro de media hora.`); return; }
            seguidos = d.estado === 'fallo' ? seguidos + 1 : 0;
            if (seguidos >= 15) { parar(`Quince fallos seguidos: algo va mal. Prueba más tarde. Faltan ${d.faltan}.`); return; }
            info.textContent = `Faltan ${d.faltan} · ${d.titulo}`;
            setTimeout(paso, 1500);
        };
        comp.addEventListener('click', () => {
            if (activo) { parar('En pausa.'); return; }
            activo = true; seguidos = 0;
            comp.lastChild.textContent = 'Pausar';
            paso();
        });
    }

    const zona = document.getElementById('enSubir');
    const input = zona.querySelector('input');
    const txt = document.getElementById('enSubirTxt');
    const pintar = () => { if (input.files[0]) txt.innerHTML = '<b></b>'; if (input.files[0]) txt.firstChild.textContent = input.files.length > 1 ? input.files.length + ' archivos' : input.files[0].name; };
    input.addEventListener('change', pintar);
    ['dragenter', 'dragover'].forEach(ev => zona.addEventListener(ev, e => { e.preventDefault(); zona.classList.add('sobre'); }));
    ['dragleave', 'drop'].forEach(ev => zona.addEventListener(ev, () => zona.classList.remove('sobre')));
    zona.addEventListener('drop', e => { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; pintar(); } });
})();
</script>
<?php $this->endSection(); ?>
