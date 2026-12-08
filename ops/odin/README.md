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

## V3 / parche 006 — Política de grabación por lanzamiento

Este apartado sustituye las indicaciones V2 relativas al addon compilado y a la asociación de sesiones. Fuente de verdad: `original/CONTRATO-LANZAMIENTO-ODIN.md`. El PBO y DLL originales **ya vienen compilados** en `original/@ODIN/addons/odin.pbo` y `original/@ODIN/odin_launch_x64.dll`. El proyecto original conserva el recolector. No se repaquetan los PBO de las misiones, no se cambian OCAP, Launcher, Controller, Mission Control Client ni sus payloads/API pública existentes.

### Activación posterior a los tests y al merge autorizado

1. Copia de seguridad, `php artisan migrate --force`, `php artisan optimize:clear`. La nueva migración añade `activities.odin_enabled` (false por defecto), las tablas de políticas y `odin_recordings.launch_id`. No borra datos existentes. El visor y sus marcadores V3 pueden usarse aunque la política siga deshabilitada.
2. Generar un secreto **nuevo e independiente** en producción con `docker compose exec php php -r '$t=bin2hex(random_bytes(32)); echo "Token Windows: ",$t,PHP_EOL,"SHA-256 Laravel: ",hash("sha256",$t),PHP_EOL;'`. No reutilizar el token del recolector, la clave de Mission Control ni credenciales de los ZIP. No enviar los valores por chat, ni escribirlos en Git. Mantener el token de importación actual si ya fue generado de forma independiente y segura.
3. Antes de habilitar, confirmar los nombres exactos de `profileName` (o `ODIN_LAUNCH_PROFILE`) y la carpeta de RPT que comunica el recolector (usa `$file.Directory.Name`). El identificador de servidor de resolución debe ser el mismo `ODIN_SERVER_ID` que autoriza la importación, actualmente `operativos`. El servidor fijo conserva el límite de identidad existente (64 caracteres alfanuméricos, `_` o `-`). Los perfiles se autorizan por lista explícita; no se deducen ni se crean a partir de nombres de actividades. Los pares perfil/carpeta deben ser inequívocos. Los tres modos pueden utilizar el mismo perfil si así funciona el servidor real. No copiar los valores ilustrativos siguientes sin confirmarlos:

```dotenv
ODIN_LAUNCH_ENABLED=false
ODIN_LAUNCH_TOKEN_SHA256=
# Ejemplo ilustrativo: nombre de resolución -> carpeta RPT real del recolector.
ODIN_LAUNCH_PROFILES='{"perfil-real":"carpeta-rpt-real"}'
ODIN_LAUNCH_PROFILE_STANDARD=perfil-real
ODIN_LAUNCH_PROFILE_MULTICLANES=perfil-real
ODIN_LAUNCH_PROFILE_CAMPAIGN=perfil-real
ODIN_LAUNCH_WINDOW_SECONDS=120
```

La ventana está acotada a 30–300 s, inicialmente 120 s. Validar sincronización NTP del dedicado y de Laravel. La misión se normaliza al basename sin `.pbo` ni sufijo del terreno conocido, en minúsculas; no se hacen coincidencias parciales ni se elimina un prefijo arbitrario. El terreno procede del sufijo del PBO efectivamente solicitado (campañas: catálogo original de Mission Control, por `web_id` exacto). Si el nombre real de Arma no coincide, confirmar antes de ampliar reglas. Con la política habilitada, una identidad de lanzamiento no verificable impide enviar la orden manual; no debe habilitarse hasta configurar todos los perfiles usados.

4. En Windows, instalar los dos binarios originales en el mod `@ODIN` de servidor y disponer de .NET Framework 4.8. Las variables deben existir en el entorno **del proceso Arma** desde su arranque, según el contrato:

```text
ODIN_LAUNCH_URL=https://www.squadalpha.es/odin/api/v1/lanzamientos/resolver
ODIN_LAUNCH_TOKEN=(token nuevo, sin hash)
ODIN_LAUNCH_SERVER_ID=operativos
ODIN_LAUNCH_ON_ERROR=record
```

