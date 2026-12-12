# Silo — ingesta y propagación (pendiente de desarrollar)

Diseño acordado en conversación, 2026-09-03. Nada de esto está implementado todavía
más allá de lo que se indica en "Estado actual del código".

## Idea del sistema

Silo cataloga y respalda fotos/vídeos organizados en **carpetas** (cada carpeta = una
"pieza": un ID de negocio + fecha + clasificación semántica). El respaldo vive en
**unidades físicas** (discos, USB) organizadas en tres niveles:

- **Nivel 1 — Maestro**: uno o varios discos que son la fuente de verdad del contenido.
- **Nivel 2 — Año**: copia repartida por año.
- **Nivel 3 — Temática**: copia repartida por categoría.

El sistema son **dos procesos** — **ingesta** (Maestro → base de datos) y **propagación**
(base de datos → copias físicas de nivel 2 y 3) — y **la web es la coordinadora y la
presentación**: tiene el catálogo autoritativo, calcula el trabajo, muestra estado,
diffs y alertas, y pide aprobación humana. La web **no** es donde se introducen datos de
contenido; eso entra por ingesta.

### Reparto de responsabilidades

El acceso a disco lo hace un programa aparte, **el agente `.py`**, que hablamos por API
con la web. El `.py` es un **ejecutor**: no decide nada, pregunta a la web qué hacer, lo
hace y reporta.

Regla: **lo que toca bytes o disco va al `.py`** (tiene la CPU y el acceso al sistema de
ficheros); la web solo decide y presenta.

| Web (cerebro) | Agente `.py` (potencia + acceso a disco) |
|---|---|
| Catálogo autoritativo (MySQL) | Recorrer árboles (`os.scandir`), `stat`, hashing |
| Plan de propagación y análisis de cascada | Copiar / mover / borrar ficheros |
| Generar el manifiesto **esperado** de cada unidad | Escribir los ficheros de control en la raíz de cada unidad |
| Recibir el *delta* y calcular acciones | **Diff local**: baja el manifiesto esperado, lo compara con su escaneo, sube solo el delta |
| Cola de tareas, resúmenes, aprobación humana, alertas | Ejecutar la lista de acciones aprobada y reportar progreso |
| Generar el volcado de BD que se guarda en cada unidad | Copiar ese volcado a la raíz de las unidades tocadas |

El **diff local en el `.py`** es deliberado: menos datos por la API y usa su CPU. La web
solo recibe un changeset pequeño.

## Las tres fases

### Fase 0 — Alta de unidades físicas

Antes de nada, cada disco/USB se registra en `silo_unidades`: nivel, número de orden,
etiqueta, `identificacion_fisica` (nº de serie, etiqueta del volumen, marca/modelo,
color, dónde está guardado…), capacidad, y su fichero de control `.silo_unit.json` que
se copia en la raíz del disco para identificarlo y seguirlo.

"Mi PC" es la pantalla de este mapa: unidad definida → disco físico real. Solo interesa
**reconocer** cada unidad (etiqueta, capacidad, identificación física), **no** su
contenido — nada de "tiene N piezas".

### Fase 1 — Ingesta del Maestro

El `.py` escanea **solo el primer nivel** del root del Maestro (las carpetas-pieza
cuelgan directas de la raíz, no hay contenedores de año/temática por encima), calcula
`hash` + `tamaño` + `mtime` + **timestamp de captura** (EXIF `DateTimeOriginal` en
fotos, fecha del contenedor en vídeos) por fichero, y sube un lote por carpeta:
`{ nombre_carpeta, ficheros: [{ ruta_relativa, tamano, hash, mtime, capturado_en }] }`.

La web mete cada lote por `SiloIngestaService::ingestarCarpeta()` (ya existe): parsea el
nombre de carpeta → pieza + atributos + ubicación.

Resultado: el catálogo en BD refleja lo que hay en el Maestro.

#### Contrato de entrada — cómo es el Maestro

No hay modo de migración: el contenido entra **ya bien puesto**, el `.py` solo lee. En el
root del Maestro hay carpetas-pieza consecutivas ya organizadas; **lo demás puede ser
material no trackeable** y se ignora.

**Qué se ingesta**: una entrada del root es carpeta-pieza si su nombre casa el patrón
`<id> <YYYYMMDD|sinfecha> <categoría>[, elems…]` (primer token = ID de negocio, segundo =
fecha o `sinfecha`).

**El ID lo pone el usuario a mano** al crear la carpeta — formato `AAnnnn` (2 dígitos del
año del contenido + 4 correlativos que reinician cada año, ej. `260001`). El `.py` lo lee
del nombre tal cual (`SiloService::parsearNombreCarpeta()`): **no acuña IDs ni renombra
carpetas**.

**Campos fijos por posición (2026-09-05)**: tras la categoría (posición 1, antes de la
primera coma), el resto de la lista de comas tiene un orden fijo — posición 1 = tema,
posición 2 = lugar, de la 3 en adelante = personas (todas las que haga falta). Así el
escáner clasifica solo, sin que nadie etiquete nada a mano. Un campo que no aplica se
salta dejando el hueco vacío entre comas (coma doble) para no desplazar los siguientes:

```
260099 20070101 Recuerdos, , Sevilla, Ana, Luis
                           ^ tema vacío   ^lugar  ^personas
```

`SiloService::clasificarElementosPorPosicion()` aplica esta regla;
`SiloIngestaService::ingestarCarpeta()` la usa para dar de alta tema/lugar/personas como
atributos reales (antes: todo entraba como `tema` sin distinción). El nombre de carpeta es
la fuente de verdad también en la reingesta: si se renombra para corregir la
clasificación, la próxima pasada del agente actualiza categoría y atributos (antes solo se
tocaban al crear la pieza la primera vez).

