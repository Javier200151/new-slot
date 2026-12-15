# ODIN 030 — Arranque gestionado, supervisión y recuperación

## Alcance y límites

- El código Laravel es incremental sobre develop + 029a. No modifica ni instala el Launcher, OCAP, el PBO original, la DLL ni el recolector de Windows.
- El arranque programado lo sigue realizando Mission Control. El resolver original recibe `instance_id`, servidor, perfil, nombre de misión, terreno y `observed_at`.
- Una solicitud manual pendiente tiene prioridad y conserva cualquier excepción `record`/`skip`. Para una solicitud sin política pendiente, Laravel verifica por HTTPS/HMAC el estado real de Operativos (`/salud`, `/servidores`), exige modo `windows`, identidad del evento, PBO/terreno y `desde` del proceso. No se hace coincidencia por título ni por cercanía de fecha únicamente. Se consulta fuera del bloqueo de BD, con timeout 1+2 s para ajustarse a los 5 s del DLL.
- El evento debe estar activo, ser una operación Arma 3 y el proceso debe corresponder al intervalo razonable del evento. El PBO normal debe coincidir con `activities.pbo_path`. En campaña persistente se exige el ID de campaña indicado por Mission Control y la identidad de PBO de su estado real. Un lanzamiento gestionado desde cualquier origen con evento exacto puede heredar el valor de la actividad si no existe excepción manual. Un lanzamiento sin evento no adquiere automáticamente autorización nueva.
- Se registra `automatic_started_at` y `actor_id=0` (sistema, no usuario humano). Una política reclamada para el proceso actual se reutiliza; una nueva ejecución del mismo PBO no hereda la política antigua. La importación conserva las verificaciones 023–024, y no se modifica el histórico.
- Si faltan los datos de identidad, se desconoce el modo, la consulta falla, existe una autorización incompatible o la solicitud está anticuada, se mantiene el cierre seguro HTTP 409. No se cambia `ODIN_REQUIRE_WEB_POLICY=true` ni `ODIN_LAUNCH_ON_ERROR=skip`.
- Límite del contrato actual: el `fn_recorder.sqf` original solo consulta una vez. Si el agente aún no expone el evento en ese momento, o hay un fallo temporal de red, no existe garantía de recuperación automática con el PBO actual. Se aporta una recuperación manual autorizada y una propuesta de reintento para validar con el autor. No afirmar que una misión está grabada por el mero checkbox o por tener cargado el addon.

## Telegram

Se amplía el comando existente `sqa:mission-control-telegram` (scheduler cada minuto). A partir de 600 s desde `desde` del proceso real, consulta el catálogo RPT y lee como máximo 200 KiB del RPT principal que corresponde a ese arranque. Se excluyen HC, otros procesos y resultados ambiguos. El nombre del RPT se compara con el inicio en la zona horaria Europe/Madrid del dedicado.

Se exige una muestra `ODIN PLAYER` reciente (hasta 90 s; se calcula con el UTC de la sesión y segundos transcurridos), no basta `ODIN START`. `END` cierra la sesión. Si el START está en el fragmento, su launch_id debe coincidir con la política. Si el fragmento comienza dentro de la sesión, se confirma la telemetría y la política del proceso, pero la vinculación exacta se verifica al importar. Un RPT ilegible da «sin verificar». Una misión vacía no se da por grabada ni se confunde con un fallo. La ausencia de muestras puede deberse también a jugadores no vivos o al estado de la misión.

El bot conserva el chat SERVER, filtros por plataforma y preferencias actuales. Envía un primer estado a partir de T+10 y avisa cuando cambia (por ejemplo, no grabando → grabando → no grabando). Se reutiliza la tabla de entregas para deduplicar; no se añade otro bot, ni comandos Telegram de ejecución remota. Plantillas editables en Servidores de juego → Configuraciones. Si no se puede identificar siquiera el proceso o consultar el agente, no se puede calcular el T+10 y no se inventa una confirmación; consultar el diagnóstico de abajo.

## LOCAL — develop

Integrar incremental 030 sobre 029a. CMD como administrador:

```cmd
cd /d J:\SQA\NewSlot\github\new-slot
php artisan migrate
php artisan optimize:clear
php artisan test --filter=OdinAutomaticPolicyTest
php artisan test --filter=OdinLiveTelemetryTest
php artisan test --filter=OdinLaunchPolicyTest
php artisan test --filter=OdinStrictPolicyTest
php artisan test --filter=MissionControl
php artisan test
node --test "tests/Js/*.test.cjs"
```

