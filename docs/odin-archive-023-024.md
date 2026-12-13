# ODIN 023–024: instalación por fases

## Condiciones
Integrar en develop después de 022a. Ejecutar migraciones y tests de ODIN, suite PHP completa y JS antes del merge. Respaldar MySQL, almacenamiento privado ODIN y Windows. No cambiar Launcher/OCAP/PBO/DLL. Parar todos los procesos Arma antes de cambiar el entorno de servicio. La instalación independiente de Mods_server queda aplazada.

## Producción
Con el merge validado, hacer pull --ff-only de maquina-virtual. Editar las claves existentes del .env, sin duplicarlas ni imprimir tokens:

```dotenv
ODIN_REQUIRE_WEB_POLICY=true
ODIN_ARCHIVE_ENABLED=true
ODIN_ARCHIVE_PRUNE_ENABLED=false
ODIN_ARCHIVE_MIN_FREE_MIB=2048
ODIN_ARCHIVE_CUTOFF_UTC=2026-12-08T14:35:44.0388115Z
ODIN_MAX_RPT_KIB=131072
ODIN_MAX_EXPANDED_RPT_KIB=1048576
ODIN_JOB_TIMEOUT=600
DB_QUEUE_RETRY_AFTER=750
```

Conservar las demás claves, incluyendo URL, hashes y perfil. Confirmar que config/queue.php toma DB_QUEUE_RETRY_AFTER. El cambio de retry_after afecta a la conexión database; verificar otros workers. Los límites son objetivos sujetos a prueba de carga. El disco debe disponer de espacio suficiente; no aplicar prune de Docker.

```bash
docker compose exec php php artisan migrate --force
docker compose exec php php artisan optimize:clear
docker compose -f docker-compose.yml -f ops/odin/compose.worker.yml up -d --force-recreate odin-worker
docker inspect new-slot-odin-worker-1 --format '{{json .Config.Cmd}}'
docker compose exec php php artisan odin:auditar-politicas
docker compose exec php php artisan odin:archivo
```

Revisar las grabaciones antiguas no vinculadas; bloquear solamente UUID confirmados como no autorizados mediante `odin:auditar-politicas --bloquear=UUID`. No se borran archivos. Las grabaciones antiguas sin vínculo no se pueden clasificar automáticamente con certeza. La migración cierra políticas activas anteriores: iniciar un lanzamiento nuevo desde la web. Con modo estricto los lanzamientos externos sin política no se autorizan; la continuidad se conserva hasta parada web o sustitución por nuevo lanzamiento, con límite de seguridad de 24 horas. No iniciar otro proceso fuera de la web durante una política activa. Si el addon no consulta el resolver, Laravel rechaza la importación automática pero no controla físicamente el PBO.

## Windows (PowerShell administrador)
Con los scripts del paquete Windows en una misma carpeta, desde dicha carpeta:

```powershell
.\Configurar-ODIN-Politica.ps1
.\Configurar-ODIN-Politica.ps1 -Aplicar
Restart-Service SqaMissionControl
.\Instalar-ODIN-Archivo.ps1
Get-ScheduledTask -TaskName ODIN-Archivo-Web,ODIN-Recolector-Web
Get-Content 'C:\ProgramData\ODIN-Web\archivo-web.log' -Tail 30
```

Reiniciar SqaMissionControl exclusivamente con todos los servidores detenidos. El cambio de registro solo establece ODIN_LAUNCH_ON_ERROR=skip y conserva el resto. El nuevo proceso SYSTEM usa DPAPI y la fecha de corte existentes. No reiniciar importaciones.json. Confirmar en Filament que el puente registra inventario y objetos verificados. Luego, para delegar subidas al puente:

```powershell
.\Actualizar-ODIN-RecolectorArchivo.ps1 -SoloArchivo
```

El actualizador verifica hash de versión instalada, guarda copia de seguridad y conserva archivos de estado. Sin -SoloArchivo mantiene las subidas directas. No desactivar el recolector original. El puente trabaja en serie; una transferencia grande puede retrasar consultas. La tarea no elimina originales ni revisiones de Windows. El espejo web-revisiones no sustituye un backup independiente.

## Pruebas reales
1. Lanzar desde web con ODIN desactivado; verificar skip, reiniciar misión y verificar skip otra vez. Con activado, verificar record e importación. Probar parada y nuevo lanzamiento.
2. WATCHTOWER del 11/12: inventario debe detectar la sesión con launch_id 279cf0e3-03bf-4b5f-a660-581541b5bb0c. Verificar recepción, worker, catálogo y reproducción. El mapa puede requerir asociación independiente. No borrar el gzip original.
3. Verificar en Sistema > Sincronización ODIN los estados y copias SHA-256. Comprobar el scheduler de Laravel (`php artisan schedule:list`); `odin:archivo --aplicar` se programa cada cinco minutos y no borra con el flag false.
4. Solo tras verificar copias, backup independiente y recuperación en un entorno de prueba, activar ODIN_ARCHIVE_PRUNE_ENABLED=true y limpiar caché de configuración. No activar si faltan verificaciones. La limpieza protege las últimas 10 visibles, copias manuales/publicaciones, objetos sin copia verificada y acceso reciente (24h por defecto). El cupo histórico de 3 GiB limita recuperación, no garantiza que todo ODIN ocupe menos de 3 GiB. Las revisiones antiguas de tamaño superior al límite de subida se conservan. El inventario no reconstruye sesiones que nunca tuvieron datos ODIN. Si falta un archivo en Windows se mantiene el catálogo pero la recuperación puede fallar. El visor conserva arrays de muestras en RAM del navegador; medir WATCHTOWER real.
5. Probar selección histórica, 202/Cargando archivo, restauración con el mismo UUID y enlaces, y permisos de grabaciones ocultas/bloqueadas. No simular borrando la única copia. Para rollback tras evicciones, rehidratar primero; no desactivar el puente mientras falten revisiones locales.
