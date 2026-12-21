<?php /** Diálogo «Llevar a…» (galería y tablero). Lo maneja assets/js/inspiracion.js → llevar(). */ ?>
<dialog class="rc-dialogo" id="inLlevar" aria-labelledby="inLlevarT">
    <form class="fv" method="dialog">
        <h3 id="inLlevarT">Llevar a…</h3>
        <div class="fv-seg in-destinos">
            <button type="button" data-destino="tablero" aria-pressed="true">Tablero</button>
            <button type="button" data-destino="sesion" aria-pressed="false">Sesión</button>
            <button type="button" data-destino="toma" aria-pressed="false">Rodaje</button>
        </div>
        <label class="rc-campo"><span data-rotulo></span><select class="rc-sel" name="id"></select></label>
        <label class="rc-campo" data-hijo><span></span><select class="rc-sel" name="hijo"></select></label>
        <label class="rc-campo" data-nombre><span>Nombre del tablero nuevo</span><input class="fv-input" name="nombre" maxlength="120"></label>
        <p class="rc-ayuda"></p>
        <div class="rc-dialogo-pie">
            <button type="button" class="fv-btn" data-cancelar>Cancelar</button>
            <button type="submit" class="fv-btn fv-btn-pri">Llevar</button>
        </div>
    </form>
</dialog>
