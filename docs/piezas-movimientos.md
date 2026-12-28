# Piezas: pantalla «Movimientos de una pieza»

`piezas/existencias/<id>/movimientos` (`ExistenciasController::movimientosDe`, vista `piezas/existencias/movimientos.php`, `piezas-movimientos.css`). Se abre desde «Verlos paso a paso», en el panel Movimientos del stock de la pieza. Solo lee.

## Diseño

Lo más reciente arriba, en tres columnas:

1. **Stock total** después de cada paso, con una barra azul proporcional al máximo que ha tenido la pieza: leídas hacia abajo dan la progresión.
2. **Mariposa.** Entradas en verde hacia la derecha, con el número a la derecha y la información a la izquierda. Salidas en gris hacia la izquierda, con la información a la derecha. Recuento en rojo: número en el centro, lo que marcaba a un lado y lo que había al otro.
3. **Dónde quedó:** hueco, últimas, pendientes y pedido después de ese paso.

El largo del bloque es proporcional a la cantidad. Los traslados van en una fila fina, porque no cambian el total. Foto de la placa o del albarán si la hay.

## Reglas

- `caja` NULL es siempre el único hueco de la pieza, tenga o no `ubicacion_id`.
- Un traslado son dos apuntes seguidos (−n/+n): se enseñan como un solo paso.
- Un recuento es un alta o baja a mano cuya nota empieza por «Recuento», salvo «Recuento de existencias inicial», que es una entrada. Lo que marcaba y lo que había son los de ese sitio, no el total.
- «Cambiada el…» sale si la línea de la placa se tocó después de darla de alta. Solo se conoce la cantidad final.
- Quitar una línea de una placa dada de alta borra su movimiento: aquí no se puede enseñar.

## Por hacer

- Marcar en rojo el tramo donde puede estar el error: desde el recuento anterior, o desde que el stock quedó a cero, hasta el descuadre.
- Al tocar un paso: qué más iba en esa placa o albarán, con la misma familia destacada, y «¿cuántas fueron de verdad?» sin cambiar datos.
