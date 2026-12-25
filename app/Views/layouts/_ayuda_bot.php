<?php /* Estilo y botones de copiar de las ayudas del bot: braintogram/ayuda y piezas/ayuda_bot */ ?>
<style>
    .ab-rej { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 16px; align-items: start; }
    .ab-dos { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 28px; }
    .ab .fv-panel { scroll-margin-top: 80px; min-width: 0; }
    .ab-modo { color: var(--fv-text-3); font-size: 12px; }
    .ab-que { margin: 0 0 12px; font-size: 14px; color: var(--fv-text-2); }
    .ab-que b, .ab-notas b { color: var(--fv-text); font-weight: 500; }
    .ab h4 { margin: 20px 0 8px; font-size: 13px; font-weight: 600; color: var(--fv-text); }
    .ab-frases { display: grid; gap: 2px; margin: 0 -8px; }
    .ab .ab-frase { display: flex; align-items: center; gap: 10px; width: 100%; padding: 7px 8px; border: 0; border-radius: 6px; background: none; color: var(--fv-text); font-size: 14px; text-align: left; }
    .ab .ab-frase:hover, .ab .ab-frase:focus-visible { background: var(--fv-hover); }
    .ab-frase span { flex: 1; min-width: 0; }
    .ab-frase .bi { color: var(--fv-text-3); font-size: 13px; }
    .ab-frase.copiada .bi { color: var(--fv-ok); }
    .ab-chat { display: grid; gap: 8px; margin: 14px 0 0; padding: 12px; border-radius: 10px; background: var(--fv-inset); font-size: 13px; line-height: 1.5; }
    .ab-dos .ab-chat { margin-top: 0; }
    .ab-bot, .ab-yo { max-width: 92%; padding: 8px 11px; border-radius: 10px; overflow-wrap: anywhere; }
    .ab-bot { justify-self: start; white-space: pre-line; background: var(--fv-raised); color: var(--fv-text-2); }
    .ab-bot b { color: var(--fv-text); font-weight: 600; }
    .ab-yo { justify-self: end; border: 1px solid var(--fv-border-2); color: var(--fv-text); }
    .ab-notas { list-style: none; margin: 14px 0 0; padding: 12px 0 0; border-top: 1px solid var(--fv-border); display: grid; gap: 7px; font-size: 13px; color: var(--fv-text-2); }
    .ab-resp, .ab-prob { margin: 0; font-size: 13.5px; }
    .ab-resp dt, .ab-prob dt { color: var(--fv-text); font-weight: 500; }
    .ab-resp dd, .ab-prob dd { margin: 0 0 10px; color: var(--fv-text-2); }
    .ab-notas a, .ab-prob a { color: var(--fv-text); text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--fv-text-3); }
    @media (max-width: 900px) {
        .ab-rej, .ab-dos { grid-template-columns: minmax(0, 1fr); }
        .ab-dos { gap: 18px; }
    }
</style>
<script>
document.querySelectorAll('.ab-frase').forEach(function (b) {
    b.addEventListener('click', function () {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(b.dataset.copiar).then(function () {
            var i = b.querySelector('.bi');
            b.classList.add('copiada');
            i.className = 'bi bi-check-lg';
            setTimeout(function () { b.classList.remove('copiada'); i.className = 'bi bi-copy'; }, 1500);
        });
    });
});
</script>
