# Odín V2 — instalación tras validar y autorizar el merge

El proyecto original de 7/12/2026 es la fuente de verdad. `original/ODIN/fuente`, `original/ODIN/compilar.py` y `original/ODIN/servidor/recoger-rpt.ps1` conservan exactamente los archivos originales. Las imágenes originales de vehículos y del maniquí se preservan como referencia en `original/visor`; el visor V2 ya las lleva incorporadas. `original/DESPLIEGUE.md` y `original/ODIN/LEEME.md` son documentación de referencia del autor, no instrucciones para sobrescribir el Laravel de Squad ALPHA. El lanzamiento del visor local no se instala como servicio web duplicado.

## Requisitos en producción (NO ejecutar antes del merge)

- Backup de base de datos y almacenamiento. Ejecutar migraciones no destructivas y limpiar cachés. No reemplazar el Dockerfile/Compose/queue.php locales.
- PHP FPM: para la cartografía (192 MiB por capa) configurar `upload_max_filesize=200M`, `post_max_size=220M`, `memory_limit=512M` y comprobar límites Caddy/proxy, temporales Livewire y disco. El límite Livewire ya es 200 MiB. Si no se gestionan mapas por Filament, 64M/72M bastan para el transporte de RPT. El worker usa un límite separado de 768M; reservar RAM suficiente y medir antes de aumentar concurrencia. No se modifican límites en el host desde este parche.
- La configuración de subida debe quedar en el Dockerfile de producción, no dentro de un contenedor efímero. Mantener el usuario gop y las modificaciones locales. Usar `php --ini` y comprobar la configuración FPM efectiva después del rebuild.
- Mantener `ODIN_ENABLED=true`, la audiencia de Sistema → Páginas, y la publicación opcional existente. No habilitar publicación de copias revisadas si no se ha verificado el tratamiento de los enlaces en logs.
- Generar un token aleatorio exclusivo con `php -r '$t=bin2hex(random_bytes(32)); echo "Token Windows: ",$t,PHP_EOL,"SHA-256 Laravel: ",hash("sha256",$t),PHP_EOL;'`. No compartir el token, no ponerlo en Git, no enviarlo por el chat. Solo el SHA-256 va en el `.env` Laravel (`ODIN_IMPORT_TOKEN_SHA256`); el token original va en la cuenta Windows que ejecuta la tarea.
- Configurar `ODIN_SERVER_ID=operativos` si se quiere conservar la misma identidad que las importaciones manuales de Operativos existentes. El valor upstream por defecto es `squad-alpha`; todas las sesiones de los perfiles del recolector usan esa identidad, igual que el original. El perfil se conserva en `odin_imports.source_profile`; no se inventa una identidad por servidor/profile. Para que las cargas manuales y automáticas del mismo archivo deduzcan el mismo registro, utilizar la misma identidad. No cambiar una identidad que ya esté en uso sin planificar una migración.
- `ODIN_MAX_RPT_KIB=65536`, `ODIN_MAX_EXPANDED_RPT_KIB=131072`, `ODIN_QUEUE=odin`, `ODIN_QUEUE_CONNECTION=database`. La conexión database debe tener `retry_after` superior al timeout del job de 90 s (por ejemplo `DB_QUEUE_RETRY_AFTER=150` si la configuración local usa esa variable). Confirmar el valor efectivo y tabla jobs. No alterar otros workers ni sus colas.
- `ops/odin/compose.worker.yml` es un archivo adicional para el Compose real de producción. Desde la raíz, tras reconstruir solo PHP si cambian los límites, iniciar el worker con `docker compose -f docker-compose.yml -f ops/odin/compose.worker.yml up -d --no-deps odin-worker`. El archivo usa la imagen `new-slot-php` y el mismo montaje del código y almacenamiento privado. Verificar permisos y capacidad de memoria. Para administrar este worker usar siempre ambos archivos Compose (o configurar `COMPOSE_FILE` local tras verificar que se aplica a todos los despliegues); no eliminar huérfanos mientras el overlay no esté activo. El worker debe reiniciarse tras cambios de código/configuración. Consultar logs con los mismos `-f`.

## Recolector original en Windows

Copiar la carpeta `original/ODIN` conservando su estructura a la instalación de Odín. La V2 recibida no trae `@ODIN/addons/odin.pbo`. En Windows, desde `C:\ODIN\ODIN`, ejecutar el compilador original (`py -3 compilar.py`) y cargar `C:\ODIN\@ODIN` como **SERVER ONLY** en FASTER / `-serverMod`. Mantener CBA_A3 según la documentación original. Validar en un entorno de prueba antes del siguiente operativo.

