# Forja: primero una buena base, luego las funciones (para pulir)

## Fase 1. Censo de todos los discos (solo lectura)
- **La lista de discos sale del propio censo:** los montas de uno en uno, en cualquier orden. Forja le da a cada uno un nombre corto (F-01, F-02…) para que le pegues una etiqueta.
- Al conectar un disco, el comando te hace una sola pregunta, con texto libre: **«¿Qué es y qué debería tener?»**. Por ejemplo: «copia del de RAW 2022, creo que le falta diciembre». Se puede dejar en blanco.
- Lo que dices se guarda aparte de lo que se encuentra, y al final sale la comparación: coincide, falta o sobra. Tu nota orienta, pero nunca cuenta como copia comprobada.
- Tras cada disco te dice qué hay, qué parte ya había visto en otro y si parece copia de alguno. Se reconoce por su número de serie, no por la letra.
- De cada archivo: ruta, tamaño, fechas y una **huella rápida** (un trozo del principio y otro del final). Así no hay que volver a pasar los discos para buscar duplicados.
- Se puede cortar y seguir. Si un archivo no se puede leer, queda apuntado: puede ser un disco que empieza a fallar.
- La lista completa vive en una base de datos en tu PC, con copia en otro disco. Trackbitos recibe el resumen por carpetas y discos, para no cargar Hostinger.
- Se prueba primero con H:, que es pequeño.

## Fase 2. Cruce y mapa
- Cruce con **todos** los catálogos: los generales de R: y los de cada PRAW. Si hay varias versiones de uno, cuenta la más reciente.
- Cada carpeta queda como: localizada, en el catálogo pero sin encontrar, o en disco sin catalogar.
- **Copia o duplicado:** si está en un disco de copia es una copia; si se repite en un disco de trabajo o de volcado es un duplicado.
- Papel de cada disco: trabajo, volcado, copia o Silo. Forja lo propone por su contenido y tú lo confirmas.
- Resultado: dónde está cada cosa, cuántas copias tiene y cuánto ocupa. **Lo que solo está en un sitio sale lo primero.**

## Fase 3. Poner a salvo y cribar
- Antes de borrar nada: segunda copia de los catálogos y de todo lo que se queda y solo está en un disco.
- **Recuerdos, familia, eventos y viajes quedan protegidos:** no aparecen en la criba.
- **Nunca se descarta una sesión entera:** se quita lo que sobra dentro de ella. Si fuera a quedarse sin ningún bruto, Forja se para y avisa.
- **Fotos:** las marcas como rechazadas en Lightroom o Capture One, donde ya las ves bien. Forja lee esas marcas y las aplica en todas las copias.
- **Vídeo:** no tiene catálogo con marcas, así que hace falta una pantalla sencilla en tu PC con fotogramas de cada clip para marcar qué sobra.
- Orden: primero las sesiones donde más se libera, con los GB a la vista.
- Pistas para decidir: sin revelar, sin estrellas, sin exportar y sin resultado en Silo. Son pistas, no decide el programa.
- Aviso especial en encargos y en stock: conviene conservar el RAW de lo vendido o entregado, y los permisos de modelo.
- Lo rechazado no se borra: pasa a una carpeta de cuarentena en el mismo disco. Se vacía cuando tú digas, tras comparar los archivos enteros y no solo la huella.
- Lo descartado se quita **de todas sus copias**, también en iDrive y Amazon Photos. Si no, vuelve a aparecer. En la nube lo harías a mano, con una lista.
- Lo retirado saldrá como «falta» en Lightroom o Capture One. Forja da la lista para quitarlo también allí.

## JPG y vídeos finales que ya están en Silo
- Cuando un resultado está a salvo en Silo, su copia en la carpeta `RW` sobra. **La buena es la de Silo.** En `RW` quedan los brutos, el catálogo y el proyecto, que permiten volver a exportar.
- **Nunca se empareja solo por el nombre.** Una foto se reconoce por su número de cámara y su fecha de captura; que sea el mismo archivo, comparándolo entero.
- **Idéntico:** mismo contenido en Silo. Se puede retirar.
- **Misma imagen, otras etiquetas:** se compara la imagen sin sus datos internos y cuenta como la misma foto. A Silo va mejor la etiquetada, pero no es obligatorio: si ya está sin etiquetas, vale y no se avisa. Al meter una sesión nueva se propone `00 [RENDER FINAL]`.
- **Otra versión, peor o derivada** (redimensionada, para redes): se propone retirar, con las dos a la vista.
- **Otra versión, mejor o más nueva en RW:** aviso. Silo tiene la pequeña o la antigua; primero se decide cuál es la buena y se cambia en Silo.
- **No está en Silo:** no se toca.
- Condiciones para retirar: la de Silo está en el Maestro y al menos en una copia USB comprobada, y el RAW de esa foto existe.
- **Los TIFF son retoques de Photoshop** (Capture One no le pasa el RAW, le pasa un TIFF). Cuentan como originales: protegidos, con dos copias, junto a su RAW y sin moverlos, porque el catálogo los enlaza.
- De una foto retocada, el JPG solo se retira si su TIFF existe: volver a exportar desde el RAW perdería el retoque.
- Si un RAW sale rechazado en la criba pero tiene TIFF, Forja avisa: alguien se molestó en retocarlo.
- No entran: JPG hechos por la cámara sin RAW, PSD, permisos de modelo y moodboard.
- Lo retirado pasa por cuarentena, como en la criba. Forja guarda qué archivo de Silo sustituye a cada uno.
- Necesita el censo de J: y que al cerrar un proyecto se apunte a qué carpeta de Silo fue.