`ODIN_LAUNCH_PROFILE` es opcional, únicamente si se necesita sustituir `profileName` y coincide con la lista autorizada; no establecer uno global si se usan perfiles diferenciados. No modificar el Launcher ni Controller. La actualización entra en vigor al próximo reinicio previsto del dedicado. No es necesario reconstruir PHP o reinstalar el recolector. Después de verificar la configuración real y con autorización, activar `ODIN_LAUNCH_ENABLED=true`, limpiar cachés y reiniciar el worker ODIN con los dos archivos Compose. El check de excepción aparece habilitado cuando la política y el perfil correspondiente están configurados. Configurar el addon antes de utilizar el check como garantía de no grabación; `record` ante fallo de comunicación es la decisión original. `skip` omite ante errores de política, pero NO cambia la respuesta 204 (misión autónoma).

### Semántica y verificación

- La política se registra tras el preflight y la última confirmación, inmediatamente antes de la orden manual existente. Los valores heredado/true/false se guardan por intento con `launch_id` y decisión efectiva, sin alterar la actividad. No se introduce ningún campo en el cuerpo enviado al Launcher. Un rechazo HTTP definitivo cancela una solicitud aún pendiente; ante fallo de transporte no se afirma que la orden no se ejecutó y se conserva la ventana corta. No iniciar manualmente el mismo PBO desde otra herramienta mientras exista una solicitud pendiente.
- `POST /odin/api/v1/lanzamientos/resolver` implementa el contrato original: 200 con UUID y booleano, 204 autónomo, 409 ambiguo. La decisión se persiste por `instance_id`; la reclamación se serializa con bloqueo de base de datos. No permite reclamar un lanzamiento ya vinculado a otra instancia. Token y hash no aparecen en respuestas ni auditorías. La asociación con un evento solo procede de una recepción autenticada del recolector que trae `launch_id` válido en `ODIN START` de la propia sesión, con servidor, perfil y terreno coincidentes. Un UUID inválido no asocia ni publica la importación; se conserva el original privado y queda error recuperable. Las cargas manuales siguen permitiendo asignación explícita, pero no reclaman por UUID del texto. No sobreescribir asignaciones previas distintas.
- **Limitación deliberada:** la función de arranque automático vive en Mission Control Windows (`GET/PUT /lanzamiento-automatico`); no existe en el Laravel suministrado una orden previa de lanzamiento por cada evento automático. Tampoco se conoce un punto equivalente para reinicios del mismo evento. No se crean solicitudes anticipadas a partir del calendario, de un sondeo de estado o del nombre de misión, porque no prueban una orden ya solicitada y pueden asociar otra misión. Esos arranques siguen intactos y ODIN resuelve 204/autónomo si no hay solicitud válida. Para completar el control automático se necesita evidencia de un punto de integración previo ya existente, sin cambiar el protocolo del Launcher/Controller. La interfaz avisa de esta limitación.
- Validar manualmente las cuatro combinaciones OCAP/ODIN, una solicitud caducada, un perfil incorrecto, una misión iniciada fuera de la web y múltiples sesiones de la misma ejecución. Revisar `odin_launches`, `odin_launch_instances`, `odin_recordings.launch_id`, logs del addon y del worker sin exponer tokens. Validar un operativo con marcadores y una grabación V2. El plazo original de 5 s HTTPS/7 s SQF permanece sin cambios.
- Changelog de este incremental: `docs/changelog/odin-006.bbcode`. Sustituir `PENDIENTE DE VERSION` por la versión real y revisar antes de importarlo/publicarlo en Filament. No reemplaza un changelog acumulado que no está en el ZIP base.

## Parche 007 — perfiles estándar múltiples y PowerShell originales

No requiere migraciones ni cambios en el contrato de resolución. El perfil de política sigue siendo único por solicitud y debe corresponder al dedicado real. `ODIN_LAUNCH_PROFILES` conserva la relación exacta entre `profileName` y la carpeta de RPT del recolector. Los perfiles estándar pueden configurarse ahora mediante `ODIN_LAUNCH_PROFILES_STANDARD`, un objeto JSON `perfil -> etiqueta visible`, cuyos IDs deben existir en `ODIN_LAUNCH_PROFILES`. Con una lista vacía se mantiene la variable singular `ODIN_LAUNCH_PROFILE_STANDARD` del parche 006. Un JSON inválido o un perfil no autorizado impide resolver el modo; no se elige otro perfil por defecto. Multiclanes y campaña mantienen sus valores singulares.