Esta regla es nueva: los nombres ya existentes en disco no se escribieron pensando en
posiciones fijas, así que al reingestarlos muchos elementos quedan mal clasificados
(nombres de persona leídos como tema/lugar) hasta que se renombren las carpetas en disco
siguiendo el orden de arriba.

- `silo_contador` pasa a ser **espejo**: en cada ingesta se ajusta al ID más alto visto
  por año, para que el alta manual de la web (que sí usa el contador) nunca reparta un
  número ya usado en disco.
- La ingesta **avisa si dos carpetas comparten ID** (va al informe de eventos).
- El ID en el nombre es el ancla carpeta↔pieza; mientras no se cambie, se puede editar el
  resto del nombre (reclasificar) sin que se cree una pieza duplicada.
- El correlativo por año da, de propina, **el orden de alta** visible en cualquier
  explorador (las carpetas de un año ordenan por el número).

**Qué se salta** (por cualquiera de estos motivos):

- **Prefijo de ignorar**: el nombre empieza por `_`, `.` o `~` (carpetas de trabajo,
  borradores, RAW sin editar; `.` ya es oculto).
- **Lista negra**: nombres exactos en el `config.json` del `.py` (`"Descartes"`,
  `"Sin revisar"`, …).
- **No parece pieza**: el nombre no casa el patrón (sin ID / sin token de fecha), o la
  entrada del root es un fichero suelto en vez de una carpeta.

**Nada silencioso**: el resultado de la ingesta trae un **informe de lo no trackeado**
(nombre + motivo: prefijo / lista negra / no-parece-pieza), y la web lo muestra como
referencia para que el usuario lo revise. No bloquea la ingesta, es informativo.

#### Contrato de entrada — cómo son las carpetas

- Dentro de una carpeta-pieza: **ficheros sueltos, sin subcarpetas**. Fotos y vídeos
  mezclados, con sus nombres de cámara.
- **Los vídeos llevan el prefijo `+`** en el nombre (`+MVI_0042.mp4`); las fotos no se
  tocan. `+` ordena antes que dígitos y letras, así que en cualquier visor externo
  (explorador, tele por USB) **los vídeos salen primero** y luego las fotos, cada grupo
  en orden de nombre de cámara (≈ orden de disparo). Es el objetivo real: que el Maestro
  se disfrute fuera de la web sin nada especial.
  - Si en una carpeta se mezclan varias cámaras/móviles, el nombre de cámara deja de ser
    cronológico → se antepone una marca de tiempo compacta tras el `+` /
    (`+20230715-141230 MVI_0042.mp4`). Con una sola fuente no hace falta.
- El `.py` quita el marcador `+` inicial para obtener el nombre real; el tipo (foto/vídeo)
  lo saca de la extensión igual.
- **Ediciones**: no hay convención de nombres para esto. Una foto editada convive con su
  original como dos ficheros normales; si algún día molesta, es un filtro del visor web,
  no una regla de disco.

#### Orden de visualización

- **Fuera de la web** (el fin último): orden alfabético del nombre — por eso el `+`.
- **En el visor web**: mismo criterio para ser consistente — **vídeos primero, luego
  fotos**; dentro de cada grupo, orden por `capturado_en`. Rejilla con carga perezosa,
  pantalla completa secuencial con flechas, vídeos reproducibles en línea, separadores
  por día si la carpeta abarca varios.

### Fase 2 — Propagación lógica (en BD)

Con el catálogo ya en BD, se calcula el reparto de cada "cubo" en unidades de nivel 2
(año) y nivel 3 (categoría en slug): qué pieza va a qué unidad física, creando unidades
nuevas cuando no caben por capacidad. Todo esto primero **en la base de datos**, sin
tocar discos. Lo hace `SiloPropagacionService` (ya existe una primera versión).

**Planificación de Nivel 2 con las unidades ya dadas de alta (2026-09-05)**: a diferencia
de Nivel 3 (una unidad = una categoría, fragmentando con "(2)", "(3)"... si no cabe),
Nivel 2 se planifica aparte porque los USB reales son mucho más pequeños que un año de
contenido completo y conviene **combinar años pequeños en el mismo USB para no
desperdiciar espacio** — pero **nunca fragmentar un año** entre dos unidades. Solo se
combinan años **consecutivos** — nunca 2003 con 2019 en el mismo USB aunque numéricamente
cupieran juntos — para que cada unidad física corresponda a un tramo de tiempo contiguo y
fácil de razonar/buscar.

**No se inventa una capacidad uniforme**: el reparto usa únicamente las unidades de
Nivel 2 que el usuario ya dio de alta a mano en `/silo/unidades` (con su capacidad real,
que puede ser distinta en cada una), en el orden en que se registraron (`numero` ASC).
Corrección de rumbo 2026-09-05 sobre el primer intento (que sí asumía una capacidad
uniforme pedida por formulario): eso no reflejaba los USB que el usuario realmente tiene.

- `SiloPropagacionService::calcularPlanNivel2()` — cálculo puro (no toca BD): suma bytes
  por año (`silo_piezas`, agrupado por `YEAR(fecha)`, "sin fecha" entra en el mismo
  recorrido como año `0`, sin trato especial) y asigna a cada unidad un tramo de años
  consecutivos. Desde 2026-10-19 **no** rellena en orden de alta: busca (programación
  dinámica exacta sobre año × unidades usadas) el orden de unidades que, por prioridad,
  (1) deja menos bytes pendientes, (2) obliga a recopiar menos (un año ya copiado en un USB
  prefiere quedarse en él) y (3) deja menos huecos (mínima capacidad total de las unidades
  usadas; las sobrantes quedan enteras libres). Con más de 12 unidades vuelve al relleno en
  orden de alta. Tres estados por tramo: `ok`, `excede` (el año no cabe entero en ninguna
  unidad — hace falta una de más capacidad solo para eso; ya no se mete a la fuerza en una
  unidad, queda pendiente) y `sin_unidad` (cabría, pero no queda unidad libre — hace falta
  dar de alta más).
