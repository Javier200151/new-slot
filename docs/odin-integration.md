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
- Importación manual hasta 16 MiB, máximo 64 sesiones, en cola Laravel (php artisan queue:work).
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
- Definir e implementar identidad de servicio para el recolector Windows y asociación automática de eventos. No publicar el endpoint de servicio sin autenticación específica.
- Confirmar autorización de redistribución de recursos gráficos/cartográficos y atribución.

## Diagnóstico de subida RPT
- En el PHP que atiende HTTP, `upload_max_filesize` debe ser al menos 16M y `post_max_size` debe ser mayor (por ejemplo 20M), para incluir el formulario multipart. Comprobar también cualquier límite de cuerpo del proxy y reiniciar el servicio PHP tras cambiar su configuración.
- Un HTTP 413 puede proceder de PHP, Laravel o el proxy incluso con un archivo inferior a 16 MiB. HTTP 422 indica archivo o campos inválidos; un estado pendiente prolongado requiere comprobar el worker de la cola.
- Los valores de PHP CLI pueden diferir de los del servicio HTTP.