Ejemplo de configuración (IDs de ejemplo, no credenciales):

```dotenv
ODIN_LAUNCH_PROFILES='{"perfil-martes":"rpt-martes","perfil-viernes":"rpt-viernes","perfil-sabado":"rpt-sabado","perfil-multi":"rpt-multi","perfil-campana":"rpt-campana"}'
ODIN_LAUNCH_PROFILE_STANDARD=
ODIN_LAUNCH_PROFILES_STANDARD='{"perfil-martes":"Martes","perfil-viernes":"Viernes","perfil-sabado":"Sábado"}'
ODIN_LAUNCH_PROFILE_MULTICLANES=perfil-multi
ODIN_LAUNCH_PROFILE_CAMPAIGN=perfil-campana
```

Con política activa y varios perfiles estándar, Gestión de servidores solicita al operador el perfil real que usará el Launcher. **No selecciona ni cambia el dedicado** y no envía ese campo al Launcher/Controller. La web no conoce por anticipado la selección interna de FASTER, por lo que no se deduce por el día de la semana ni se amplía una misma reserva a varios perfiles. Si no puede confirmarse el perfil que utilizará el Launcher, mantener la política desactivada hasta verificarlo. La consulta de un perfil diferente no reclama la solicitud y devuelve 204 (autónomo); comprobar el perfil efectivo en la primera prueba. La elección forma parte de las confirmaciones de lanzamiento/forzado, se valida en servidor y queda en la auditoría. Con un único perfil autorizado se usa directamente, y con política desactivada no se exige ninguna selección. OCAP y los payloads existentes se conservan. Los arranques automáticos de Windows siguen autónomos, como en 006.

Los archivos `original/ODIN/servidor/Preparar-ODIN-Web.ps1` y `original/ODIN/servidor/recoger-rpt.ps1` son exactamente los dos archivos entregados por el autor de ODIN. Mantenerlos juntos para el instalador Windows; este conserva el entorno previo del servicio, solicita ambos secretos y registra la tarea deshabilitada. No ejecutarlos desde Linux. El usuario ha definido que solo deben enviarse sesiones iniciadas desde la puesta en marcha oficial. La versión recibida todavía no implementa ese límite persistente; no habilitar la tarea de importación hasta recibir y comprobar la adaptación original del autor. No se realiza ninguna migración de grabaciones ni se modifica el recolector desde Laravel. No regenerar tokens válidos ni añadirlos al repositorio.

Después del merge, editar `.env` con los perfiles confirmados, mantener `ODIN_LAUNCH_ENABLED=false` hasta la prueba conjunta y ejecutar `php artisan optimize:clear`. Reiniciar el worker dedicado al aplicar configuración, si está instalado. Validar los perfiles de Martes, Viernes y Sábado, multiclanes y campaña y comprobar que la asociación solo se produce con el perfil realmente reclamado. Cartografía y política de lanzamiento son independientes.

### Asociación manual desde Filament (parche 008)

Después de `odin:mapas ... --apply`, conserva `storage/app/odin-map-staging` como catálogo de los terrenos todavía no asociados. No lo publiques ni lo añadas a Git. En Configuración → Mapas → editar un mapa Arma 3 guardado sin cartografía, usa la acción de cabecera **Asociar cartografía de Odín**. El desplegable muestra únicamente terrenos válidos sin `odin_world_id` asignado a ningún mapa. Selecciona el terreno exacto y confirma; el importador compartido guarda los archivos originales en el disco privado y actualiza el mapa. No altera la imagen de presentación. No ejecuta `capas.js`. La acción desaparece si hay identificador o alguna capa propia (también si se está editando/cargando alguno de estos campos). Una carga manual con el mismo identificador interno, una vez guardada, también retira ese terreno del catálogo global; sin identificador no es posible deducir qué terreno representa el archivo. Si el mapa no existe, créalo primero y guárdalo. La disponibilidad se comprueba de nuevo al importar y se conserva la restricción única de base de datos. No borres el staging mientras queden terrenos pendientes que quieras asociar. Una vez comprobadas todas las asociaciones y sus capas, puedes archivar o retirar el staging; la reproducción usa las copias privadas, no el staging.

