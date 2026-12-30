<?php
/** Campos de un objetivo. $o = null al crear. Con meta es un nivel; sin ella, un hito. */
use App\Libraries\LoopsServicio as L;

$f   = L::FUENTES[$l['fuente'] ?? ''] ?? null;
$div = $f['div'] ?? 1;
$val = static fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n / $div, 2, '.', ''), '0'), '.');
?>
<?php if ($l['fuente'] === 'lectura'): ?>
    <label class="lo-et">Libro
        <select class="fv-input" name="fuente_id">
            <option value="">Ninguno: es un hito</option>
            <?php $hay = false; foreach ($libros as $b): $es = $o && (int) $o['fuente_id'] === (int) $b['id']; $hay = $hay || $es; ?>
                <option value="<?= $b['id'] ?>"<?= $es ? ' selected' : '' ?>><?= esc($b['title']) ?> (<?= (int) $b['current_page'] ?>/<?= (int) $b['total_pages'] ?>)</option>
            <?php endforeach; ?>
            <?php if ($o && $o['fuente_id'] && ! $hay): ?><option value="<?= $o['fuente_id'] ?>" selected>El de ahora</option><?php endif; ?>
        </select>
    </label>
<?php endif; ?>
<label class="lo-et">Objetivo<input class="fv-input" name="titulo" maxlength="200" value="<?= esc($o['titulo'] ?? '', 'attr') ?>" placeholder="<?= $l['fuente'] === 'lectura' ? 'Vacío: «Acabar» y el libro' : 'Modelar un casco completo' ?>"<?= $l['fuente'] === 'lectura' ? '' : ' required' ?>></label>
<div class="lo-tres">
    <label class="lo-et">Desde<input class="fv-input" name="valor_inicial" type="number" step="any" value="<?= $val($o['valor_inicial'] ?? null) ?>" placeholder="<?= $f ? 'Ahora' : '0' ?>"></label>
    <label class="lo-et">Meta<input class="fv-input" name="valor_meta" type="number" step="any" value="<?= $val($o['valor_meta'] ?? null) ?>"></label>
    <label class="lo-et">Hacia el<input class="fv-input" name="fecha_orientativa" type="date" value="<?= esc($o['fecha_orientativa'] ?? '', 'attr') ?>"></label>
</div>
<p class="ta-ayuda">Todo menos el objetivo es opcional. Con meta se ve el progreso<?= $f ? ', contado solo en ' . esc($f['unidad']) : '' ?>; sin ella, lo marcas tú al cumplirlo.</p>
