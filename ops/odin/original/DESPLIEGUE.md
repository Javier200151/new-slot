# Despliegue de ODIN en Squad ALPHA

El paquete incluye el módulo para Laravel 11, el visor, el recolector de RPT de Windows y @ODIN para Arma 3. La web y el recolector se comunican por HTTPS. El visor usa el mismo dominio que Laravel.

## Web Laravel

1. Fusiona las carpetas de /laravel con las carpetas homónimas del proyecto Laravel. Añade al final de routes/web.php:

   ```php
   require __DIR__.'/odin.php';
   ```

2. Copia `visor/ODIN-visor-demo.html` a `resources/odin/ODIN-visor-demo.html` y `visor/mapa/` a `public/odin-assets/mapa/`. El visor carga las capas de cada terreno local desde su archivo `capas.js`. Las teselas locales de Tanoa se sirven como archivos estáticos y las capas de Atlas se descargan durante la navegación.
3. Define las capacidades en el proveedor de autorización de Squad ALPHA con los roles y permisos reales. Sin las capacidades, Laravel deniega la consulta y la publicación.

   | Capacidad | Uso |
   | --- | --- |
   | odin.view | Acceso al visor y al catálogo. |
   | odin.view-all | Ver todas las grabaciones. Reservada para los roles que ya tengan ese acceso. |
   | odin.view-unassigned | Ver grabaciones aún sin operativo asignado, incluidas las primeras que recoge Windows. |
   | odin.view-operation | Ver un operativo concreto. La capacidad recibe el ID del operativo como segundo argumento. |
   | odin.import | Importar y consultar importaciones desde la sesión Laravel. Requiere acceso a la grabación. |
   | odin.publish | Crear o revocar enlaces de una grabación aprobada. Recibe la fila de odin_recordings como segundo argumento. Requiere acceso a la grabación. |

4. Genera en el servidor una credencial exclusiva para ODIN. Usa el token en Windows y su SHA-256 en el archivo .env de Laravel.

   ```sh
   php -r '$token = bin2hex(random_bytes(32)); echo "Token Windows: ", $token, PHP_EOL, "SHA-256 Laravel: ", hash("sha256", $token), PHP_EOL;'
   ```

   ```dotenv
   ODIN_SERVER_ID=squad-alpha
   ODIN_IMPORT_TOKEN_SHA256=
   ODIN_QUEUE=odin
   ODIN_MAX_RPT_KIB=65536
   ODIN_MAX_EXPANDED_RPT_KIB=131072
   ```

5. Ejecuta las migraciones. Añade odin a las colas de un worker supervisado. Si la web usa una cola asíncrona, el retry_after de la conexión debe superar el timeout de 90 segundos del job. Ajusta el tamaño máximo de petición en PHP y en el proxy al tamaño admitido por ODIN. El disco local de Laravel debe ser privado y estar disponible para la aplicación y sus workers.

   ```sh
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan route:list --path=odin
   php artisan queue:work --queue=odin
   ```

6. Abre /odin con una cuenta autorizada. Elige operativo muestra cada sesión por separado, con hora de Madrid y las más recientes primero. Puedes abrir /odin?operativo_id=449 desde la ficha de un operativo. Ese filtro muestra las grabaciones con el ID asociado. Las importaciones automáticas llegan inicialmente sin asignación. Para asociar una grabación existente, ejecuta php artisan odin:operativo UUID 449 con el ID del operativo correspondiente.

Para subir un RPT a Laravel desde una sesión con permiso, la integración del foro puede enviar un formulario multipart a POST /odin/api/v1/importaciones con rpt, servidor_id (el valor de ODIN_SERVER_ID) y operativo_id opcional. Abrir RPT en el visor permite reproducir un archivo directamente en el navegador.

## Servidor de Arma 3

Para que Laravel decida si ODIN graba cada lanzamiento, instala la extensión opcional para el dedicado y configura la consulta HTTPS descrita en [CONTRATO-LANZAMIENTO-ODIN.md](CONTRATO-LANZAMIENTO-ODIN.md).

