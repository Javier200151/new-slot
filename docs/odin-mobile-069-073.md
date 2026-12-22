# ODIN móvil · Hotfix 069-073

Requiere viewer.html de Hotfix 058 como base. No se modifican addons ni Laravel.

## Comportamiento
- Teléfonos hasta 650px o pantallas táctiles de hasta 900px: modo móvil.
- Vertical: mapa, barra de reproducción y navegación inferior fija; paneles como hojas inferiores.
- Horizontal: barra de reproducción compacta; paneles laterales de hasta 350px.
- Jugadores, Médico, Equipo, Estadísticas y Vehículo utilizan los mismos elementos que escritorio.
- La selección del jugador sigue siendo accesible desde la lista; «Seguir jugador» recentra.
- Arrastrar el mapa rompe el seguimiento; dos dedos hacen zoom y también rompen el seguimiento para permitir el zoom sobre el punto del gesto.
- Retroceder o avanzar 10 segundos no cambia el usuario seleccionado.

## Comprobaciones manuales
- Probar vertical y horizontal (Android Chrome, iOS Safari), ocultación de barras del navegador, paneles, botones y selección.
- Revisar RPT enlazado desde una insignia (minuto y jugador, niebla de guerra normal).
- Verificar seguimiento, zoom con dos dedos, cambio de velocidad, evento, mapas y visor de escritorio.
- Comprobar modo global solo en cuentas autorizadas.

## Tests
`node --test tests/Js/odin-*.test.cjs`
`php artisan test --filter=Odin`
`php artisan test`
