# ODIN 031 — Mission Control 0.9.0, campañas y supervisión

Base: 030 + 030a, y contrato `spec-odin.md` (16/12/2026). No modifica el Launcher, OCAP ni PBO/DLL. No añade `odin` a `lanzar`.

- API de actividades: `odin` booleano procedente de `odin_enabled` (también en las opciones de eventos).
- Se conserva la autorización estricta de Laravel. Los arranques automáticos sólo se autorizan con un evento elegible, identidad y PBO verificados por el flujo de 030. `mision.odin=false` es exclusión expresa; no crea una autorización positiva automática. Una inclusión explícita no concede autorización por sí sola. Un lanzamiento local sin un evento verificable sigue sin autorizarse. Las excepciones manuales autorizadas desde web siguen vigentes.
- Para campañas el monitor exige que el ID comunicado corresponda a la campaña de la actividad. Fuente `campana_` + nombre de campaña normalizado con guiones bajos: `campana_pacific_shield`, `campana_hostile_sword` (catálogo real anterior). No usa el RPT normal si falta la fuente esperada. Si el agente usa otros identificadores, contrastar catálogo antes de ampliar; nunca adivinar por el RPT más reciente. Se mantienen los filtros de proceso, sesión y frescura de 030a.
- Ajuste independiente `telegram_odin_notice_minutes` (1–120, 10 por defecto), en Servidores de juego > Configuraciones > Telegram. El scheduler existente corre cada minuto. El primer aviso se envía en el siguiente tick después del umbral, y los sucesivos sólo al cambiar de estado. Se actualiza la antigua plantilla estándar exacta al renderizar; una plantilla personalizada permanece intacta. Variable `{comprobacion}`. El aviso manual se identifica como tal y siempre incluye el resultado real.
- Botón `Comprobar ODIN ahora` en Configuraciones y Operativos, con el permiso existente de configurar servidores. Consulta sin esperar al umbral, muestra modal con resultado y confirma si Telegram se envió. Sólo al chat SERVER guardado y habilitado, nunca NETWORK ni agente simulation. No altera la deduplicación del scheduler ni ejecuta órdenes. Límite 1 consulta manual por usuario cada 15 s. Si el envío no es posible el modal muestra el resultado igualmente.
- Etiquetas fijas de OCAP/ODIN, restauración y confirmaciones existentes.

## Despliegue

Develop: migrar, ejecutar `php artisan test --filter=Odin`, `php artisan test --filter=PublicActivityGameOptionsTest`, `php artisan test --filter=MissionControl`, suite completa y JS. No merge sin pruebas. PROD: migrar y limpiar caché. Conservar `ODIN_AUTOMATIC_POLICY_ENABLED=true`, `ODIN_REQUIRE_WEB_POLICY=true`, `ODIN_MONITOR_LOG_SOURCE=servidor`. No modificar secretos ni pruning.

Windows: ZIP separado, instalar sólo con todos los procesos Arma detenidos para cambiar el perfil y reiniciar Mission Control. Ver LEEME del paquete Windows. Mantiene recolector con puente de archivo, fecha de corte y estado existentes.

## Validación real pendiente

Consultar `/api/actividades/259` y comprobar el nuevo booleano. Arrancar un evento normal automático con ODIN, confirmar política record y muestras; probar deshabilitado. Probar Pacific Shield con fuente y ruta de campaña, esperar el aviso configurado y probar botón manual antes del umbral; confirmar que llega al grupo SERVER y se muestra el modal. Finalizar misión y confirmar archivo local, importación y grabación ligada al evento. Probar recuperación en caliente de 030 si fuese necesario, no asumir que recupera muestras anteriores. Si falla la autorización inicial del addon, sigue siendo necesaria la recuperación manual o la mejora de reintento por su autor. No se recompila el addon en este parche.
