# Parche 032 — estadísticas e insignias
Base reconstruida de los últimos ZIP entregados; la instalación es incremental sobre develop con los parches anteriores hasta 031a. No modifica Windows ni el Launcher. 
## LOCAL
1. Descomprimir sobre la raíz de develop. No sustituir .env.
2. php artisan optimize:clear
3. php artisan migrate (solo base de desarrollo)
4. php artisan test --filter=CommunityStatistics
5. php artisan test
6. node --test "tests/Js/*.test.cjs"
7. Revisar Administración > Sistema > Insignias estadísticas; crear una insignia, modificar sus criterios y comprobar ambos perfiles.
8. php artisan estadisticas:actualizar --sin-restaurar (solo datos locales; revisar salida).
No fusionar a producción antes de superar las pruebas y revisar el diff.
## PROD (solo tras validar y fusionar)
git pull en maquina-virtual; docker compose exec php php artisan migrate --force; docker compose exec php php artisan optimize:clear.
docker compose exec php php artisan estadisticas:actualizar --sin-restaurar
Comprobar docker compose exec php php artisan schedule:list. La tarea cada cinco minutos analiza hasta tres revisiones locales y solicita como máximo una restauración histórica pendiente, respetando espacio y verificación del archivo. Puede deshabilitar temporalmente el borrado de caché con ODIN_ARCHIVE_PRUNE_ENABLED=false en caso de errores de extracción.
## Límites / decisiones
- La racha mide jornadas con inscripción final registrada, no una asistencia certificada; agrupa los operativos oficiales finalizados de martes y viernes por fecha Europe/Madrid. Cursos y cancelaciones no rompen la racha. Las inscripciones a cursos y, desde 032d, las asignaciones de instructor por tipo de slot del ORBAT son datos registrados por la web; no equivalen a asistencia o impartición certificada.
- Addons: cuenta el catálogo addon_ids explícito de cada actividad, una vez por evento finalizado. No hay un historial de presets utilizados: no se inventa. Las configuraciones actuales de una actividad pueden cambiar retroactivamente.
- ODIN: desde 032b, la visibilidad de la grabación en el catálogo ODIN es el criterio de inclusión, también para importaciones manuales y grabaciones históricas sin lanzamiento asociado. Se requiere evento enlazado, revisión vigente lista con muestras, grabación no bloqueada por la política web y miembro identificado de forma inequívoca en el ORBAT. Los rankings de operativos mantienen el filtro de operación oficial finalizada. Ocultar excluye inmediatamente los agregados sin borrarlos; volver a mostrar reutiliza los ya calculados y las nuevas extracciones/restauraciones las realiza la tarea programada. Alias ambiguos o usuarios que cambiaron nickname quedan sin asociar. Al analizar una revisión nueva se reemplazan los agregados en una transacción. No se eliminan por retirar el RPT del caché.
- Umbrales iniciales experimentales para el videojuego (correlaciones de telemetría, no modelos físicos): muestras separadas hasta 8 s, causas hasta 5 s; explosiones hasta 15 unidades de mapa, caída vertical >=4 en un intervalo válido; AT observado contra contacto hostil a <=8 unidades de mapa. Lanzamientos no evaluables (sin detección suficiente de objetivo / detonación) se excluyen del porcentaje; min_samples usa lanzamientos evaluables.
- Las métricas sin evento disponible, como quién reanima/trata a otro jugador, se mantienen pendientes y no adjudican medallas. El tiempo inconsciente usa intervalos observados; las muestras incompletas no equivalen a una misión completa sin inconsciencias. Las inconsciencias observadas al iniciar una grabación parcial no se cuentan como transición.
- Insignias activas: empate conserva titular; en ausencia de titular se usa ID estable. Las medallas de mayor valor no se entregan por valor cero. El filtro temporal no modifica al poseedor histórico. La actualización es cada cinco minutos o manual desde Filament. Los símbolos iniciales son temporales y pueden sustituirse por PNG/WebP/JPEG.
- El runtime de desarrollo de este ZIP no incluía PHP ni Composer: se añadió PHPUnit de prueba y se ejecutó el test JS nuevo; el usuario debe confirmar suite PHP en develop antes de merge.