- `SiloPropagacionService::aplicarPlanNivel2()` — materializa el cálculo **sobre las
  unidades ya existentes**: no borra ni crea ninguna (a diferencia del primer intento), así
  que identificación física/ruta de montaje/etiqueta puestas a mano se conservan siempre.
  Solo reconstruye `silo_unidad_buckets` y las ubicaciones de copia 2. Los años en
  `sin_unidad` se quedan sin ubicación de copia 2 hasta que haya sitio. Nota: la `etiqueta`
  de una unidad NO se toca ni se sugiere — si el usuario le puso un nombre por años (como
  hicieron las pruebas iniciales de esta función) y el reparto cambia, la etiqueta puede
  quedar desactualizada respecto al contenido real; el detalle fiable de qué años tiene de
  verdad es siempre `silo_unidad_buckets` (lo que pinta la web), no la etiqueta.
- `php spark silo:planificar-nivel2 [--aplicar]` — sin `--aplicar` es solo un informe; con
  `--aplicar` reconstruye Nivel 2 de verdad. Ya no recibe una capacidad por parámetro.
- Botón "Recalcular reparto" en `/silo/unidades` (junto al título de Nivel 2) — mismo
  `aplicarPlanNivel2()`, con confirmación explícita antes de enviarlo.
- `silo_unidad_buckets` (unidad_id, bucket) — una unidad de Nivel 2 ya no es 1:1 con un
  único año (`silo_unidades.agrupador`, que se queda vacío/legado en las unidades
  combinadas): puede agrupar varios. Nivel 3 sigue usando `agrupador` sin cambios. La web
  (`/silo/unidades`, `/silo/mi-pc`) muestra los buckets de la tabla nueva en vez de
  `agrupador` cuando los hay.

**Reparto de Nivel 3 con varias categorías por unidad (2026-10-19)**: antes una unidad de
Nivel 3 solo recibía la categoría escrita en «Año o categoría»; sin ella no recibía nada
(un disco de 500 GB sin categoría se quedaba vacío). Ahora hay dos tipos de unidad:

- **Con categoría puesta a mano** (`agrupador` relleno): se respeta, solo recibe esa
  categoría, en orden de alta si hay varias (como antes). Esas categorías quedan fuera del
  reparto automático.
- **Automática** (sin `agrupador` y con capacidad): `calcularPlanNivel3()` le asigna
  **varias categorías enteras**, nunca partiendo una entre dos unidades. A diferencia de
  Nivel 2 no hay orden ni tramos consecutivos: es empaquetar categorías en discos. Búsqueda
  exacta (programación dinámica sobre unidad × subconjunto de categorías colocadas, 3^n),
  mismos criterios que Nivel 2: máximo guardado, mínimo a recopiar, mínimos huecos. Con más
  de 12 categorías, de mayor a menor en la primera unidad donde quepa. Sin capacidad no
  entra en el reparto.
- `aplicarPlanNivel3()` reconstruye buckets y ubicaciones de copia 3 **solo de las unidades
  automáticas**, conservando lo ya copiado que sigue en su USB. `repartirCopia3()` (botón
  "Recalcular reparto" y cambio de categoría de una unidad) lo llama primero y después
  coloca lo pendiente de las categorías puestas a mano.
- `php spark silo:planificar-nivel3 [--aplicar]` — informe / aplicar, como el de Nivel 2.
- Una ingesta nueva (`propagarPieza()`) va a la unidad que ya tenga su categoría si cabe;
  una categoría nueva queda pendiente hasta el próximo "Recalcular reparto".

- Cuando exista Fase 3, un recálculo que reasigne piezas a otra unidad implicará mover
  ficheros de verdad, así que a partir de ahí debería pasar por el flujo de reorganización
  con aprobación humana (más abajo), no ser una reconstrucción libre como ahora.

### Fase 3 — Propagación física

La web pide **conectar cada unidad estipulada** y, unidad a unidad, el `.py` vuelca a
disco lo que la BD dice que le toca. Al terminar con una unidad, el `.py` reescribe sus
ficheros de control y su volcado de BD.

**El nombre de carpeta en Nivel 2/3 puede diferir del Maestro** (petición 2026-09-05): la
conexión con la pieza se mantiene por el **ID de negocio**, no por igualdad de nombre
completo — mismo criterio que ya usa `parsearNombreCarpeta()` en Fase 1, pero aquí el ID no
va primero. **Aplicado 2026-10-11** (`SiloService::nombreEnCopia()`, ver "Implementación"
más abajo).

**Convención de nombre en Nivel 2/3 — fecha primero, ID al final entre corchetes**:

```
Maestro:    260015 20030603 Recuerdos, University Day, yo, de la universidad
Copia año:  20030603 Recuerdos, University Day, yo, de la universidad [260015]
```

**Fecha siempre a 8 cifras (2026-10-19)**: si el Maestro solo tiene mes o año
(`202308`, `2023`), en la copia se completa con `00` (`20230800`, `20230000`). El
Explorador de Windows ordena los números por valor, y un `202308` suelto salía antes que
cualquier `2007…`. Lo ya copiado con el nombre viejo queda como `renombrar_copia` al pulsar
"Recalcular reparto" (o `spark silo:propagar`) y se aplica con `silo --renombrar`.

