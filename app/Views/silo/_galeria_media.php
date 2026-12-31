<?php /** Visor a pantalla completa de la ficha de carpeta (silo/show). Lo maneja silo-galeria.js. */ ?>
<dialog class="sg-visor" id="sgVisor" aria-label="Foto abierta">
    <div class="sg-lienzo" id="sgLienzo"><?php // Chrome no deja poner un <dialog> a pantalla completa; esto sí ?>
    <div class="sg-fondo" id="sgFondo"></div>
    <div class="sg-escena" id="sgEscena"></div>
    <div class="sg-vcab">
        <button type="button" class="sg-red" id="sgCerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        <div class="sg-vtit"><strong id="sgFecha"></strong><span id="sgCuenta"></span></div>
        <button type="button" class="sg-red" id="sgDatosBtn" aria-label="Datos" title="Datos" aria-expanded="false"><i class="bi bi-info-lg"></i></button>
    </div>
    <button type="button" class="sg-red sg-lado sg-ant" id="sgAnt" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
    <button type="button" class="sg-red sg-lado sg-sig" id="sgSig" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
    <aside class="sg-datos" id="sgDatos" hidden><dl></dl></aside>
    <div class="sg-vpie">
        <div class="sg-vbot">
            <button type="button" class="sg-pil" id="sgCompleto" hidden></button>
            <button type="button" class="sg-pil" id="sgVPase"></button>
        </div>
        <div class="sg-tira" id="sgTira"></div>
    </div>
    </div>
</dialog>