La nueva opción está desactivada por defecto. Los tests la activan explícitamente con un agente ficticio. No apuntar los tests a Windows ni al bot real.

## PROD — después de tests y merge autorizado

Respaldar BD. Añadir a `.env`:

```dotenv
ODIN_AUTOMATIC_POLICY_ENABLED=true
ODIN_MONITOR_LOG_SOURCE=server
```

Mantener `ODIN_REQUIRE_WEB_POLICY=true`, `ODIN_LAUNCH_ENABLED=true`, la configuración existente de tokens y perfil, y la configuración del archivo/mapas. No cambiar PRUNE. Aplicar migración y limpiar configuración:

```bash
cd /opt/new-slot-git/new-slot
docker compose exec php php artisan migrate --force
docker compose exec php php artisan optimize:clear
docker compose exec php php artisan schedule:list
docker compose exec php php artisan odin:estado-directo --diagnostico
```

El comando de diagnóstico es de solo lectura y no envía Telegram. Si la fuente principal del RPT del agente usa otro ID, configurar `ODIN_MONITOR_LOG_SOURCE` con el ID real de la fuente principal (no un HC). No desactivar la política estricta para sortear un error de identificación. En una ejecución controlada, verificar `modo=windows`, `desde`, `evento.id`, `mision.pbo`, `record` y `ODIN PLAYER`. El scheduler debe estar ejecutándose como en el bot actual.

## Recuperación en caliente

En Filament → Servidores de juego → Operativos → «Recuperar ODIN en caliente», visible a gestores de arranque cuando el servidor está activo, copiar el código. También disponible en `ops/odin/mission-control/Recuperar-ODIN.sqf`.

Ejecutar **una vez en la consola de depuración de Arma 3 con SERVER EXEC**, como administrador del servidor. No ejecutar LOCAL ni GLOBAL. El código vuelve a consultar Laravel mediante el addon original; solo inicia si obtiene `record` y un UUID, no si hay `skip`, si no hay addon, si la misión terminó o si el grabador ya fue inicializado. No añade manejadores duplicados. No restaura telemetría anterior a la recuperación. El resultado se escribe únicamente en el RPT del servidor.

Windows, PowerShell:

```powershell
$rpt = Get-ChildItem 'C:\ProgramData\SqaMissionControl\servers\operativos\server' -Filter '*.rpt' -File | Sort-Object LastWriteTime -Descending | Select-Object -First 1
Get-Content -LiteralPath $rpt.FullName -Tail 1000 | Select-String '\[ODIN RECOVERY\]|\[ODIN\] Launch |ODIN START|ODIN PLAYER' | Select-Object -Last 12
```

PROD:

```bash
docker compose exec php php artisan odin:estado-directo
```

Esperar a la siguiente comprobación del bot; comprobar que pasa a grabando. Si el addon no está cargado o el grabador existe pero dejó de muestrear, no lanzar otro grabador a ciegas: requiere diagnóstico del autor.

## Propuesta al autor del addon (no instalar directamente)

`ops/odin/propuestas/fn_recorder.managed.sqf` es una variante de fuente del postInit original para revisión: repetir la consulta cada 15 s cuando no se recibe una decisión con UUID, detener el reintento ante `skip` explícito, iniciar una única vez ante `record` autorizado, y compartir el bloqueo con la recuperación manual. No es un PBO y no se carga desde la web. El autor debe confirmar la integración con su modo autónomo, probarlo en Arma 3 y entregar su addon validado. No se modifica la DLL ni la lógica de muestreo. Con el addon actual no se puede garantizar el reintento autónomo tras un error inicial.

## Prueba controlada

1. Programar evento Arma 3 ACTIVO con ODIN habilitado, PBO sincronizado y autoarranque activo. No lanzar manualmente. Verificar identidad, política y telemetría.
2. A los diez minutos desde el arranque, comprobar el bot. Si no hay jugadores, debe indicar espera o sin verificar; al entrar jugadores debe actualizar a grabando cuando existan muestras.
3. Repetir con ODIN deshabilitado: no iniciar grabación; comprobar skip y alerta si aparecen muestras inesperadas.
4. Simular un fallo de consulta inicial solo en una prueba, no durante un operativo real. Restablecer el servicio y probar SERVER EXEC, comprobando que se inicia una única sesión y que se mantiene su autorización e importación.
5. Probar reinicio de misión dentro de un mismo proceso y nueva ejecución del mismo PBO con distinta configuración. Verificar que se conserva la política correcta y no se hereda una de un proceso anterior.
6. No tocar los mecanismos de archivo o la limpieza de mapas/grabaciones. Probar importación normal al cerrar el operativo.