Con la fecha en primera posición, el propio explorador de archivos (Windows/Finder, orden
alfabético normal) ordena las carpetas de una unidad Año/Temática cronológicamente sin que
el usuario tenga que reordenar nada a mano ni pasar por la web — al contrario que el
Maestro, donde el ID va primero a propósito porque ahí sí importa el orden de alta (plan
Silo, sección "Contrato de entrada"). El ID se mueve al final entre corchetes (no una coma
más, para no parecer un campo de personas) — sirve solo para que Fase 3 reconcilie por ID
al escanear esa unidad, nunca para ordenar. Requiere su propio parseo en Fase 3 (buscar el
`[AAnnnn]` final con una regexp), independiente de `parsearNombreCarpeta()` (que asume el
ID en primera posición y es específico del Maestro).

### Implementación (2026-10-11): `silo --copiar` / `silo --renombrar`

- **Destinos**: USB de nivel 2 (año) y 3 (categoría), y **espejos del Maestro** — unidad
  de nivel 1 con `silo_unidades.espejo_de` apuntando al Maestro que copia (se elige al dar
  de alta/editar la unidad en `/silo/unidades`). Un espejo lleva los **mismos nombres** que
  el Maestro, en la raíz, sin cubos; no se escanea ni se ingesta (la API lo rechaza) y no
  tiene filas propias en `silo_ubicaciones`: está al día si su `hash_origen` es el
  `hash_indice` actual del Maestro.
- **Clave = ID de negocio**. El agente escanea el disco destino (raíz y un nivel por debajo
  para los cubos), saca el ID de cada carpeta (`[AAnnnn]` al final en Copia 2/3, primer
  token en un espejo) y lo cruza con el plan que le da la web (`SiloCopiaService::plan()`).
  El Maestro es el único que decide el nombre: si la carpeta con ese ID está con otro nombre
  o en otro cubo de la misma unidad, se **renombra/mueve en el sitio** sin copiar nada.
  Dentro de cada carpeta, un fichero que falta pero tiene una pareja sobrante con el mismo
  tamaño y fecha (renombrado en el Maestro, p. ej. al añadirle el `+`) también se renombra.
- **Copia**: solo lo que falta o cambió (tamaño, o fecha con ±2 s y ±1 h de tolerancia por
  FAT/exFAT y el cambio de horario), del Maestro (por `config.json` o por su
  `.silo_unit.json`) a una carpeta `*.silo_tmp` que se renombra al terminar — una copia
  interrumpida se retoma. Si el fichero del Maestro no casa con la BD, error: hay que
  escanear el Maestro antes.