## Fase 4. El flujo nuevo
1. **Entrada:** tarjeta → disco de trabajo rápido y, a la vez, una segunda copia. Hasta comprobar las dos, no se formatea la tarjeta.
2. **Trabajo:** carpeta `RW` con sus 16 subcarpetas y número dado por la web (el script actual puede repetirlo al cambiar de disco).
3. **Cierre:** criba de la sesión, resultado final a Silo y proyecto entero a **volcado + copia**.
4. **Limpieza:** el disco de trabajo se vacía solo de lo que ya está comprobado en los dos, y con tu sí.
- Al mover un proyecto cambia su ruta: el catálogo viaja dentro del PRAW, y Forja avisa si hay que volver a enlazar en Lightroom, Capture One o DaVinci.

## De `00 [RENDER FINAL]` a Silo, aunque no se termine a la vez
**Decidido:** lo que ya está en Silo no crece. Lo que se termina después entra como carpeta independiente, con su número, enlazada al mismo RW.

**Casos**
1. **Todo acabado a la vez:** una sola carpeta, `(Fotos + Vídeos)` o lo que toque.
2. **Vídeos o montajes posteriores:** carpeta nueva, con la fecha de la sesión.
3. **Montaje para otro cliente o de varias sesiones:** carpeta nueva, enlazada a uno o a varios RW.
4. **Ya separado en Silo:** se queda así y se enlaza (danza de Jeno: `260320` y `260405`).
5. **Corrección de algo que ya está:** en la misma carpeta; se ven las dos versiones y eliges.
6. **Cuatro fotos olvidadas:** a la misma carpeta, si caben en su USB. Si no, carpeta nueva.
7. **Versiones para redes:** se quedan en `EXPORT`.
8. **Quitar algo de `00 [RENDER FINAL]`:** en Silo no se borra nada.

**Cómo se hace**
- Lo de la primera vez, suelto en `00 [RENDER FINAL]`. Lo posterior, en una subcarpeta suya (`00 [RENDER FINAL]\Montaje`), que se mete con `silo --nueva`.
- Después, Forja recordará qué subcarpeta fue a qué número y enseñará juntas las carpetas del mismo RW.

## Silo: no recopiar lo ya copiado (sin programar)
**Decidido:** un año o una categoría puede quedar repartido en varios USB. Para ver las cosas ya está la web.
- Lo copiado se queda en su USB. «Recalcular reparto» solo coloca lo pendiente.
- Si algo nuevo no cabe donde va su año, continúa en otro USB con sitio: primero uno que ya siga ese año, luego uno vacío.
- Si una carpeta crece y deja de caber, se mueve solo esa carpeta.
- Una carpeta nunca se parte entre dos USB.
- Reordenarlo todo será un botón aparte, que antes dice cuántos GB habría que copiar.
- Unidades y la ficha dirán en qué USB está cada carpeta, y los años que continúan en otro.
- Vale igual para la copia por año y la copia por categoría.
- Primero en local, comparando el reparto de antes y el de después con los datos reales.

## Copias pendientes (se hacen al acabar el censo)
- **Catálogos de Lightroom y Capture One: esenciales.** Guardan muchas horas de trabajo. En cada disco antiguo, original y copia, habrá una copia al día del catálogo que le corresponde.
- Antes, decidir cuál es la versión buena de cada uno: la más reciente no siempre es la más completa. Se abre y se comprueba.
- Va en una carpeta aparte y con fecha; no sustituye a la que haya. Se copia con el programa cerrado y entero, con sus archivos auxiliares.
- Cuando se edite un catálogo, Forja avisará de qué copias se han quedado atrás.
- **`RAW24-/VID24-` → `BKRAW24-/BKVID24-`:** 195 archivos de foto y vídeo (7,6 GB) que solo están en el original.
- Los catálogos recientes están en `R:\Escritorio\CATALOGOS DE LIGHTROOM Y CAPTURE ONE` (LR 2024: agosto de 2026, 182 MB). Los que llevan `RAW24-` y su copia son de mediados de 2024, 54 y 51 MB: no sirven como origen.