## Parche 009 — actualización original de marcadores y visor

Se trasladan los 11 bloques de cambios del HTML original del 7/12 (19:41 en el ZIP), incluidos el menú de vehículos, la simbología, contornos contrastados, etiquetas y la visibilidad por canal/destinatarios de marcadores, sin sustituir el motor del visor. Las adaptaciones web de acceso, catálogos, mapas, exportación, permisos y logotipo permanecen intactas. La hoja de estilo de Squad ALPHA solo modifica el fondo general y acciones genéricas; no redefine colores de desplegables o paneles. No hay un formato de transporte nuevo: el addon sigue emitiendo `ODIN EVENT ... mapMarker` con `set`, `scope`, `path`, `delete`; el canal 66 indica marcadores locales de un destinatario. El parser existente conserva esas líneas. No se modifican el contrato de lanzamiento, endpoints, base de datos, permisos ni el Launcher/Controller/OCAP.

El PBO y los archivos SQF/config.cpp coinciden con el nuevo ZIP original. La DLL no cambia. El PBO y la DLL también coinciden con los hashes del paquete del autor `ODIN-V3-Puesta-en-marcha.zip`. **No degradar los PowerShell:** el ZIP del proyecto contiene scripts más antiguos, sin el corte persistente de sesiones nuevas. Se conserva la revisión posterior del paquete de puesta en marcha (copiada sin cambios a `original/ODIN/servidor/` junto a `original/PUESTA-EN-MARCHA-ODIN.md`). Esta revisión prevalece sobre las instrucciones antiguas de archivado/sincronización de `original/DESPLIEGUE.md` y los apartados previos de este README. Solo instalar/verificar desde Windows con el responsable del dedicado; no activar la tarea hasta la prueba conjunta y fijar `-FijarInicioImportacion` justo antes de la primera actividad coordinada. No reiniciar un dedicado en uso. No se importan grabaciones de ejemplo ni archivos históricos en producción. No se transfieren mapas nuevamente.

No hay migraciones ni variables nuevas para Laravel, ni necesidad de reconstruir Docker. Tras merge, actualizar código y limpiar cachés. En Windows, comprobar versiones con `-Verificar` según la guía original más reciente; si ambas ya coinciden, no reinstalar los binarios. La captura de nuevos marcadores requiere el PBO actualizado en los nuevos procesos de Arma. Validar visualmente el visor y los canales de marcadores con una grabación nueva. El changelog se encuentra en `docs/changelog/odin-009.bbcode`; sustituir el marcador de versión antes de publicar.

## Parche 010 — adaptación web al Launcher nuevo

Reemplaza la configuración por modo de los apartados 006/007 por estas variables (mantener los hashes existentes y las demás variables de ODIN):

```dotenv
ODIN_LAUNCH_ENABLED=false
ODIN_LAUNCH_PROFILES='{"operativos":"operativos"}'
ODIN_LAUNCH_MISSION_CONTROL_PROFILE=operativos
```

Las variables `ODIN_LAUNCH_PROFILE_STANDARD`, `ODIN_LAUNCH_PROFILES_STANDARD`, `ODIN_LAUNCH_PROFILE_MULTICLANES` y `ODIN_LAUNCH_PROFILE_CAMPAIGN` ya no se leen. Si se requiere permitir perfiles autónomos FASTER, conservar sus entradas autorizadas en el mapa además de `operativos`, nunca seleccionarlos para los lanzamientos de la web. No se modifican los binarios, scripts Windows ni el contrato del Launcher en 010. No habilitar el resolver ni el recolector hasta adaptar este último a `C:\ProgramData\SqaMissionControl\servers\operativos\server` con identidad `operativos`, obtener autorización para añadir el addon al servidor principal, y verificar la configuración efectiva. Conservar el corte UTC existente y ambos tokens. No realizar migraciones ni reconstruir Docker.

## Parche 011 — puesta en marcha con Mission Control

La guia vigente para la instalacion ya existente es `mission-control/README.md`. Los scripts adaptados se mantienen separados de los originales y no requieren reinstalar credenciales. La tarea permanece Disabled. La ruta y el perfil nuevos se verifican antes de fijar el inicio oficial. Las pruebas con Windows y la validacion de campanas siguen pendientes.
