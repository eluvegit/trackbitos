<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-listas.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Carpetas a las que les falta algún dato. Todo sale del nombre de la
 * carpeta en el Maestro y cada escaneo lo vuelve a leer, así que se corrige
 * ahí: por eso cada fila deja copiar el nombre.
 *
 * @var array $grupos   SiloPiezaModel::datosQueFaltan()
 * @var array $portadas SiloProxyModel::primeras()
 */
$pestanas = [
    'sin_tematica'           => ['Sin temática', ''],
    'sin_lugar'              => ['Sin lugar', ''],
    'sin_personas'           => ['Sin personas', ''],
    'mal'                    => ['Nombre mal', 'Les falta la categoría o la fecha, o el nombre no sigue el formato.'],
    'sin_etiqueta_contenido' => ['Sin (Fotos) o (Vídeos)', 'Al final de la temática falta decir qué llevan. A la derecha, lo que hay de verdad en la carpeta.'],
    'contenido_descuadra'    => ['El contenido no cuadra', 'El nombre dice que llevan algo que no está en la carpeta. A la derecha, lo que falta.'],
];
$total  = array_sum(array_map('count', $grupos));
$activa = array_key_first(array_filter($grupos)) ?? 'sin_tematica';
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas(['Datos que faltan']) ?>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('silo/ayuda') ?>#nombre-carpeta"><i class="bi bi-question-circle"></i>Cómo se escribe el nombre</a></div>
        </div>
        <h1>Datos que faltan</h1>
    </div>

    <?php if (! $total): ?>
        <div class="sv-panel sv-vacio"><i class="bi bi-check2-circle"></i>No falta nada: todas las carpetas están completas.</div>
    <?php else: ?>
    <div>
        <p class="sl-explica">Se corrige en el nombre de la carpeta, en el Maestro, y después <code>silo</code>. Si lo cambias en la web, el siguiente escaneo lo deshace.</p>

        <div class="sv-chips antes" role="group" aria-label="Qué falta">
            <?php foreach ($pestanas as $clave => [$titulo]): ?>
                <?php $n = count($grupos[$clave]); ?>
                <button type="button" class="sv-chip <?= $clave === $activa ? 'puesto' : '' ?>" data-ver="<?= $clave ?>" aria-pressed="<?= $clave === $activa ? 'true' : 'false' ?>" <?= $n ? '' : 'disabled' ?>><?= $titulo ?> <b><?= $n ?></b></button>
            <?php endforeach; ?>
        </div>

        <?php foreach ($pestanas as $clave => [$titulo, $ayuda]): ?>
            <?php
            if (! $grupos[$clave]) { continue; }
            $combos = array_count_values(array_column($grupos[$clave], 'combo'));
            uksort($combos, static fn ($a, $b) => [$a === '', substr_count($a, '+'), $a] <=> [$b === '', substr_count($b, '+'), $b]);
            ?>
            <section data-grupo="<?= $clave ?>" <?= $clave === $activa ? '' : 'hidden' ?>>
                <?php if ($ayuda !== ''): ?><p class="sv-nota"><?= $ayuda ?></p><?php endif; ?>
                <?php if (count($combos) > 1): ?>
                    <div class="sv-chips antes" role="group" aria-label="Contenido">
                        <button type="button" class="sv-chip puesto" data-combo="*">Todas <b><?= count($grupos[$clave]) ?></b></button>
                        <?php foreach ($combos as $combo => $n): ?><button type="button" class="sv-chip" data-combo="<?= esc($combo, 'attr') ?>"><?= esc(silo_contenido_combo_label((string) $combo)) ?> <b><?= $n ?></b></button><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <ul class="sl-lista">
                    <?php foreach ($grupos[$clave] as $p): ?>
                        <?php
                        $foto = $portadas[(int) $p['id']][0]['url'] ?? null;
                        $nota = match ($clave) {
                            'mal'                    => ucfirst(implode(', ', $p['motivos'])),
                            'sin_etiqueta_contenido' => $p['combo'] === '' ? 'Sin fotos ni vídeos' : '',
                            'contenido_descuadra'    => 'Falta',
                            default                  => '',
                        };
                        $lleva = in_array($clave, ['sin_etiqueta_contenido', 'contenido_descuadra'], true) ? explode('+', (string) $p['combo']) : [];
                        ?>
                        <li class="sl-falta" data-combo="<?= esc($p['combo'] ?? '', 'attr') ?>">
                            <a href="<?= site_url('silo/' . $p['id']) ?>">
                                <span class="sp-foto"><?php if ($foto): ?><img src="<?= esc(silo_proxy_url($foto), 'attr') ?>" alt="" loading="lazy" decoding="async"><?php else: ?><i class="bi bi-folder2"></i><?php endif; ?></span>
                                <span class="sp-txt">
                                    <strong><?= esc(silo_titulo_carpeta(silo_carpeta_partes($p))) ?></strong>
                                    <span class="sp-meta"><?= esc($p['nombre_carpeta']) ?></span>
                                </span>
                            </a>
                            <?php if ($nota !== '' || $lleva): ?><span class="sl-nota"><?php if ($nota !== ''): ?><span class="fv-estado e-warn"><?= esc($nota) ?></span><?php endif; ?><?= silo_etiquetas($lleva) ?></span><?php endif; ?>
                            <button type="button" class="fv-btn" data-copiar="<?= esc($p['nombre_carpeta'], 'attr') ?>"><i class="bi bi-clipboard"></i>Copiar nombre</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<script>
(function () {
    const marcar = (botones, b) => botones.forEach(x => { x.classList.toggle('puesto', x === b); x.setAttribute('aria-pressed', x === b); });
    const pestanas = [...document.querySelectorAll('[data-ver]')];
    function ver(b) {
        marcar(pestanas, b);
        document.querySelectorAll('[data-grupo]').forEach(s => { s.hidden = s.dataset.grupo !== b.dataset.ver; });
    }
    // La pestaña va en la dirección: al volver de una carpeta sigues donde estabas.
    pestanas.forEach(b => b.addEventListener('click', () => { ver(b); history.replaceState(null, '', '#' + b.dataset.ver); }));
    const puesta = pestanas.find(b => '#' + b.dataset.ver === location.hash && !b.disabled);
    if (puesta) ver(puesta);

    document.querySelectorAll('[data-grupo]').forEach(s => {
        const botones = [...s.querySelectorAll('button[data-combo]')];
        botones.forEach(b => b.addEventListener('click', () => {
            marcar(botones, b);
            s.querySelectorAll('li').forEach(li => { li.hidden = b.dataset.combo !== '*' && li.dataset.combo !== b.dataset.combo; });
        }));
    });

    document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(b.dataset.copiar);
            const antes = b.innerHTML;
            b.innerHTML = '<i class="bi bi-check2"></i>Copiado';
            b.disabled = true;
            setTimeout(() => { b.innerHTML = antes; b.disabled = false; }, 1200);
        } catch (e) {}
    }));
})();
</script>
<?= $this->endSection() ?>
