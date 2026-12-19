<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/**
 * Enlaces — revisar uno sin título (estilo fv). Guardar exige título;
 * saltar y borrar no. Atajos S / N / D fuera de los campos.
 *
 * @var array    $item
 * @var int|null $nextId
 * @var array    $categorias
 */
helper('enlaces');
$id = (int) $item['id'];
$dominio = enl_dominio($item['url']);
?>
<div class="fv rc estrecho">
    <?= view('enlaces/_cabecera', [
        'migas'  => ['Sin título' => site_url('enlaces/revision'), '#' . $id => null],
        'titulo' => !empty($item['titulo_ia']) ? 'Confirma lo que puso la IA' : 'Ponle título',
        'sub'    => $dominio ? '<span class="en-dominio" style="display:inline-flex;gap:6px;align-items:center"><img src="https://www.google.com/s2/favicons?domain=' . urlencode($dominio) . '&sz=32" width="14" height="14" alt="">' . esc($dominio) . '</span>' : '',
    ]) ?>

    <form class="rc-form" action="<?= site_url('enlaces/revision/guardar/' . $id) ?>" method="post">
        <?= csrf_field() ?>
        <div class="en-url-grande"><i class="bi bi-link-45deg"></i><a href="<?= esc($item['url'], 'attr') ?>" target="_blank" rel="noopener"><?= esc($item['url']) ?></a></div>
        <div class="en-info" id="enInfo" hidden></div>

        <div class="fv-panel">
            <label class="rc-campo">
                <span>Título</span>
                <input class="fv-input rc-grande" name="titulo" required autofocus value="<?= esc((string) old('titulo', $item['titulo'] ?? ''), 'attr') ?>" placeholder="Qué es, en tus palabras">
            </label>
            <div class="rc-filas">
                <label class="rc-campo">
                    <span>Relevancia</span>
                    <select name="relevancia" class="rc-sel">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <option value="<?= $i ?>" <?= (int) ($item['relevancia'] ?: 3) === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?></option>
                        <?php endfor; ?>
                    </select>
                </label>
                <label class="rc-campo">
                    <span>Fecha</span>
                    <input type="date" name="fecha" class="fv-input" value="<?= esc(substr($item['fecha'] ?? date('Y-m-d'), 0, 10), 'attr') ?>">
                </label>
            </div>
            <label class="rc-inter">
                <input type="checkbox" name="visto" <?= !empty($item['visto']) ? 'checked' : '' ?>>
                <span><b>Ya lo he visto</b></span>
            </label>
            <label class="rc-campo">
                <span>Notas <small>(opcional)</small></span>
                <textarea name="extra" class="fv-input" rows="2"><?= esc($item['extra'] ?? '') ?></textarea>
            </label>
            <div class="rc-campo">
                <span>Categorías <small>(opcional)</small></span>
                <div class="rc-cats">
                    <?php foreach ($categorias as $c): ?>
                        <label><input type="checkbox" name="categorias[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $itemCats ?? [], true) ? ' checked' : '' ?>><span><?= esc($c['nombre']) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <span class="en-ia-estado" id="enIaCat"></span>
            </div>
            <div class="rc-campo">
                <span>Etiquetas <small>(opcional, separadas por comas)</small></span>
                <div class="en-ia-fila">
                    <input type="text" name="etiquetas" id="enTags" class="fv-input" placeholder="Se rellenan solas…" autocomplete="off" value="<?= esc($itemTags ?? '', 'attr') ?>">
                    <button type="button" class="fv-btn en-ia-btn" id="enIa" title="Sugerir etiquetas y categoría con IA a partir del título y las notas"><i class="bi bi-stars"></i><span>Sugerir</span></button>
                </div>
                <span class="en-ia-estado" id="enIaEstado"></span>
            </div>
        </div>

        <div class="rc-pie">
            <button type="submit" class="fv-btn fv-btn-peligro" formaction="<?= site_url('enlaces/revision/borrar/' . $id) ?>" formnovalidate data-action="borrar" onclick="return confirm('¿Eliminar este enlace?')" title="D"><i class="bi bi-trash"></i>Borrar</button>
            <div class="der">
                <button type="submit" class="fv-btn" formaction="<?= site_url('enlaces/revision/saltar/' . $id) ?>" formnovalidate data-action="saltar" title="N">Saltar <kbd>N</kbd></button>
                <button type="submit" class="fv-btn fv-btn-pri" data-action="guardar" title="S"><i class="bi bi-check-lg"></i>Guardar y siguiente <kbd>S</kbd></button>
            </div>
        </div>
    </form>
</div>

<script src="<?= base_url('assets/js/enlaces-ia.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/enlaces-ia.js') ?: 1 ?>"></script>
<script>
const ia = enlacesIa({
    form: document.querySelector('form.rc-form'),
    ruta: '<?= site_url('enlaces/sugerir-etiquetas') ?>',
    url: () => <?= json_encode((string) $item['url'], JSON_HEX_TAG) ?>,
    auto: true,
});
enlacesInfo({
    form: document.querySelector('form.rc-form'),
    ruta: '<?= site_url('enlaces/info') ?>',
    url: () => <?= json_encode((string) $item['url'], JSON_HEX_TAG) ?>,
    alLlegar: ia.solo,
});

document.addEventListener('keydown', e => {
    if (e.ctrlKey || e.metaKey || e.altKey || e.target.closest('input, textarea, select')) return;
    const b = { s: 'guardar', d: 'borrar', n: 'saltar' }[e.key.toLowerCase()];
    const btn = b && document.querySelector(`button[data-action="${b}"]`);
    if (btn) { e.preventDefault(); btn.click(); }
});
</script>
<?php $this->endSection(); ?>