Establecer en la cuenta de ejecución `ODIN_IMPORT_URL=https://www.squadalpha.es/odin/api/v1/importaciones/servidor` y `ODIN_IMPORT_TOKEN` con el token original. No usar la cuenta de Laravel ni el hash como token. HTTPS es obligatorio en el propio recolector.

Primero comprobar el histórico, sin enviar nada:

```powershell
pwsh -NoProfile -File C:\ODIN\ODIN\servidor\recoger-rpt.ps1 -RptRoot C:\Arma3Server\Servers -Listar
```

Después, con el worker funcionando y tras verificar las rutas locales, usar exactamente la vigilancia original:

```powershell
pwsh -NoProfile -File C:\ODIN\ODIN\servidor\recoger-rpt.ps1 -RptRoot C:\Arma3Server\Servers -ArchivarEn C:\ODIN\misiones -SincronizarWeb -Vigilar
```

Programar en Windows al arranque, sin instancias concurrentes y sin límite de duración. El script original comprueba cada 20 segundos, archiva la sesión, la comprime al cerrarse, al comenzar otra sesión o tras 15 minutos de inactividad. Envía al finalizar, no es un sistema de visualización en tiempo real. El primer envío puede recorrer histórico: revisar con `-Listar` antes de activarlo. Las grabaciones recibidas llegan sin evento asociado, como upstream. `php artisan odin:operativo UUID ID` asocia el evento Arma 3; no se adivina por nombre/fecha. `odin:reintentar UUID` permite reencolar importaciones fallidas. La opción `--interrumpida` solo debe utilizarse con el worker detenido tras comprobar que no existe otro procesamiento activo.

## Cartografía de 3,4 GB

Copiar el directorio original `visor/mapa` por SFTP/SCP al servidor, fuera de `public` y de Git. Debe ser legible desde PHP (por ejemplo, un subdirectorio temporal de `storage/app` montado en `/var/www/html`). No incluir credenciales ni grabaciones en la transferencia. Asegurar espacio libre para origen y copias. Confirmar autorización de redistribución y créditos de los mapas antes de publicar.

Desde el contenedor PHP, primero simular:

```bash
php artisan odin:mapas /var/www/html/storage/app/odin-map-staging
```

El comando usa el nombre interno o el nombre visible normalizado del crédito original. No crea mapas, no usa coincidencias aproximadas y no sobrescribe capas distintas. La coincidencia solo considera mapas Arma 3. Tanoa conserva el conjunto de teselas estáticas ya existente, y puede tener capas propias configuradas. Revisar todas las incidencias. Resolver las ambiguas con `--map=chernarus_2035:123` (sustituir 123 por el ID real de Filament; puede repetirse). Aplicar solo al aprobar la correspondencia:

```bash
php artisan odin:mapas /var/www/html/storage/app/odin-map-staging --apply
```

Si hay incidencias, se omiten las correspondencias dudosas y se devuelve código de error; las asociaciones inequívocas que se hayan aplicado permanecen. Revisar el listado, corregir manualmente o con `--map` y volver a ejecutar. El comando es idempotente para los archivos iguales. No elimina el origen ni carga `capas.js` ejecutable. Las capas WebP y `mapa.json` se guardan en el disco privado `odin` y quedan asociadas al mapa existente. El visor obtiene las coordenadas del JSON original; no se recalculan a partir de nombres ni tamaños. En Filament → Configuración → Mapas → Cartografía de Odín se pueden actualizar identificador, metadatos, orografía, satélite y relieve individualmente. No se sustituye la imagen de presentación del mapa.

## Comprobaciones de aceptación

- Suite de Laravel y tests JS antes de merge; comprobar recepción real del recolector, autenticación sin CSRF de navegador, persistencia de originales y reintentos, actualización del UUID, asignación de eventos.
- Probar una grabación nueva con vehículos y otra antigua; comprobar todas las capas disponibles, Atlas, Tanoa, exportación HTML y enlaces compartidos; las revisiones antiguas que descartaron líneas VEHICLE no se reconstruyen automáticamente.
- Comprobar sesión de invitado, permisos de importación, restricciones de la audiencia, originales privados y no exposición de tokens. Mantener el tema 004 y el botón de regreso a Squad ALPHA.
- La cartografía no puede darse por instalada hasta recibir físicamente los mapas y comprobar coincidencias en producción. No se requiere modificar la lógica del recolector o del addon para el traslado.