El archivo de misiones también puede funcionar en el servidor Windows con su propio recolector. Indica como destino la carpeta `misiones` de la instalación de ODIN y programa la misma tarea de recogida. Cada RPT de origen puede contener varias sesiones. El recolector las guarda por separado y actualiza cada copia con el mismo identificador.

```powershell
pwsh -NoProfile -File C:\ODIN\ODIN\servidor\recoger-rpt.ps1 -RptRoot C:\Arma3Server\Servers -ArchivarEn C:\ODIN\misiones -SincronizarWeb -Vigilar
```

Programa el comando para que arranque con Windows. Configura la tarea para omitir instancias concurrentes y para seguir ejecutándose sin un límite de duración. El modo `-Vigilar` revisa los archivos cada 20 segundos. Quita `-SincronizarWeb` para archivar únicamente en el dedicado.

El recolector guarda la copia activa en `.rpt`. Un minuto después del cierre registrado de la sesión, o del inicio de la siguiente sesión en el mismo RPT si falta el cierre, la comprime a `.rpt.gz`. Si el RPT se queda sin actividad y carece de esas señales, el plazo predeterminado es de 15 minutos y lo ajusta `-MinutosInactividad`.

La copia se llama `odin-nombre-partida-AAAA-MM-DD_HH-mm-ss.rpt.gz`, con fecha y hora de inicio en Madrid. El recolector añade el ID de sesión si ya existe otra grabación con el mismo nombre y segundo de inicio. La misma base se usa durante la grabación. Por ejemplo, `odin-palantir-choose-v1-2026-12-05_22-45-20.rpt.gz`.

Actualiza Laravel antes de habilitar los envíos gzip. Habilita zlib en PHP. Configura los límites de petición en PHP y el proxy de acuerdo con `ODIN_MAX_RPT_KIB`. Laravel comprueba además el tamaño descomprimido con `ODIN_MAX_EXPANDED_RPT_KIB`.

1. Carga @ODIN como SERVER ONLY en FASTER o mediante -serverMod. Copia ODIN/servidor/recoger-rpt.ps1 al servidor Windows. La raíz predeterminada es C:\Arma3Server\Servers.
2. En la cuenta de Windows que ejecutará la tarea, configura ODIN_IMPORT_URL (la URL HTTPS completa de /odin/api/v1/importaciones/servidor) y ODIN_IMPORT_TOKEN (el token original). ODIN_RPT_ROOT es opcional si la raíz coincide con la predeterminada. La cuenta necesita lectura en los perfiles de Arma.
3. Comprueba el histórico con `pwsh -NoProfile -File C:\ODIN\ODIN\servidor\recoger-rpt.ps1 -Listar`, ajustando la ruta a tu instalación. Configura la tarea con el comando de vigilancia indicado arriba.
4. Abre /odin y elige una misión. Solo se listan sesiones que contienen muestras válidas de ODIN. Los perfiles de headless client con sufijo _hc y número quedan fuera. Cuando crece un RPT, una extensión válida de la sesión conserva el UUID web.

## Compartir mediante enlace

1. Revisa la copia que se va a publicar. Conserva el ID de sesión y las muestras reproducibles. Retira de esa copia los datos reservados antes de aprobarla.
2. Aprueba la copia desde Laravel e indica el título que se verá al abrir el enlace.

   ```sh
   php artisan odin:aprobar UUID /ruta/copia-revisada.rpt --titulo="Nombre público de la misión"
   ```

3. Con una cuenta autorizada y la grabación abierta, pulsa **Compartir grabación → Crear enlace público → Copiar enlace**. El destinatario abre el enlace sin cuenta en Squad ALPHA y entra en el segundo seleccionado.
4. Para revocar el enlace, usa DELETE /odin/api/v1/enlaces/{id} con la sesión autorizada y su CSRF. El ID lo devuelve la creación del enlace. Los enlaces anteriores apuntan a su copia aprobada, incluso si se importa una ampliación del operativo.

Si abres el visor con un RPT de tu PC, usa **Compartir grabación → Descargar HTML** para guardar la repetición.