### Lista para que todo esté en dos discos (2027-01-02, sin empezar; cada copia necesita su sí)
1. **J: por debajo de 45-50 °C** antes de copiar. Estaba a 50 en reposo.
2. **H: → J:** `RAWS 2026` salvo la sesión de danza, que ya está en `RAW25-` y J:; `RENDERS VHS`; y el `19-07-1992 Cumple.mp4` suelto en el escritorio de R:. 134 GB. **Hecho y comprobado el 2027-01-02**, en `J:\_FORJA`.
3. **R: → J:** solo lo esencial de la versión actual de cada catálogo general (bases, ajustes y máscaras; sin vistas previas, cachés ni versiones antiguas) y las bases de DaVinci. 7 GB. **Hecho y comprobado el 2027-01-02**, en `J:\_FORJA\SSD 2`. Repetir cuando se edite.
4. El catálogo de Lightroom de `RAW-23/VID-22` no hace falta: tiene el mismo contenido que el de R:.
5. **`RAW-23/VID-22` → `BKRAW-23`:** 372 ediciones más nuevas (13,8 GB; libres 34). La versión vieja se aparta en una carpeta con fecha, no se pisa. **Hecho y comprobado el 2027-01-02**; las viejas están en `_VERSIONES ANTERIORES 2027-01-02` de `BKRAW-23`.
6. **`RAW24-/VID24-` → `BKRAW24-/BKVID24-`:** lo que no está en ningún otro disco, 8,2 GB sin las vistas previas de Lightroom. **Hecho y comprobado el 2027-01-02:** 976 archivos, 7,51 GB. Con esto, todo lo de Forja está en dos discos.
7. **Comprobar** cada copia comparando los archivos enteros y volver a censar J:, `BKRAW-23` y `BKRAW24-`.

## Más adelante
- «Me llevo el SSD», portadas, avisos en Tareas, entregas y permisos de modelo. Aspecto, como la simulación.

## Un solo criterio de nombres (después del censo, antes del flujo nuevo)
- Ahora conviven `PRAW…`, `RW…`, `0000000 PRJ…` y tres carpetas con el número `RW260000`. El script de crear sigue buscando `PRAW`, así que no ve las `RW`.
- Mismo formato que Silo, con prefijo: `RW260014 20261127 Stock, tema (contenido), lugar, personas`. El número lo da solo la web y nunca se repite.
- El censo acepta cualquier nombre y reconoce las carpetas por sus archivos. Renombrar no estropea el censo, pero **sí puede romper enlaces** de Capture One, Lightroom y DaVinci.
- Por eso se renombra una sola vez, con lista previa de antes → después, y comprobando que cada catálogo y proyecto abre.

## VHS: un tipo de proyecto propio
- No sale de una cámara: cinta digitalizada → restauración → montaje → resultado. Necesita otra plantilla de carpetas.
- Propuesta: un único proyecto VHS con `Originales digitalizados`, `Restauración`, `Proyecto DaVinci`, `Recursos` y `Renders`, y dentro una carpeta por cinta.
- Los originales digitalizados son recuerdos: protegidos, fuera de la criba y con dos copias.
- Cada render terminado pasa a Silo como Recuerdos, con la fecha de lo grabado y no la del render.

## Reglas
- Lo antiguo no se renombra ni se reordena: los catálogos dependen de la ruta. Solo lo nuevo usa el prefijo de Forja `RW`.
- Silo sigue siendo solo para resultados, con sus propios discos. `260038` de Silo y `RW260038` son cosas distintas: con `RW` es el bruto, sin nada es el resultado. El enlace entre los dos lo guarda Forja, no el número.
- Tablas `forja_*` propias, enlazadas con Sesiones y Silo. Las migraciones del chat se descartan.

## Decidido
- La lista de discos la hace el censo. Las sesiones se conservan todas; solo se criba su contenido.
- Prefijo definitivo: `RW`, corto y distinto de Silo. Las `PRAW` ya existentes se reconocen igual y se renombran una sola vez, al final.
- H: será el disco de trabajo. Tiene 325 GB y 66 libres, así que solo llevará las sesiones en curso.
- H: se censa el primero, para ver qué se puede pasar a volcado cuanto antes. No se saca nada hasta tener dos copias comprobadas.

## Por decidir, sin prisa
1. Discos de volcado y copia: se eligen con el censo hecho, sabiendo cuánto hay y cuánto sobra.
2. ¿Cuánto dura la cuarentena? Propongo 60 días.
