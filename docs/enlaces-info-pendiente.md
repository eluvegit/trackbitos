# Enlaces: miniaturas y autor — lo que queda por hacer

Apuntado el 17/12/2026. Borra este archivo cuando esté todo hecho.

## 1. Subir el código (se puede hacer ya)

Subir por FTP y ejecutar en producción:

    php spark migrate

OJO: estos tres cambiaron el 17/12 por la noche (sugerencia automática al pegar
el enlace). Si los subiste antes de las 20:25, súbelos otra vez:
public/assets/js/enlaces-ia.js, app/Views/enlaces/_form_nueva.php y
app/Views/enlaces/revision_item_nueva.php.

Nuevos:

- app/Commands/EnlacesInfo.php
- app/Controllers/EnlacesInfo.php
- app/Database/Migrations/2026-12-17-000003_CreateEnlacesInfo.php
- app/Services/EnlacesInfoService.php
- app/Views/enlaces/_info.php
- public/assets/js/enlaces-ia.js

Cambiados:

- app/Config/Routes.php
- app/Controllers/Enlaces.php
- app/Helpers/enlaces_helper.php
- app/Libraries/RedEnlaces.php
- app/Services/ClaudeService.php
- app/Services/RedEnlacesIA.php
- app/Views/enlaces/_form_nueva.php
- app/Views/enlaces/_resultados_nueva.php
- app/Views/enlaces/importar_nueva.php
- app/Views/enlaces/index_nueva.php
- app/Views/enlaces/revision_item_nueva.php
- app/Views/enlaces/red/_item.php
- public/assets/css/enlaces.css
- public/assets/css/enlaces-red.css

Si Descubre o la importación de Telegram no estaban subidos, van también:

- app/Commands/EnlacesRedImportar.php
- app/Controllers/EnlacesRed.php
- app/Database/Data/enlaces_red.json
- app/Database/Migrations/2026-12-17-000001_CreateEnlacesRed.php
- app/Database/Migrations/2026-12-17-000002_CreateEnlacesImportaciones.php
- app/Helpers/enlaces_red_helper.php
- app/Views/enlaces/_cabecera.php
- app/Views/enlaces/importar.php
- app/Views/enlaces/red/ (la carpeta entera)
- public/assets/js/enlaces-red.js

y, después del migrate, una sola vez: `php spark enlaces:red-importar`

## 2. Terminar de pedir la información (en el PC)

**17/12/2026, 21:25: hecho casi todo y exportado.** Se puede pasar ya al paso 3
(el `--exportar` está hecho). Quedan 102 enlaces: Instagram cortó al final y
otros son webs que no responden o no dejan. Repetir esto otro día es opcional;
si se repite, hay que volver a hacer el paso 3 entero.

En PowerShell, dentro de C:\ServBay\www\trackbitos:

    php spark enlaces:info

Sirve para empezar y para seguir si se cortó: solo pide los que faltan. Se para
con Ctrl+C sin perder nada. Que no haya dos a la vez.

Ha terminado cuando la última línea dice «Con información: … Quedan …». Si
quedan algunos, se puede repetir una o dos veces: cada enlace se intenta tres
veces como mucho. Si avisa de que un servicio nos bloquea, repetirlo más tarde.

## 3. Llevarlo a producción (cuando el paso 2 haya terminado)

1. En el PC: `php spark enlaces:info --exportar`
2. Subir `writable/enlaces_info.json` y la carpeta `public/enlaces-img/`
3. En producción: `php spark enlaces:info --importar`

## 4. Comprobar

Pegar en producción un enlace de Instagram en Enlaces › Agregar. Si no salen
miniatura ni autor, Instagram bloquea al servidor: los nuevos se completan
desde el PC repitiendo los pasos 2 y 3.
