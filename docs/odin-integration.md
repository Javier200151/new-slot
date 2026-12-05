# ODIN — fase 1 (Laravel)
Contrato técnico 1.0, 05/12/2026. No activar en producción todavía.

## Desarrollo
- `ODIN_ENABLED=true` en el .env local; ejecutar migraciones y optimize:clear.
- /odin usa el layout público de Squad ALPHA, exige sesión y permiso odin.view.
- Roles: odin.view, odin.import, odin.publish. Solo admin por defecto.
- El catálogo aplica adicionalmente el permiso existente de lectura de eventos por tipo, plataforma Arma 3 y exclusión de eventos/actividades borrados. Sin evento vinculado: solo admin.
- operativo_id / operation_id corresponde a events.id, no a activities.id.
- GET catálogo, metadatos y contenido implementados. Solo revisiones listas con PLAYER válido (contador a establecer por el futuro importador). Paginación 25. No se expone el original.
- Disco odin privado no servido por Laravel. Originales futuros en imports/{uuid}.rpt; revisiones en revisions/{uuid}.rpt. No reutilizar ni sobrescribir una revisión.
- Esquema de importaciones y revisiones con unicidad por servidor/hash y servidor/sesión. IDs de evento/usuario conservados como referencias lógicas: no convertir un evento borrado en grabación sin vincular.
- El campo started_at debe escribirse en UTC. El catálogo muestra Europe/Madrid.

## Bloqueantes
Solicitar código fuente del visor ODIN (HTML/JS/CSS, parser, dependencias, licencia/permiso de integración, instrucciones de build), RPT anonimizados reales (dos sesiones, incompleta y continuación, todos los tipos de registro), especificación de formato exacto START/PLAYER/END/DETAIL/EVENT/CONTACTS/MEDICAL y tiempo, catálogo de servidores y reglas de publicación/redacción. Confirmar si ID operativo es events.id.

No se ha implementado importación ni cola, parser, reproducción/Atlas, enlaces públicos ni aprobación/revocación. No aceptar archivos hasta poder validar el formato y límites de recursos. La publicación debe usar copia inmutable revisada y redactada, nunca los registros originales sin revisión. Antes de activar enlaces, excluir tokens de logs de acceso de Caddy/proxy, auditoría y referrer; aplicar no-store. No usar la niebla de guerra como control de acceso.

## Próximas fases
Importador streaming con límites y cola dedicada, idempotencia y divergencias; conectar visor real con API del contrato, Atlas/capas; revisión y exportación pública inmutable; pruebas end-to-end con muestras reales. Confirmar límites PHP/Caddy y worker antes de habilitar cargas.
