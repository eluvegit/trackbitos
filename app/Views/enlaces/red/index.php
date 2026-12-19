<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/** Descubre › Para ti: ofrece lo guardado sin que haya que saber qué buscar. */
use App\Libraries\RedEnlaces;
?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'para_ti', 'pendientes' => $pendientes, 'titulo' => 'Descubre', 'sub' => '<span>Lo que ya tienes guardado y te puede servir ahora.</span>'], ['saveData' => false]) ?>

    <section class="er-pide">
        <form id="erPide">
            <label for="erTexto">¿Qué tienes entre manos?</label>
            <textarea class="fv-input" id="erTexto" name="texto" rows="2" maxlength="2000" placeholder="Cuéntalo como te salga: «estoy montando un reel y el audio suena fatal»"></textarea>
            <div class="er-pide-pie">
                <button type="submit" class="fv-btn fv-btn-pri"><i class="bi bi-stars"></i><span>Dime qué tengo</span></button>
                <span class="er-estado" role="status"></span>
            </div>
        </form>
        <div id="erVivo" hidden></div>
        <div class="er-momentos">
            <span>O sin escribir nada:</span>
            <div class="en-pills">
                <?php foreach (RedEnlaces::MOMENTOS as $k => [$txt, $ico]): ?><a class="en-chip" href="<?= site_url('enlaces/descubre/momento/' . $k) ?>"><i class="bi <?= $ico ?>"></i><?= $txt ?></a><?php endforeach; ?>
            </div>
        </div>
    </section>

    <?php if ($frentes): ?>
        <section class="rc-sec" id="erFrentes">
            <div class="er-cab2"><h2>Para lo que llevas ahora</h2><a href="<?= site_url('enlaces/descubre/frentes') ?>">Cambiar frentes</a></div>
            <div class="en-pills" role="tablist">
                <?php foreach ($frentes as $n => $f): ?><button type="button" role="tab" class="en-chip<?= $n === 0 ? ' on' : '' ?>" data-frente="<?= (int) $f['id'] ?>" aria-selected="<?= $n === 0 ? 'true' : 'false' ?>"><?= esc($f['titulo']) ?></button><?php endforeach; ?>
            </div>
            <?php foreach ($frentes as $n => $f): ?>
                <div class="fv-panel er-panel" role="tabpanel" data-panel="<?= (int) $f['id'] ?>"<?= $n ? ' hidden' : '' ?>>
                    <?php if ($f['informe']): ?>
                        <?= view('enlaces/red/_informe', ['f' => $f, 'items' => $items, 'gruposF' => $gruposF], ['saveData' => false]) ?>
                    <?php else: ?>
                        <p class="er-nada">Aún no he mirado qué tienes guardado para esto.</p>
                    <?php endif; ?>
                    <div class="er-acc">
                        <button type="button" class="fv-btn" data-pensar="<?= (int) $f['id'] ?>"><i class="bi bi-arrow-repeat"></i><span><?= $f['informe'] ? 'Dame otros' : 'Mira qué tengo' ?></span></button>
                        <span class="er-estado" role="status"></span>
                        <?php if ($f['informe_at']): ?><small><?= esc(enl_hace($f['informe_at'])) ?></small><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="rc-sec" id="sabias">
        <div class="er-cab2"><h2>¿Sabías que tienes esto?</h2><a href="<?= site_url('enlaces/descubre?otra=' . ($vuelta + 1)) ?>#sabias">Enséñame otros</a></div>
        <div class="er-rejilla tres"><?php foreach ($sabias as $g) echo view('enlaces/red/_grupo', ['g' => $g, 'conTema' => true], ['saveData' => false]); ?></div>
        <?php if ($cruce): ?><?= view('enlaces/red/_cruce', ['c' => $cruce, 'items' => []], ['saveData' => false]) ?><?php endif; ?>
    </section>
</div>
<?php $this->endSection(); ?>
