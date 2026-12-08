# ODIN — integración en develop

No activar en producción hasta validar los tests y revisar el visor. Flags por defecto desactivados: ODIN_ENABLED y ODIN_PUBLICATION_ENABLED.

## Instalación del visor
El HTML del ZIP original (no el HTML de una grabación portátil) y las teselas de Tanoa deben instalarse con el paquete ODIN preparado para Laravel:
- resources/odin/viewer.html: HTML sin datos de una sesión y con el marcador ODIN_WEB_CONTEXT.
- public/odin/mapa/tanoa/3/: teselas estáticas sin telemetría.
- No colocar RPT ni HTML de grabaciones portátiles en public ni en Git.
- /odin sirve el visor según la audiencia configurada; si el recurso no está instalado muestra el catálogo inicial.
- La interfaz consume la API existente y ofrece un formulario de importación privada.

## Desarrollo
- ODIN_ENABLED=true en el .env local; ejecutar php artisan migrate y php artisan optimize:clear.
- La página Odín se registra en Sistema > Páginas, publicada y abierta por defecto. Su audiencia controla también el catálogo, las revisiones listas y los enlaces existentes.
- No se exige odin.view ni permisos de tipos de evento para reproducir. El único permiso de rol de ODIN es odin.import: controla las cargas RPT, incluida la gestión opcional de copias revisadas y sus enlaces si está habilitada. Los permisos históricos odin.view y odin.publish dejan de utilizarse; no se borran registros de permisos existentes. Admin mantiene sus permisos globales.
- Se incluyen grabaciones sin evento vinculado y eventos válidos de Arma 3. No se muestran eventos eliminados, huérfanos ni revisiones pendientes.
- El acceso a las revisiones listas implica mostrar la telemetría ODIN a la audiencia configurada. El parser elimina líneas ajenas a ODIN, pero no anonimiza su contenido; revisar la audiencia antes de publicar datos sensibles. Los RPT originales nunca se sirven.
- operativo_id / operation_id corresponde a events.id.
- Originales privados en imports/{uuid}.rpt; revisiones inmutables en revisions/{uuid}.rpt.
- Importación manual RPT/TXT/RPT.GZ y servicio Windows: 64 MiB recibidos y 128 MiB descomprimidos por defecto, máximo 64 sesiones. Cola `odin`; ver ops/odin/README.md.
- Importaciones repetidas mantienen ID para el mismo servidor y hash. Revisiones divergentes se conservan para revisión y no reemplazan la versión activa.
- Fecha UTC desde systemTimeUTC del ID ODIN. El visor muestra Europe/Madrid.

