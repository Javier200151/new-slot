# Parche 032d — cursos impartidos como instructor

Incremental sobre 032c. El tipo Curso no utiliza editor; la fuente correcta
es el ORBAT del evento. La métrica existente `courses_taught` pasa a contar
eventos finalizados de tipo CURSO, un evento por miembro cuya asignación
registrada sea del tipo de slot Instructor. Se reutiliza el modelo de
participaciones de la web: asignación actual o última asignación válida del
histórico si no existe asignación actual. No equivale a certificar asistencia
real. No se asignan puntos por datos ausentes, cursos cancelados, futuros,
borrados, activos o por slots de alumno. Los distintos instructores de un
curso reciben cada uno un registro. Un curso celebrado en dos fechas cuenta
dos veces.

El identificador de métrica, imagen, nombre, descripción, umbrales y
visibilidad personalizados se conservan; el nombre del criterio cambia a
«Cursos impartidos como instructor». La descripción de nuevas insignias por
defecto se corrige. Si se conservaba el texto antiguo en una insignia
existente, puede editarse desde Filament sin sustituir el resto de ajustes.

## LOCAL
- Descomprimir sobre develop.
- php artisan optimize:clear
- php artisan vistas:verificar
- php artisan test --filter=CommunityStatistics
- php artisan test

No fusionar si se detecta un error.

## PROD (después del merge habitual)
- git pull origin maquina-virtual
- docker compose exec php php artisan vistas:verificar
- docker compose exec php php artisan optimize:clear
- docker compose exec php php artisan estadisticas:actualizar --limit=10 --sin-restaurar

Comprobar El instructor en el histórico completo. No se requieren cambios
de esquema, migraciones, reinstalación de ODIN, modificación de grabaciones
ni modificaciones en Windows.
