<?php
/**
 * Común a los visores de fotos de Piezas (foto en grande, cuaderno,
 * referencias de pedidos, captura del laminador, cajas en rejilla):
 *
 *  - .visor-x: botón de cerrar grande, fijo arriba a la derecha y visible
 *    sobre cualquier foto (fondo oscuro + borde claro), respetando el notch.
 *  - El botón «atrás» del móvil cierra el visor en vez de salir de la página.
 *
 * Basta con marcar el visor con data-visor-atras. Si es un modal de
 * Bootstrap se cierra con su API; si es un visor propio (se muestra/oculta
 * con el atributo hidden) se pulsa su botón [data-visor-cerrar] /
 * [data-cj-cerrar] o, si no tiene, se le pone hidden.
 * Se puede incluir varias veces: solo se activa una.
 */
?>
<style>
    .visor-x {
        position: fixed; z-index: 1090;
        top: max(12px, env(safe-area-inset-top)); right: max(12px, env(safe-area-inset-right));
        width: 48px; height: 48px; padding: 0; border: 0; border-radius: 50%;
        display: grid; place-items: center;
        background: rgb(0 0 0 / .6); color: #fff; font-size: 22px; line-height: 1;
        box-shadow: 0 0 0 1px rgb(255 255 255 / .35), 0 4px 14px rgb(0 0 0 / .4);
        cursor: pointer;
    }
    .visor-x:hover, .visor-x:focus-visible { background: rgb(0 0 0 / .8); color: #fff; }
</style>
<script>
(function () {
    if (window.__visorAtras) return;
    window.__visorAtras = true;

    var abierto = null;

    function alAbrir(el) {
        if (abierto) return;
        abierto = el;
        try { history.pushState({ visorAtras: 1 }, ''); } catch (e) {}
    }
    function alCerrar(el) {
        if (abierto !== el) return;
        abierto = null;
        // Cerrado con el botón, Esc o tocando: quita la entrada que pusimos.
        if (history.state && history.state.visorAtras) history.back();
    }
    function cerrar(el) {
        if (el.classList.contains('modal')) {
            bootstrap.Modal.getOrCreateInstance(el).hide();
            return;
        }
        var b = el.querySelector('[data-visor-cerrar], [data-cj-cerrar]');
        if (b) b.click(); else el.hidden = true;
    }

    window.addEventListener('popstate', function () {
        if (!abierto) return;
        var el = abierto;
        abierto = null;
        cerrar(el);
    });

    document.addEventListener('shown.bs.modal', function (e) {
        if (e.target.matches('[data-visor-atras]')) alAbrir(e.target);
    });
    document.addEventListener('hidden.bs.modal', function (e) {
        if (e.target.matches('[data-visor-atras]')) alCerrar(e.target);
    });

    function vigilar() {
        document.querySelectorAll('[data-visor-atras]:not(.modal)').forEach(function (el) {
            new MutationObserver(function () {
                if (el.hidden) alCerrar(el); else alAbrir(el);
            }).observe(el, { attributes: true, attributeFilter: ['hidden'] });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', vigilar);
    else vigilar();
})();
</script>
