# Parche 032e, revisión 2 — El cazador de helicópteros

Sustituye completamente al primer 032e (precisión AA). Incremental sobre
032d o instalable encima del primer 032e. La insignia activa y pública
por defecto utiliza el criterio `heli_destroyed`: número histórico estimado
de derribos de helicópteros hostiles, sin mínimo de lanzamientos,
con adjudicación dinámica y filtro histórico como el resto.

## Criterio de derribo

El resultado se basa en la telemetría del simulador, no en bajas de
soldados ni en puntería de armas normales. Se exige:
- Registro del lanzamiento por un jugador y del correspondiente efecto
  del misil o cohete, con el mismo identificador ODIN. Categorías de
  proyectil virtual: AT, AA y cohetes/misiles genéricos.
- Contacto del subtipo Helicopter, operativo y hostil observado por el
  jugador en los cinco segundos anteriores al efecto.
- Observación del mismo identificador de contacto como destruido en
  los doce segundos posteriores al efecto, aunque ya no tenga comandante
  y la relación de ese resto se registre como desconocida.
- Proximidad espacial de 15 metros entre el efecto y la posición
  observada del helicóptero o su resto. Se tolera una pequeña reordenación
  de los registros.
- Un solo actor compatible y un solo derribo por contacto en la sesión.
  Si existen efectos compatibles de distintos jugadores (o de un origen
  desconocido), no hay adjudicación a ninguno.

Los valores anteriores son umbrales de correlación de datos de Arma 3.
No prueban causalidad. Si ODIN no observa la destrucción explícita, no se
cuenta, aunque el vehículo desaparezca. Por ello puede haber derribos
reales del juego sin datos suficientes. No se confunde un vehículo vacío
pero intacto con un vehículo destruido. El criterio no depende de la
clasificación del misil como antiaéreo y mantiene la métrica AT anterior
sin cambios.

## Explosiones e inconsciencias

Se cuenta la transición de consciente a inconsciente cuando ODIN ha
registrado un efecto explosivo a 15 metros o menos y dentro de los cinco
segundos previos, desde la última muestra consciente. No se exige que el
registro indique la causa médica exacta ni el tipo de explosivo concreto.
Las explosiones posteriores a la transición y las muestras repetidas
de inconsciencia no cuentan. Sólo pueden utilizarse las explosiones que
ODIN haya registrado como efectos explosivos; no se inventan los datos
de una mina u otra explosión no registrada. Si hay evidencia de fuego
aliado y explosión ambas categorías pueden describir el mismo episodio,
pero el total de inconsciencias sólo aumenta una vez. Para las atribuciones
por fuego aliado se exige igualmente un impacto previo a la transición,
sin alterar el contador independiente de impactos aliados.

## Persistencia y despliegue

El extractor cambia a versión 3 y reprocesa las revisiones públicas
disponibles. No elimina agregados históricos si el RPT ya no está local;
el procesamiento posterior puede restaurar archivos archivados y visibles.
Una grabación oculta no contribuye a ningún ranking. No se requiere
modificar el esquema, sólo migraciones de datos para añadir la nueva
insignia y, si el primer 032e se instaló, corregir su criterio. El nombre,
imagen, estado y personalizaciones se conservan; el antiguo mínimo de tres
lanzamientos por defecto se sustituye por cero y la adjudicación anterior
se invalida. Los otros criterios AA provisionales del primer 032e se
retiran del catálogo: si se creó manualmente alguna insignia con ellos,
se debe elegir otro criterio en Filament.

## LOCAL
- Descomprimir sobre develop.
- php artisan optimize:clear
- php artisan migrate
- php artisan vistas:verificar
- php artisan test --filter=CommunityStatistics
- php artisan test

## PROD (sólo tras superar las pruebas y hacer el merge habitual)
- git pull origin maquina-virtual
- docker compose exec php php artisan migrate --force
- docker compose exec php php artisan vistas:verificar
- docker compose exec php php artisan optimize:clear
- docker compose exec php php artisan estadisticas:actualizar --limit=10 --sin-restaurar

La última orden procesa como máximo diez grabaciones locales por ejecución.
El procesamiento programado continúa con las restantes. Los registros
históricos deberán reprocesarse para reflejar los cambios de criterio.
No requiere instalaciones ni modificaciones en Windows.
