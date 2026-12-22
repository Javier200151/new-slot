# Hotfix 066 — Fracturas ODIN

Se aplica como ZIP incremental en la raíz de `new-slot` sobre los hotfixes recientes. Contiene migración para conservar el antiguo registro de la insignia (nuevo nombre «El rey de las siestas», métrica `unconscious_avg`) y crear uno nuevo para «El hombre de cristal» (métrica `fractures`). Si el nombre antiguo había sido personalizado, no se sobrescribe. La imagen antigua se asigna a la nueva insignia; la antigua queda pendiente de una imagen distinta.

## Interpretación

ODIN MEDICAL proporciona seis estados por jugador: cabeza, torso, brazo derecho, brazo izquierdo, pierna derecha y pierna izquierda. 0 = sin fractura; 1 = fractura; 2 = fractura grave; 3 = entablillado. Cuenta una fractura al entrar en estado 1 o 2 desde un estado sin fractura, o en el primer estado observado de esa zona. Pasar de 1 a 2 o de 3 a 1 no suma otro punto. Se necesita un paso a 0 y una nueva fractura para contar otra en esa zona. 

La extracción pasa de algoritmo 12 a 13. `estadisticas:actualizar --limit=20` irá procesando grabaciones cuya revisión tenga pendiente el nuevo algoritmo. Los originales eliminados o aún no restaurados no podrán recalcularse hasta disponer de ellos. El procesado es gradual y no debe ejecutarse en paralelo con una tarea que ya procese las mismas revisiones.

## Tests

`php artisan test --filter=OdinFractureStatisticsTest`

`php artisan test --filter=CommunityStatisticsTest`

`php artisan test`

Solo después de verificar en `develop` corresponde realizar el merge habitual a producción. Para producción, ejecutar `php artisan migrate --force`, `php artisan optimize:clear` y el comando de actualización histórica de forma controlada. 