## Publicación
- ODIN_PUBLICATION_ENABLED=false hasta verificar que Caddy, proxy y auditoría no registran tokens en rutas /odin/p/* y que existe un proceso de revisión/redacción.
- Un gestor debe cargar una copia explícitamente revisada y redactada de una sola sesión (misma ID ODIN), con título público y confirmación de revisión.
- Nunca se copia automáticamente una revisión privada al espacio de publicación. La revisión de datos reservados es humana; el parser no anonimiza.
- Una nueva revisión privada necesita nueva aprobación para nuevos enlaces. Las publicaciones existentes conservan la copia aprobada.
- Los enlaces se pueden listar y revocar. Token de 256 bits, solo hash en DB, no-store y referrer-policy no-referrer.
- Una copia ya descargada por un tercero no puede retirarse al revocar el enlace.

## Pendiente antes de producción
- Ejecutar suite Laravel completa y pruebas manuales de reproducción, Atlas/capas, permisos, importación real y revocación en incógnito.
- Validar los límites del worker y PHP, recuperación de importaciones fallidas, políticas de retención/limpieza, auditoría sin tokens.
- Configurar el token de servicio del recolector original y desplegar el worker. Según el contrato original, las capturas automáticas llegan sin operativo asignado; se asocian con `odin:operativo UUID ID`, sin inferir eventos por hora o nombre.
- Confirmar autorización de redistribución de recursos gráficos/cartográficos y atribución.

## Diagnóstico de subida RPT
- En el PHP que atiende HTTP, `upload_max_filesize` debe cubrir el máximo de carga configurado y `post_max_size` debe ser mayor (para cartografía, 200M/220M; para solo RPT, 64M/72M), para incluir el formulario multipart. Comprobar también cualquier límite de cuerpo del proxy y reiniciar el servicio PHP tras cambiar su configuración.
- Un HTTP 413 puede proceder de PHP, Laravel o el proxy incluso con un archivo inferior a 16 MiB. HTTP 422 indica archivo o campos inválidos; un estado pendiente prolongado requiere comprobar el worker de la cola.
- Los valores de PHP CLI pueden diferir de los del servicio HTTP.

## Actualización del visor original (fase 004)
- Visor trasladado desde ODIN-original-v2-sin-mapas.zip (HTML SHA-256 3cf908f639a8025d4e2a1f277356c87d78ae6e2024e18851f054a4950994777e), manteniendo el motor original de reproducción y los colores funcionales. Se conservan las adaptaciones de catálogo, audiencia, importación y enlaces de Squad ALPHA.
- Fondo negro, acciones genéricas en naranja y botón con el logo existente que vuelve a la portada.
- Se preservan las líneas ODIN VEHICLE en las revisiones nuevas, para que el visor original pueda interpretar los datos de vehículos. Las revisiones antiguas que descartaron estas líneas no se reconstruyen automáticamente.
- La fase 004 solo trasladó el visor; la fase 005 descrita a continuación incorpora el resto del contrato web y la cartografía. Los mapas pesados se suministran por separado.
- Validación pendiente: suite Laravel y prueba visual y de reproducción con RPT de la nueva versión.

## Fase 005 — integración del resto del proyecto original
- El recolector PowerShell y el addon fuente se conservan byte a byte en `ops/odin/original`. La validación gzip procede de `laravel/app/Odin/Rpt.php` del proyecto original; se adapta a la persistencia existente, no se introduce un segundo recolector ni esquema de grabaciones.
- `POST /odin/api/v1/importaciones/servidor` acepta el multipart original (rpt, odin_session_id, profile, mission_name), Bearer token verificado por SHA-256 y respuesta id/estado/status_url. No requiere sesión de navegador; la excepción CSRF se aplica solo a este endpoint. El original se almacena privado, también si llega comprimido. El estado se puede consultar con la misma identidad de servicio.
- Los límites del RPT expandido se comprueban antes de encolar; la lectura es incremental y conserva el formato de revisión canónico existente. Se deduplica por hash de los bytes descomprimidos y servidor. Una ampliación válida conserva el UUID, incluso si solo incorpora el cierre y si ya se asignó el evento. Divergencias quedan para revisión.
- `odin:operativo` y `odin:aprobar` adaptan las operaciones de consola del original a la estructura de datos y permisos existentes. La aprobación exige usuario identificado con `odin.import` y la opción de publicación habilitada. `odin:reintentar` permite recuperar importaciones sin borrar originales.
- `odin:mapas` importa los `mapa.json` y WebP originales mediante coincidencias exactas normalizadas y una opción explícita para resolver casos ambiguos. Por defecto es una simulación. No copia ni ejecuta `capas.js`. Filament permite gestionar las cuatro rutas asociadas al objeto Mapas existente. El visor usa un manifiesto JSON y sirve las capas WebP a la misma audiencia que la página; conserva coordenadas, atribuciones, etiquetas, Atlas, las teselas de Tanoa existentes y exportación HTML con capas incrustadas.
- No se incluyen los 3,4 GB de cartografía, RPT reales, credenciales ni el PBO compilado (la V2 entregada contiene el fuente y el compilador). Ver `ops/odin/README.md` para instalación después de la validación.

## Parche 006: actualización original V3

Consultar `ops/odin/README.md` (apartado V3) y el contrato original `ops/odin/original/CONTRATO-LANZAMIENTO-ODIN.md`. Se añaden los marcadores del visor original, el campo de actividad y la excepción manual independiente de OCAP, el registro de solicitudes y el resolver HTTPS del addon. La política permanece deshabilitada por defecto hasta generar un token nuevo y verificar perfiles/PBO reales. No se alteran los payloads ni el programador de Mission Control. Los lanzamientos automáticos y reinicios sin solicitud previa conservan el modo autónomo original; no se infieren eventos a partir del calendario. La relación de grabaciones se valida mediante `launch_id` autenticado en la propia sesión. El recolector no cambia.

## Parche 007 — cinco perfiles reales

La configuración `ODIN_LAUNCH_PROFILES_STANDARD` permite registrar varias opciones estándar autorizadas sin modificar el contrato ni el Launcher. Si hay varias, el operador identifica explícitamente el perfil real en Gestión de servidores; una selección no cambia el destino del lanzamiento. Cada solicitud se reserva para un único perfil exacto, con la misma reclamación atómica e idempotente de V3. La selección se incluye en la confirmación y auditoría y no modifica la actividad ni OCAP. Con un perfil único se conserva la configuración anterior. No hay migraciones nuevas. Los dos PowerShell actualizados se conservan byte a byte; la tarea de importación seguirá deshabilitada hasta la puesta en marcha conjunta y el límite de inicio persistente del recolector original. Ver instrucciones en `ops/odin/README.md`.

### Actualización del visor y addon (009)

Actualización directa del HTML original y de la captura de marcadores: nuevos iconos, menú de vehículos, etiquetas con contornos de contraste y destinatarios de marcadores, incluidos los locales (canal 66). Se mantiene el transporte `ODIN EVENT` y las asociaciones existentes. La paleta de los paneles/desplegables no se sustituye; fondo negro y botones genéricos naranja se aplican mediante la hoja de estilo de la web. El despliegue Windows mantiene los scripts más recientes del autor (corte oficial UTC persistente), con sus instrucciones en `ops/odin/original/PUESTA-EN-MARCHA-ODIN.md`. Ver `ops/odin/README.md` para comprobaciones. No se importan los RPT de muestra del ZIP original.

## Parche 010 — perfil físico del Launcher nuevo

Los perfiles lógicos de SqaMissionControl (`estandar`, `multiclanes` y campaña) no son los identificadores FASTER ni el `profileName` de Arma. En el dedicado inspeccionado, el servidor principal usa `-name=operativos` y `-profiles=C:\ProgramData\SqaMissionControl\servers\operativos\server`. Laravel selecciona exclusivamente el perfil físico configurado mediante `ODIN_LAUNCH_MISSION_CONTROL_PROFILE=operativos`, que debe existir en `ODIN_LAUNCH_PROFILES` con identidad de recolector `operativos`. Se elimina el selector del navegador y se mantiene la excepción de grabación por lanzamiento. El perfil se obtiene en servidor, no de un dato aportado por el operador. Los parámetros y payload del Launcher, OCAP y Controller no cambian. Las variables de selección por modo de los parches 006/007 quedan obsoletas.

La única ruta de recogida prevista para el nuevo Launcher es la carpeta `server`, nunca `hc1`, `hc2` o `hc3`. El recolector Windows instalado aún necesita su adaptación independiente (parche 011): debe enviar `profile=operativos`, no el nombre de la carpeta `server`. La tarea seguirá deshabilitada hasta completar esta adaptación y obtener autorización del creador del Launcher para cargar `@ODIN` en el servidor principal. No cambiar el Launcher desde este parche. Verificar los modos multiclanes y campaña en el dedicado real; se usa el mismo servidor físico según la arquitectura observada, no se ha probado su ejecución real. La correlación por misión y ventana temporal sigue siendo exacta: una inicialización posterior a la ventana configurada puede dar 204/autónomo y perder el vínculo. No ampliar ni debilitar esa comprobación sin evidencia de la prueba real.

## Parche 011 — recolector Mission Control

La adaptacion Windows se mantiene separada de `ops/odin/original` en `ops/odin/mission-control`. Ver su README para instalar de forma incremental, sin reinstalar tokens ni alterar el servicio o tarea. Solo se enumeran RPT directos de `C:\ProgramData\SqaMissionControl\servers\operativos\server`, con identidad `operativos`. Se mantiene el corte UTC del paquete definitivo original. La tarea queda deshabilitada hasta la prueba. No hay cambios en PHP, base de datos, Launcher, Controller u OCAP. Verificar los perfiles efectivos de las campanas antes de confirmar su compatibilidad.
