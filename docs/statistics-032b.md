# Parche 032b – visibilidad ODIN
Incremental sobre 032a. Extraer el ZIP en la raíz de develop.
## LOCAL
- php artisan optimize:clear
- php artisan test --filter=CommunityStatistics
- php artisan test --filter=Odin
- php artisan test
No fusionar antes de validar los tests.
## PROD, después del merge habitual
- git pull origin maquina-virtual
- docker compose exec php php artisan optimize:clear
- docker compose exec php php artisan estadisticas:actualizar --limit=10 --sin-restaurar
Sin migraciones, cambios .env, modificaciones al dedicado o reinicio de ODIN.
## Verificación
1. Elegir una grabación pública de un operativo oficial finalizado con jugadores identificados.
2. Cambiar el ojo a oculto: comprobar que la contribución desaparece de rankings, estadísticas individuales y duraciones ODIN; el titular histórico de las insignias ODIN se recalcula con el resto de datos.
3. Mostrarla de nuevo: si ya se analizó, recuperar su contribución aun sin RPT local. Si no se había analizado, dejar transcurrir el ciclo de cinco minutos o ejecutar el comando. Si ya no está en caché y existe un objeto histórico verificado, la tarea habitual puede solicitarlo.
4. Si el cálculo de insignias falla durante el cambio de visibilidad, el cambio permanece válido, el error queda registrado y el ciclo programado vuelve a calcularlas.
El ojo no sustituye los controles de integridad: una grabación sin evento enlazado, bloqueada, con una revisión no lista o sin muestras no entra. Los rankings mantienen la exigencia de operativo oficial finalizado y la identificación inequívoca de miembros. Las estadísticas web (inscripciones, rachas, cursos, etc.) no dependen de ODIN.
