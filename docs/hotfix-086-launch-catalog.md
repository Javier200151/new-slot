# HOTFIX 086 — Catálogo privado de lanzamiento (Laravel)

## Diagnóstico
DAILY ROUTINE (id 247) tiene PBO y addons, pero la API pública `/api/actividades` excluye actividades sin eventos publicados. Mission Control consulta ese catálogo y devuelve `aviso`, bloqueando su lanzamiento. La actividad no está mal configurada.

## Nuevo contrato privado
- `GET /api/mission-control/catalogo-actividades?page=1&per_page=100` (solo lectura, JSON).
- Requiere `SQA_MC_ENABLED=true` y `SQA_MC_SECRET` (mínimo 32 caracteres).
- Cabeceras HMAC: `X-SQA-Timestamp` (Unix, tolerancia 120 s), `X-SQA-Nonce` (16 bytes hex, un uso en 180 s), `X-SQA-Signature` (SHA256 HMAC).
- Firma calculada con `MissionControlClient::signature(secret, timestamp, nonce, 'GET', '/api/mission-control/catalogo-actividades', '')`. Sin parámetros de consulta en la ruta firmada; HTTPS obligatorio para transportar la firma.
- Respuesta `{data:[{id,nombre,pbo,addons,odin,ocap,campana,evento_proximo}],meta:{pagina_actual,por_pagina,total_candidatas,ultima_pagina}}`.
- El siguiente evento es el próximo ACTIVO/BORRADOR; `null` si no existe.
- Actividades normales: solo si su PBO está subido y sincronizado; campañas persistentes: PBO centralizado en la campaña, a verificar físicamente por Mission Control.
- No se cambia `/api/actividades`, no se exponen borradores a usuarios anónimos ni se devuelve contenido privado de la actividad.

## Necesario en Mission Control (autor externo; no modificado)
1. Consumir el catálogo privado firmado, recorriendo sus páginas completas; no utilizar el catálogo público para la autorización de lanzamiento.
2. Verificar el PBO en disco, comprobar addons y rechazar asociaciones ambiguas (varias actividades con un mismo PBO) antes de devolver `aviso=null`.
3. Admitir actividad sin evento y asociar, cuando corresponda, el evento ACTIVO/BORRADOR próximo.
4. Mantener el PBO y perfil de campaña persistente y datos ALiVE; no alterar el comportamiento ODIN que solo enlaza grabaciones en la ventana temporal real.
5. Mantener las comprobaciones y permisos de `POST /panel/lanzar`: el panel web no sorteará los avisos del agente.

## Tests
```
php artisan test --filter=MissionControlLaunchCatalog086Test
php artisan test
node --test tests/Js
```

La integración extremo a extremo requiere un cambio separado en Mission Control con autorización de su autor.
