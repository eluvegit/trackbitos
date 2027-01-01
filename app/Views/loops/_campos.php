<?php
/** Los datos de un loop. $l = null al crear. $journal = tareas con las que se puede conectar, por categoría. */
use App\Libraries\LoopsServicio as L;

$k     = $l['id'] ?? 'nuevo';
$u     = $l['unidad'] ?? 'horas';
$otra  = ! in_array($u, L::UNIDADES, true);
$fte   = (string) ($l['fuente'] ?? '');
$queda = $l === null || $l['quedan'] === null || $l['meta'] === null ? '' : ($l['horas'] ? intdiv((int) $l['quedan'], 60) . ($l['quedan'] % 60 ? sprintf(':%02d', $l['quedan'] % 60) : '') : $l['quedan']);
?>
<label class="lo-et">Nombre<input class="fv-input" name="nombre" maxlength="150" required value="<?= esc($l['nombre'] ?? '', 'attr') ?>" placeholder="Repasar el correo"></label>
<label class="lo-et">Lo cuenta
    <select class="fv-input" name="fuente" data-fuente>
        <option value="">Yo, a mano</option>
        <optgroup label="Se cuenta solo desde">
            <?php foreach (L::FUENTES as $x => $f): ?><option value="<?= $x ?>"<?= $x === $fte ? ' selected' : '' ?>><?= esc($f['nombre']) ?></option><?php endforeach; ?>
        </optgroup>
        <?php foreach ($journal as $categoria => $tareas): ?>
        <optgroup label="Journal · <?= esc($categoria, 'attr') ?>">
            <?php foreach ($tareas as $t): $x = 'journal:' . $t['id']; ?><option value="<?= $x ?>"<?= $x === $fte ? ' selected' : '' ?>><?= esc($t['title']) ?></option><?php endforeach; ?>
        </optgroup>
        <?php endforeach; ?>
    </select>
</label>
<fieldset class="lo-uni" data-si="mano">
    <legend class="lo-et">Se cuenta en</legend>
    <?php foreach (L::UNIDADES as $x): ?>
        <label><input type="radio" name="unidad" value="<?= $x ?>"<?= $x === $u ? ' checked' : '' ?>><span><?= $x ?></span></label>
    <?php endforeach; ?>
    <label><input type="radio" name="unidad" value=""<?= $otra ? ' checked' : '' ?>><span>otra</span></label>
    <input class="fv-input" name="otra" maxlength="30" value="<?= $otra ? esc($u, 'attr') : '' ?>" placeholder="correos, enlaces…" aria-label="Otra unidad, en plural">
</fieldset>
<label class="lo-et" for="loQ<?= $k ?>" data-si="meta">Cuánto queda (opcional)</label>
<input class="fv-input lo-queda" data-si="meta" id="loQ<?= $k ?>" name="quedan" value="<?= esc($queda, 'attr') ?>" placeholder="Tu meta o lo que hay pendiente">