- **Pedir el USB**: `silo --copiar` lista las unidades con trabajo y las va pidiendo de una
  en una ("Conecta Nivel 2 #1 «A64-1» [2001-2011] y pulsa Enter"). Las reconoce por su
  `.silo_unit.json` (un USB nuevo se da de alta antes con `silo --alta`, ver "Estado
  actual del código"). Al terminar cada una: manifiesto, `.silo_unit.json` y réplica del catálogo.
- **Sobrantes** (carpetas cuyo ID ya no le toca a esa unidad, ficheros que ya no están en
  el Maestro): se avisan (`copia_sobrante` en `/silo/avisos`) y solo se borran con
  `--purgar` (pide escribir BORRAR).
- **Estado en BD**: `silo_ubicaciones.copiado_en` (NULL = por copiar o a revisar; la
  ingesta lo vacía cuando cambian los ficheros de la pieza en el Maestro). Mientras una
  copia no se ha hecho, un renombrado en el Maestro corrige su `ruta_relativa` directamente;
  ya copiada, encola `renombrar_copia`/`mover_copia`, que el agente cierra al aplicarlo.
  `aplicarPlanNivel2()` conserva las copias ya hechas que siguen en el mismo USB.
- API: `POST silo/agente/destinos`, `unidades/{id}/plan-copia`, `unidades/{id}/resultado-copia`.

## Detección de cambios

Objetivo: al conectar una unidad, verificar rápido si su contenido coincide con lo que
la BD espera, y detectar drift. La clave para que sea barato: **nunca abrir un fichero
salvo que haya sospecha concreta.** Cuatro niveles, de instantáneo a caro:

### N0 — Identidad (instantáneo)

El `.py` lee `.silo_unit.json` de la raíz y manda `unidad_id` + `hash_indice` +
`bd_version`. La web compara `hash_indice` con el que tiene guardado para esa unidad:

- **igual** → la unidad está tal como la BD la dejó. Fin (salvo verificación periódica).
- **distinto** → o la BD ha avanzado (toca propagar *hacia* esta unidad) o la unidad
  cambió por fuera (toca reconciliar).

### N1 — Manifiesto por `stat`, sin leer contenido (segundos)

Se guarda por unidad un manifiesto `{ ruta_relativa, tamano, mtime, hash }` de cada
fichero que **debería** estar (en BD y en `.silo_manifest.json` en el disco). El `.py`
hace un `os.scandir` recursivo recogiendo solo `(ruta, tamano, mtime)` — **cero
lecturas** — y compara:

- ruta que falta / ruta nueva / **tamaño distinto** → cambio confirmado
- mismo tamaño, **mtime distinto** → *candidato* (mtime no es de fiar), pasa a N2

Un árbol de decenas de miles de ficheros se recorre en segundos porque nunca se abre
nada.

### N2 — Hash dirigido (solo candidatos)

Se hashea **únicamente** la lista de candidatos de N1. Confirma si el contenido cambió
de verdad.

### N3 — Re-hash completo (raro, acción explícita "verificación profunda")

Todo el árbol. Bajo demanda o con cadencia larga (mes / trimestre) como seguro contra
manipulación externa y **bit rot** — importante en un sistema de backup.

### Rollup `hash_indice`

`hash_indice` = hash de la lista ordenada `ruta_relativa:tamano:hash_contenido`. Se
recalcula desde el manifiesto **sin tocar disco**. En el caso normal ("nada ha
cambiado"), tras el `stat`-walk el `.py` reconstruye el rollup y confirma que sigue
igual al de la BD: **una sola comparación** dice "esta unidad diverge" sin diffear nada.

Por qué funciona barato: como el `.py` es **el único que escribe**, tras cada volcado
actualiza manifiesto + rollup de forma atómica. En operación normal N1 no encuentra
candidatos y N2/N3 no se ejecutan nunca. N2/N3 existen solo para interferencia externa y
corrupción silenciosa.

## Proxies / capturas para visualizar carpetas

`silo_proxies` ya existe: hasta **10 fotos + 10 fotogramas de vídeo por carpeta**, para
hacerse una idea de qué hay dentro sin abrir el original. **Implementado 2026-09-26** (plan
cerrado 2026-09-06, quedó pendiente de programar hasta ahora; el número de fotos/vídeo y el
reparto de fotogramas se ampliaron el mismo día tras ver el resultado de la primera pasada
sobre datos reales — muchos vídeos salían con el frame fijo a 1s negro/borroso): reales,
generados por el agente `.py` con `ffmpeg`.

Decisiones acordadas y su implementación:

- **Quién y cuándo**: el `.py` los genera justo después de ingestar cada carpeta
  candidata, dentro del mismo `silo`/`escanear_unidad()` — no un comando aparte.
  `Agente::escaneo()` marca `necesita_proxies: true` en cada `ingestadas[]` cuya pieza
  **no tenga ya ningún proxy real** (`SiloProxyModel::tieneProxiesReales()`: cuenta solo
  `url` bajo `assets/silo/proxies/...`, no los picsum.photos de antes). Sin esto, cada
  pasada normal —que reingesta TODAS las candidatas, no solo las nuevas— regeneraría
  proxies para todo el Maestro en cada `silo`, carísimo. Contrapartida aceptada: sin
  manifiesto/hash (N1-N3) todavía no hay forma de saber que los FICHEROS de una carpeta
  ya proxied cambiaron, así que la "regeneración cuando cambian los ficheros" de la
  decisión original **no está implementada** — toca borrar a mano los proxies de esa
  pieza (`silo_proxies` por `pieza_id`) para forzar que se regeneren en el próximo
  escaneo, hasta que exista el diff de manifiesto.
- **Selección de fotos**: hasta `MAX_PROXIES_FOTO` (10). Sin `capturado_en` por fichero
  todavía (columna pendiente, ver "Añadidos al esquema"), en vez de fecha de captura real
  se usa el **orden alfabético del nombre dentro de la carpeta** como aproximación (mismo
  criterio que ya usa el resto del sistema para ordenar sin datos EXIF), tomando elementos
  **repartidos uniformemente** de esa lista (`_muestra_espaciada()` en `agente.py`).
  Determinista sin necesidad de semilla: mismo fichero de entrada siempre da la misma
  selección, así no baila entre reescaneos.
- **Selección de fotogramas de vídeo**: hasta `MAX_PROXIES_VIDEO` (10) en total, **nunca al
  arranque ni al final** del vídeo (el primer intento fijaba el frame a 1s de metraje y
  salía negro/borroso en muchos vídeos reales — fundidos de entrada, inicialización de la
  cámara). Con la duración real (`ffprobe`) se calculan instantes **interiores**
  (`_puntos_interiores()`: para 1 solo frame, justo la mitad; para varios, repartidos por
  dentro). `_muestra_espaciada()` elige hasta 10 vídeos distintos de la carpeta y
  `_reparto_por_video()` reparte el objetivo de 10 entre ellos lo más parejo posible — si
  hay **menos vídeos que 10** (incluido un único vídeo), a los que hay les toca más de un
  fotograma para completar el objetivo, sacados de instantes distintos del mismo vídeo.
- **Formato**: foto → redimensionada a WebP (lado largo máx. 800 px, aspecto conservado).
  Vídeo → mismo redimensionado sobre el frame elegido; sin WebP animado (se descartó por
  complejidad para la primera versión).
- **Dónde viven**: derivados regenerables, no van en el disco de la unidad. Se sirven como
  assets estáticos en `public/assets/silo/proxies/<pieza_id>/<tipo>-<orden>.webp`
  (nombre determinista: una regeneración futura sobreescribe el mismo fichero, la URL en
  BD no cambia) — gitignored, nunca al repo (contenido personal). `silo_proxies.url`
  guarda la ruta relativa a la raíz pública; las vistas la resuelven con el helper
  `silo_proxy_url()` (`app/Helpers/silo_helper.php`), que también sabe servir tal cual los
  picsum.photos legado hasta que se regeneren.
- **Transporte**: el `.py` sube el binario por la API (`POST
  /silo/agente/piezas/{id}/proxies`, multipart hecho a mano con la librería estándar de
  Python — sin `requests` — ver `api_post_multipart()`); la primera subida del lote de
  una pieza manda `reemplazar=1` para que la web borre antes cualquier proxy previo
  (simulado o de una generación anterior). La web lo coloca en `assets/` y hace upsert de
  la fila de `silo_proxies` por `(pieza_id, tipo, orden)` (`Agente::subirProxy()`).
- **Dependencia nueva**: `ffmpeg` en el PATH de la máquina donde corre el agente (única
  excepción a "sin dependencias fuera de la librería estándar" — decisión ya cerrada
  2026-09-06). Si no está, `agente.py` avisa una vez y sigue escaneando normal, sin
  proxies — nunca rompe el resto del flujo.

Pendiente de decidir: ¿guardar también una copia de los proxies en el Maestro
(`.silo_proxies/` junto a cada carpeta) para poder reconstruir la parte visual de la web
sin re-escanear todo el disco, o aceptar que reconstruir la web = re-generar proxies?

## Réplica de la base de datos en cada unidad

Cada unidad que se toca guarda en su raíz una **réplica del catálogo** (que es el
cerebro). Es una **red de seguridad**: el sistema no depende de ella, sirve para
reestablecer si se cae el servidor.

**Decisión de formato: `mysqldump` comprimido — `.catalogo.sql.gz`.** Más un
`.catalogo.meta.json` pequeño al lado con `{ hash_indice_global, timestamp,
version_esquema (última migración), unidad_origen }`.

Motivo: al ser una red de seguridad que nadie consulta en vivo, se optimiza para
- **escribir rápido**: un dump por streaming, gzip al vuelo;
- **almacenar simple**: un solo blob que el `.py` solo tiene que copiar;
- **reestablecer fiable**: es el esquema exacto, vuelve a MySQL (lo que corre el
  servidor) con un comando y **sin conversor que mantener** ni riesgo de desajuste de
  esquema.

Se descartó SQLite: su única ventaja sería que el `.py` lo consultara offline, pero el
`.py` hace su diff contra el **manifiesto** que baja de la web, no contra el catálogo
entero — así que SQLite no aporta nada aquí y costaría un conversor MySQL→SQLite que hay
que actualizar con cada migración.

El volcado es **solo metadatos** (piezas, ficheros, hashes, ubicaciones, vocabulario,
unidades) — sin binarios —, así que pesa poco aunque haya cientos de miles de ficheros.

Se escribe **una vez por sesión de propagación en cada unidad tocada** (al final, no por
cada operación de fichero).

Restaurar: `php spark silo:restaurar <ruta_al_.sql.gz>` → `gunzip | mysql`. Si al
conectar una unidad su `.catalogo.meta.json` dice una versión **más nueva** que la BD
viva, es una alerta fuerte (el cerebro se perdió o se revirtió) → se ofrece restaurar
desde esa unidad.

## Flujo de reorganización (máquina de estados)

Los cambios en la organización pueden decidirse **a discreción** (el usuario mueve
piezas entre unidades en la web) o **surgir de las unidades** (un escaneo detecta drift).

```
detectado         → la web registra el cambio (silo_eventos)
resumen           → la web calcula y muestra: qué ficheros mover/copiar/borrar,
                    en qué unidades, y qué OTRAS unidades quedan afectadas en cascada
esperando_conexión→ pide conectar las unidades necesarias
aprobación_humana → el usuario ve el resumen de acciones y aprueba
ejecutando        → la web pasa la lista de acciones al .py, que ejecuta y reporta progreso
hecho             → el .py recalcula hash_indice, reescribe .silo_unit.json +
                    .silo_manifest.json + .catalogo.sql.gz; si quedan unidades en
                    cascada, vuelven a esperando_conexión
```

## Varias unidades conectadas a la vez

Soportado.

- La cola de tareas se indexa por `unidad_id` (o `unidades_requeridas[]` para tareas
  multi-unidad, ej. un move A→B).
- El `.py` levanta **un worker por unidad montada** y tira de las tareas de esa unidad.
- La web **serializa solo lo que colisiona** (misma unidad, o conjuntos de unidades que
  se solapan); unidades independientes van en paralelo.
- Una tarea multi-unidad no se vuelve ejecutable hasta que **todas** sus unidades están
  presentes.

## Ficheros de control en la raíz de cada unidad

Todos ocultos (con punto delante) — molestan visualmente si no.

- `.silo_unit.json` — identidad de la unidad (`unidad_id`, nivel, número), `hash_indice`,
  `bd_version`, `ultima_sincronizacion`.
- `.silo_manifest.json` — manifiesto por `stat`: `{ ruta_relativa, tamano, mtime, hash }`
  de cada fichero que debería estar.
- `.catalogo.sql.gz` + `.catalogo.meta.json` — réplica del catálogo y su sello de versión.

## API web ↔ agente `.py` (esbozo)

- `POST /api/silo/agente/handshake` — el `.py` anuncia qué unidades hay montadas ahora
  (mount point + contenido de su `.silo_unit.json`). La web responde con las tareas
  pendientes para esas unidades.
- `GET  /api/silo/agente/tareas` — sondeo de la cola.
- `GET  /api/silo/agente/unidades/{id}/manifiesto` — manifiesto esperado, para el diff
  local.
- `POST /api/silo/agente/tareas/{id}/resultado` — delta de manifiesto, hashes, progreso,
  fin, error.
- `POST /api/silo/agente/piezas/{id}/proxies` — sube (multipart) los proxies generados;
  la web los coloca en assets y actualiza `silo_proxies`.
- Auth: token estático en el `config.json` del `.py` (single-user, sobra).

Modelo de ejecución: el `.py` se lanza cuando el usuario conecta discos (o corre como
demonio de bandeja), hace `handshake`, recibe trabajo, lo ejecuta y reporta. Sin
websockets.

## Añadidos al esquema

- `silo_unidades`: `hash_indice` (promover de `.silo_unit.json` a columna),
  `bd_version_en_disco`, `ultima_verificacion` (además de `ultima_sincronizacion`).
- `silo_ficheros`: `capturado_en` (timestamp de captura EXIF/contenedor, para ordenar la
  visualización), `es_video` derivado o `orden_grupo` (`+` → vídeo primero).
- Manifiesto: ampliar `silo_ficheros` con `mtime` (y `ruta_relativa` por unidad si no
  está), o una tabla `silo_manifiesto (unidad_id, ruta_relativa, tamano, mtime, hash)`.
- `silo_tareas`: cola del `.py` — `tipo`
  (`ingesta_maestro` / `escaneo_rapido` / `verificar_hashes` / `propagar` / `volcar_bd` /
  `generar_proxies` / `restaurar`), `payload`, `unidades_requeridas`, `estado`,
  `aprobada`, `resultado`, `error`, timestamps.
- `silo_eventos`: log para el panel de alertas — drifts detectados y su resolución, el
  informe de carpetas no trackeadas de cada ingesta (nombre + motivo), y los IDs
  duplicados encontrados.
- `silo_contador`: sin cambios de esquema, pero cambia de rol — ahora es **espejo** del
  ID más alto por año que hay en disco (lo ajusta la ingesta), no la única fuente.

## Estado actual del código

- `SiloService::crearUnidad()` genera el `.silo_unit.json` con `hash_indice` /
  `ultima_sincronizacion` a `null`; admite `ruta_montaje` (dónde aparece el disco en la
  máquina donde corre el agente, columna añadida 2026-09-04).
- `SiloIngestaService::ingestarCarpeta()` — get-or-create por `id_negocio`: en una
  reingesta de una pieza ya conocida **sustituye** su lista de ficheros/proxies entera
  (sin manifiesto/hash todavía no hay diff barato posible) en vez de acumular duplicados
  — necesario para que el escaneo real, que reingesta el mismo Maestro en cada pasada,
  sea idempotente. Desde 2026-09-05 la reingesta también recalcula categoría y atributos
  (tema/lugar/personas por posición, ver "Campos fijos por posición" arriba) — antes solo
  se calculaban al crear la pieza la primera vez. `php spark silo:simular-ingesta` la sigue
  usando con datos de mentira (sin el contrato de campos fijos todavía).
- `SiloPropagacionService::propagarTodo()` / `propagarPieza()` + `php spark silo:propagar`
  — propagación **lógica** en BD (Fase 2). No hay Fase 3.
- `Silo\Web` + vistas — coordinación y presentación: Mi PC, Unidades (alta con
  `ruta_montaje` opcional), listado/galería de carpetas, alta y reclasificación de piezas.
- **Escaneo real, primer esbozo (2026-09-04)**: `silo-agente/agente.py` — sin
  dependencias fuera de la librería estándar, hace `os.scandir` real del primer nivel del
  root de una unidad Maestro (sin hash todavía) y habla con `App\Controllers\Silo\Agente`
  (`POST /silo/agente/handshake` resuelve unidad por `unidad_id` o `ruta_montaje` y
  devuelve tareas pendientes; `POST /silo/agente/escaneo` clasifica cada entrada con
  `SiloService::clasificarEntradaRoot()` — candidata/saltada + motivo — ingesta las
  candidatas y registra en `silo_eventos` cada carpeta saltada y cada ID de negocio
  repetido dentro del mismo escaneo). Auth por token Bearer propio (`silo.apiToken` en
  `.env`, filtro `SiloApiAuth`), sin Myth\Auth (no hay sesión de navegador ahí). Probado
  de punta a punta contra la copia de desarrollo: handshake, clasificación de las 4
  categorías de salto, ingesta, propagación automática a Copia 2/3, y reingesta repetida
  sin duplicar ficheros.
- `silo_tareas` (cola) y `silo_eventos` (log de alertas) existen como tablas desde
  2026-09-04. **Primer uso real de la cola (2026-09-05)**: `/silo/unidades` tiene un botón
  "Solicitar escaneo" por unidad Maestro (`Web::solicitarEscaneo`) que crea una tarea
  `escaneo_maestro` auto-aprobada (la pide el dueño de la unidad); el agente `.py` la ve en
  el `handshake` y la cierra — en una pasada manual (`silo`, oportunista: escanea siempre y
  cierra la tarea si la encuentra) o en modo `silo --daemon` (sondeo periódico, solo
  escanea cuando hay tarea pendiente). La tarjeta de la unidad en `/silo/unidades` refleja
  el estado (esperando agente / escaneado hace X / error). Sigue sin aprobación humana para
  tareas más sensibles (mover piezas, propagación física) ni cola para otros tipos de
  tarea. No hay panel web para `silo_eventos` todavía (solo la BD).
- **Comando de terminal**: función `silo` en ambos perfiles de PowerShell (mismo patrón que
  `trackbitos`/`stl`), llama a `silo-agente/agente.py` sin `cd` ni ruta completa.
- `silo_proxies` existe, la web pinta los proxies en `show` y **son reales** desde
  2026-09-26 (antes simulados/placeholder) — ver el bullet dedicado más abajo y la
  sección "Proxies / capturas" arriba.
- **Borrado por desaparición del Maestro (2026-09-26)**: como el agente manda siempre el
  primer nivel COMPLETO del root (nunca un delta), `Agente::escaneo()` compara las
  candidatas de la pasada contra `SiloUbicacionModel::deCopia1EnUnidad()` (piezas ya
  registradas en Copia 1 de esa unidad); cualquier `id_negocio` que ya no aparece se borra
  del catálogo (cascada por FK a ficheros/atributos/proxies/ubicaciones) y queda un evento
  `carpeta_desaparecida`. Antes de esto una carpeta borrada/renombrada en disco dejaba su
  pieza huérfana para siempre (p.ej. seguía marcando "sin lugar" en `/silo/datos-faltan`
  una carpeta que ya no existía). Solo aplica a Copia 1 (Maestro); no toca Copia 2/3 (Fase
  3 sigue sin implementar).
- **Vocabulario huérfano, visible pero borrado manual (2026-09-26)**: `silo_vocabulario`
  (categoría/tema/lugar/persona/evento) es get-or-create y nunca se limpiaba solo — un
  término sin ninguna pieza (reclasificación, o piezas borradas por el punto anterior) se
  quedaba para siempre en `/silo/vocabulario` y en el filtro de categorías de `/silo`. Ahora
  `SiloVocabularioModel::conteoUsos()` cuenta uso real (`silo_piezas.categoria_id` para
  categorías, `silo_pieza_atributo` para el resto); `/silo/vocabulario` marca "sin uso" y
  ofrece un botón de borrado manual (`Web::borrarVocabulario()`, rechaza si el término ganó
  uso entre que se pintó la página y se pulsó el botón); el filtro de categorías de `/silo`
  (`SiloVocabularioModel::categoriasEnUso()`) ya no ofrece categorías sin piezas. No hay
  borrado automático a propósito: un término sin uso hoy puede querer conservarse.
- **Herramienta puntual `--etiquetar-contenido` (2026-09-26)**: `silo-agente/agente.py
  --etiquetar-contenido [--aplicar]` — repasa el Maestro y propone (o, con `--aplicar`,
  renombra de verdad) añadir al tema de cada carpeta la etiqueta de contenido: `(Fotos)`,
  `(Vídeos)`, `(Fotos + Vídeos)` por extensión de fichero real (mismo formato que
  `silo_contenido_detectar()` en `app/Helpers/silo_helper.php`), y `(Montajes)` por
  **heurística** (no es detección real): solo vídeos, sin ninguna foto, y `<=
  UMBRAL_VIDEOS_MONTAJE` (4) — una carpeta así es más probable que sea un montaje ya
  editado que un volcado bruto de cámara; con más de 4 se propone `(Vídeos)`. El informe
  marca aparte cada propuesta por heurística para que se repase. Nunca toca carpetas cuyo
  tema ya termine en una etiqueta de contenido reconocible o que no tengan hueco de tema.
  Puramente local, sin hablar con la API/BD — tras aplicar hace falta un escaneo normal
  para que la web recoja el tema nuevo. Ad hoc, no forma parte del flujo de ingesta
  habitual.
- **Proxies reales con ffmpeg (2026-09-26)**: rescatado del plan cerrado 2026-09-06 (ver
  la sección "Proxies / capturas" arriba para el detalle completo) — `agente.py` genera y
  sube hasta 10 fotos + 10 fotogramas de vídeo de previsualización por carpeta justo tras
  ingestarla (fotogramas de vídeo siempre del interior del vídeo, repartidos entre los
  vídeos disponibles — varios del mismo si hay menos de 10), `Agente::subirProxy()` los
  guarda en `public/assets/silo/proxies/` y hace upsert en `silo_proxies`. Único punto sin
  resolver: sin manifiesto (N1-N3) no hay regeneración automática cuando cambian los
  ficheros de una pieza ya proxied, solo al darla de alta o tras borrar sus proxies a mano.
- **Detección de cambios, réplica del catálogo y copia de proxies (2026-09-27)**: manifiesto
  por unidad en su raíz (`.silo_manifest.json`) con N0 (rollup `hash_indice` contra
  `silo_unidades.hash_indice`), N1 (`stat`), N2 (hash solo de lo que cambió de fecha) y N3
  (`silo --verificar`); solo viajan a la web las carpetas que cambiaron y
  `SiloIngestaService` compara fichero a fichero (conserva ids; proxies regenerados si
  cambian fotos/vídeos). Réplica `.catalogo.sql.gz` generada en PHP
  (`SiloCatalogoService`, sin mysqldump), restauración con `php spark silo:restaurar` o
  `silo --restaurar-catalogo`; aviso `catalogo_mas_nuevo` si un disco va por delante de la
  BD. Copia de proxies en `.silo_proxies/<id_negocio>/` del Maestro (decisión: sí se
  guarda). Avisos en `/silo/avisos`.
- **Propagación física (Fase 3), 2026-10-11**: `silo --copiar` / `--renombrar` / `--purgar`,
  ver "Fase 3 — Propagación física → Implementación" arriba.
- **Alta de USB = acto físico (2026-12-12)**: `silo --alta`, con el disco conectado, crea
  la unidad de copia (nivel 2, 3 o espejo; `POST silo/agente/unidades/alta`) o vincula una
  ya creada (`POST silo/agente/unidades/{id}/vincular`), mide el disco y le escribe su
  `.silo_unit.json`. La web guarda en `capacidad_bytes` la capacidad útil (total − 512 MB −
  1 %, `SiloCopiaService::capacidadUtil()`) y en `silo_unidades.vinculada_en` cuándo.
  **Una unidad sin disco vinculado no entra en el reparto de Nivel 2/3 ni en
  `silo --copiar`**, y `--copiar` ya no empareja discos: solo pide los ya dados de alta.
  Motivo: el reparto llenaba hasta la cifra de la caja (un «64 GB» deja ~62) y no cabía al
  copiar; y vincular el disco después era un parche. La web ya no da de alta unidades de
  copia (la tarjeta «Añadir USB» enseña el comando), ni pide la «ruta de montaje»: la letra
  cambia en cada conexión; los USB se reconocen por `.silo_unit.json` y el Maestro por
  `config.json`. La capacidad de una unidad vinculada no se edita en el modal.
- **No existe todavía**: disparar tareas desde la web con aprobación humana.

## Cosas que NO son features (no reintroducir)

- **Sellar / precintar unidades**: que un disco "no vuelva a escribirse" es criterio
  humano sobre el backup, no un estado del sistema. Se borró el 2026-09-03.
- **"Año abierto / año cerrado"**: es una forma de razonar sobre la cadencia de
  verificación, no un campo ni un filtro.
