# Hotfix 077 — Mission Control 0.9.2

**Aplicar SOLO en `develop` y sin cambiar Launcher ni SQA-BRAIN.**

```powershell
git switch develop
php artisan optimize:clear
php artisan view:cache
node --check public/js/filament-game-servers-control.js
node --test tests/Js
php artisan test --filter=MissionControl
php artisan test --filter=OdinMissionControlIntegrationTest
php artisan test
```

## Validación en simulación (NO contra los servidores reales)

- Compara /admin/servidores-juego con el panel de Mission Control 0.9.2.
- Revisa campaña nueva (`nueva=true`, `progreso=null`), campaña con progreso y campaña no configurada.
- Prueba `Recargar` y verifica el mensaje `aviso` literal.
- Con un servidor simulado detenido y permisos adecuados, confirma que `panel/lanzar` recibe el `id` de la misión.
- Comprueba que las reservas ODIN se cancelan ante un HTTP 4xx y que los lanzamientos sin evento no inventan una reserva.
- Comprueba los controles de las Academias, reinicio diario, lanzamiento automático, avisos y logs.
- Comprueba que el control OCAP no aparece, pero que los enlaces OCAP antiguos de los eventos siguen visibles.
- Para un servidor real NUNCA lanzar/reiniciar/parar como prueba durante un operativo.

**Sin migraciones.** Requiere Mission Control 0.9.2 o compatible con `GET /panel/misiones` y `POST /panel/lanzar`; versiones anteriores de Mission Control no ofrecen esos endpoints.
