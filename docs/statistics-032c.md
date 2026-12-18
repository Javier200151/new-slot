# Parche 032c — perfil y regresión de sintaxis Blade

Incremental sobre el 032b. La vista de Mi perfil contenía una directiva
`@php(...)` seguida más adelante por un bloque `@php ... @endphp`.
La compilación de bloques puede capturar el HTML intermedio y producir el
error PHP «unexpected token class». Se sustituyen las directivas abreviadas
en las vistas modificadas por 032 por bloques delimitados.

## LOCAL
- Descomprimir sobre develop.
- php artisan optimize:clear
- php artisan vistas:verificar
- php artisan test --filter=AllBladeSyntaxTest
- php artisan test

No fusionar si el comando o los tests devuelven un error.
Conservar el nuevo test en todos los parches futuros; forma parte de la
suite normal de PHPUnit. No necesita cargar datos de usuarios ni renderizar
las páginas para detectar errores sintácticos de sus plantillas.

## PROD — después del merge habitual
- git pull origin maquina-virtual
- docker compose exec php php artisan vistas:verificar
- docker compose exec php php artisan optimize:clear

Comprobar Mi perfil (/perfil), un perfil público y Estadísticas iniciando
sesión con un usuario que pueda ver las estadísticas. Verificar que se
muestran el rol, las insignias y las métricas que correspondan.

No se necesitan migraciones, cambios ODIN o Windows ni reconstrucción de
las imágenes Docker.

## Alcance
El comando utiliza el compilador Blade y el analizador PHP reales del
entorno donde se ejecuta. Comprueba los archivos .blade.php de
resources/views (también los parciales y el Filament propio), no compila
ni almacena las vistas de producción en disco. No sustituye las pruebas de
renderizado de las rutas, consultas SQL, permisos ni vistas de dependencias.
