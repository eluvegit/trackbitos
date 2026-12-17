<?php /** Diálogo único para mover un enlace de grupo. @var array $grupos todos, por id */ ?>
<dialog class="rc-dialogo" id="erMover">
    <form method="dialog" class="fv">
        <h3>¿Dónde va este enlace?</h3>
        <label class="rc-campo"><span>Grupo</span>
            <select class="rc-sel" id="erMoverA">
                <?php $tema = null; foreach ($grupos as $g): ?>
                    <?php if ($g['tema'] !== $tema): ?><?= $tema !== null ? '</optgroup>' : '' ?><optgroup label="<?= esc($g['tema'], 'attr') ?>"><?php $tema = $g['tema']; endif; ?>
                    <option value="<?= (int) $g['id'] ?>"><?= esc($g['nombre']) ?></option>
                <?php endforeach; ?><?= $tema !== null ? '</optgroup>' : '' ?>
            </select>
        </label>
        <div class="rc-dialogo-pie">
            <button type="button" class="fv-btn fv-btn-peligro" data-mover-quitar style="margin-right:auto">Quitar de este grupo</button>
            <button class="fv-btn" value="no">Cancelar</button>
            <button type="button" class="fv-btn fv-btn-pri" data-mover-ok>Mover aquí</button>
        </div>
    </form>
</dialog>
