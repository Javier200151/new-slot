# Squad ALPHA — Paquete único de estadísticas 059–065

## Sobre qué versión se aplica

Se aplica sobre `develop` con Hotfix 058 integrado. Incluye los archivos modificados por
Hotfix 059 y la corrección del test SQLite del 059a, por lo que no es necesario aplicar esos
dos ZIP por separado. También puede sobrescribir una instalación que ya tenga 059a.

## Qué incluye

- Insignias separadas con Top 10 y posición real del usuario (059).
- Cursos por año con ediciones finalizadas y cursos con cero ediciones (059).
- Explorar y comparar jugadores, operativos, días, roles, escuadras y mapas.
- Consultas desde el mismo explorador por frecuencia de cursos (incluyendo cero), mapas y addons.
- Estadísticas ODIN existentes por jugador, con selección de métrica y periodo.
- Filtros por addon, actividad, metopa y fechas; comparación entre dos periodos.
- Métricas ODIN y de addons existentes dentro de la zona independiente de análisis.
- Visualizaciones tabla / barras / pastel / dona / líneas / puntos / área y CSV/PNG.
- Selección de una categoría que condiciona la segunda opción del explorador.

## Alcance y límites importantes

- Las participaciones reflejan el ORBAT registrado, no una asistencia certificada.
- Las métricas ODIN personalizadas reutilizan los cálculos existentes: los filtros de
  operativo exacto, addon, día y rol no se aplican a las métricas ODIN hasta disponer
  de una vinculación de esas dimensiones con todas las grabaciones.
- Los rankings de insignias no se mezclan ni se recalculan por estos filtros.
- Compartir escuadra usa el último slot registrado por jugador y evento. En operativos
  históricos migrados, no reconstruye todos los desplazamientos intrapartida.
- La serie de puntos compara categorías frente a su valor; no pretende correlacionar
  dos variables físicas distintas. Pastel/dona muestran un solo periodo.
- Los gráficos muestran hasta 40 categorías (16 en pastel/dona); el CSV exporta todos
  los resultados disponibles de la consulta. Algunas listas se limitan a 1.000 eventos.
- Los indicadores ODIN siguen sujetos a las mismas fuentes y limitaciones previas.
- Para metopas, el periodo se interpreta por la fecha de concesión, no por evento.
- La comparación de periodos conserva los filtros de la consulta principal.
- Este parche no implementa de forma nueva ni modifica las insignias ni las métricas ODIN;
  reutiliza las ya existentes. No añade métricas ODIN que el addon no registre.

## Instrucciones de instalación (Codespaces o local)

1. `git switch develop`
2. Extraer el ZIP en la raíz del repositorio, sobrescribiendo los archivos.
3. `php artisan optimize:clear`
4. `php artisan view:cache`
5. `php artisan test --filter=StatisticsExplorer059Test`
6. `php artisan test --filter=StatisticsExplorerCombinedTest`
7. `php artisan test`
8. `node --check public/js/sqa-statistics-charts.js`
9. Comprobar la vista `/estadisticas` y los filtros con datos reales.

No hacer merge hacia `maquina-virtual` hasta superar los tests y una prueba visual.
No se requieren migraciones, npm ni recompilar assets.
