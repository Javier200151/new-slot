# ODIN

## Organización del proyecto

La copia de trabajo de ODIN está en `C:\workspace\ODIN`.

| Ruta desde la raíz | Contenido |
| --- | --- |
| `visor/` | Visor y recursos de reproducción. |
| `visor/mapa/<terreno>/` | Capas aprobadas, datos del terreno y archivo de carga del visor. |
| `misiones/` | Una copia por sesión de ODIN, en RPT durante la partida y RPT comprimido al archivarla. |
| `pruebas/` | HTML autónomos pendientes de validar. |
| `herramientas/` | Utilidades para preparar el visor. |

Guarda cada mapa o capa de prueba como HTML autónomo en `pruebas/`. Tras validarlo, guarda las capas definitivas bajo `visor/mapa/<terreno>/` e intégralas en el visor. Retira el HTML de prueba al cerrar la validación. Genera el ZIP cuando haga falta entregar una copia del proyecto.

## Visor

En Windows, ejecuta [Abrir-ODIN.cmd](../Abrir-ODIN.cmd) para ver en **Elige operativo** todas las sesiones de `misiones/`. El catálogo se actualiza con el visor abierto. El lanzador usa Python y deja el recolector en marcha en segundo plano. También puedes abrir [ODIN-visor-demo.html](../visor/ODIN-visor-demo.html) directamente y cargar un archivo con **Abrir RPT**. En la web, el desplegable incorpora las partidas que devuelve Laravel.

El recolector revisa `C:\Arma3Server\Servers`, los perfiles locales de Arma 3 y los RPT de Arma de **Descargas**. Si tus perfiles están en otra carpeta, indica su ruta en `ODIN_RPT_ROOT`. Guarda la sesión al detectar su inicio y actualiza la misma copia conforme llega la grabación. Cada copia conserva el título y las líneas de ODIN de esa sesión. Las misiones grabadas en otro equipo aparecerán al recoger ahí su RPT o al copiar el archivo a `misiones/`.

## Despliegue del visor y catálogo en Laravel

Consulta [DESPLIEGUE.md](../DESPLIEGUE.md) para instalar el módulo incluido en la carpeta laravel.

Sirve `visor/ODIN-visor-demo.html` en `/odin` y en `/odin/p/{token}`. Las teselas locales se sirven desde `/odin-assets/mapa/`. El visor usa las rutas del contrato técnico bajo el mismo origen. Laravel debe autorizar cada lectura según el usuario o el enlace público.

| Ruta en Laravel | Uso desde ODIN |
|---|---|
| `GET /odin/api/v1/partidas` | Devuelve `data` y `next_page_url`. Cada partida aporta `id`, `odin_session_id`, `title`, `started_at`, `closed` y `content_url`. |
| `GET /odin/api/v1/partidas/{uuid}/contenido` | Devuelve los registros de esa sesión como texto UTF-8. |
| `POST /odin/api/v1/partidas/{uuid}/enlaces` | Crea el enlace público de la versión aprobada. Devuelve `201` con `url` en `/odin/p/{token}`. ODIN envía el CSRF de `<meta name="csrf-token">` o de la cookie `XSRF-TOKEN`. |
| `GET /odin/p/{token}/contenido` | Devuelve los registros autorizados de la sesión compartida como texto UTF-8. |

La página pública puede poner los metadatos de publicación en el bloque `odin-replay-meta` del HTML, con `title` para el título del enlace. Si el bloque está vacío, el visor muestra el terreno. El parámetro `?t=` indica los segundos de inicio. El catálogo acepta `?operativo_id=` en la URL de `/odin` para filtrar por operativo.

## Recolector de RPT en Windows

[recoger-rpt.ps1](servidor/recoger-rpt.ps1) busca por defecto en `C:\Arma3Server\Servers`. Recorre los perfiles, omite los terminados en `_hc` seguido de dígitos y lee `arma3server*.rpt`. El modo de listado comprueba el histórico sin enviar nada.

```powershell
pwsh -NoProfile -File .\servidor\recoger-rpt.ps1 -Listar
```

Para sincronizar, configura `ODIN_IMPORT_URL` con la URL HTTPS completa de `/odin/api/v1/importaciones/servidor` y `ODIN_IMPORT_TOKEN` con el token de esa identidad de servicio. Usa la cuenta de Windows que ejecutará la tarea para dar acceso de lectura a la raíz y proporcionar las variables de entorno. La acción programada ejecuta el mismo comando sin `-Listar`. La primera pasada procesa el histórico y después vuelve a leer los RPT que han cambiado.

La ruta de importación recibe `multipart/form-data` con `rpt` (una sesión filtrada), `odin_session_id`, `profile` y `mission_name`. Responde con `id` y `estado` (`pendiente`, `procesando` o `lista`) tras registrar la importación. Laravel deduplica por servidor e ID de sesión y conserva el UUID cuando llega una versión más completa. El recolector recuerda los archivos aceptados en `%LOCALAPPDATA%\ODIN\importaciones.json`. Una petición fallida se vuelve a intentar en la siguiente pasada. Laravel gestiona el procesamiento y los reintentos de las importaciones ya aceptadas.

El catálogo y los enlaces públicos requieren las rutas del módulo Laravel. El recolector y el visor ya usan ese contrato.

## Addon de servidor

Carga la carpeta `@ODIN` con `-serverMod`. En FASTER, marca **SERVER ONLY** para ODIN. El servidor envía el capturador durante la misión a los jugadores y a los headless clients, también cuando se conectan con la misión empezada. Los jugadores y los HC deben llevar **CBA_A3**. El servidor escribe la grabación en su RPT.

Para reconstruir el PBO desde el código de `fuente`, ejecuta `python compilar.py` desde esta carpeta. El script actualiza `@ODIN/addons/odin.pbo`.

## Funciones del visor

Las grabaciones nuevas recogen las marcas de jugadores que Arma sincroniza con el servidor. El visor reproduce sus altas, cambios y borrados. Se muestran iconos, zonas rectangulares o elípticas y líneas dibujadas, con el texto, color y orientación registrados. La vista global reúne las marcas de la grabación. Al seguir a un jugador, el visor muestra las marcas globales y las que el servidor le asignó según su canal. Si el servidor carece de información sobre los destinatarios, la vista individual conserva la marca para su autor.

El panel ACE + KAT usa el maniquí Pacific Shield. Cada una de las seis piezas cambia a la textura de la gravedad de su herida abierta más grave cuando el RPT incluye esos datos. La imagen también va dentro de la grabación exportada como HTML.

El visor lee el nombre interno del terreno del registro ODIN en el RPT. Para los terrenos sin cartografía integrada consulta [Atlas Plan Ops](https://atlas.plan-ops.fr/) (GameMapStorage de Jetelain). Atlas devuelve el tamaño del terreno, las capas disponibles y sus teselas por nivel de zoom. ODIN usa las coordenadas del juego en metros desde el suroeste. El mapa topográfico de Tanoa incluye un fondo y una tanda de teselas locales. El detalle adicional y las capas de Atlas se descargan al navegar.

Los terrenos de la tabla incluyen **Orografía**, **Satélite · aérea 3D** y **Relieve**. ODIN carga las capas del terreno de la grabación. Las tres quedan disponibles sin conexión en el HTML exportado.

| Mapa | Identificador de terreno | Ancho del terreno | Detalle de la aérea |
| --- | --- | ---: | ---: |
| Majan | `majan` | 4.096 m | 0,50 m/píxel |
| Bastogne 1944 | `jamio_bastogne_v2` | 8.960 m | 0,73 m/píxel |
| Pegasus Bridge | `swu_france_benouville` | 5.120 m | 0,50 m/píxel |
| Prokhorovka 1943 | `prokhorovka` | 8.192 m | 0,67 m/píxel |
| North Takistan | `northtakistan` | 12.288 m | 1,00 m/píxel |
| Al Basrah | `albasrah` | 6.400 m | 0,52 m/píxel |
| Aliabad Region | `mcn_aliabad` | 5.120 m | 0,50 m/píxel |
| Anizay | `tem_anizay` | 10.240 m | 0,83 m/píxel |
| Bozoum | `bozoum` | 8.192 m | 0,67 m/píxel |
| Chernarus 2035 | `chernarus_2035` | 20.480 m | 1,67 m/píxel |
| Clafghan | `clafghan` | 20.480 m | 1,67 m/píxel |
| FATA | `fata` | 10.240 m | 0,83 m/píxel |
| Hazar-Kot Valley | `mcn_hazarkot` | 5.120 m | 0,50 m/píxel |
| Hurtgen Forest | `hpr_hurtgen` | 6.656 m | 0,54 m/píxel |
| Chernarus | `chernarus` | 15.360 m | 1,25 m/píxel |
| Chernarus (verano) | `chernarus_summer` | 15.360 m | 1,25 m/píxel |
| Chernarus (invierno) | `chernarus_winter` | 15.360 m | 1,25 m/píxel |
| Sa'hatra | `juju_sahatra` | 8.192 m | 0,67 m/píxel |
| Montañas de Takistan | `mountains_acr` | 6.400 m | 0,52 m/píxel |
| Ruha | `ruha` | 8.192 m | 0,67 m/píxel |
| Sahrani | `sara` | 20.480 m | 1,67 m/píxel |
| Mutambara | `swu_public_rhode_map` | 5.120 m | 0,50 m/píxel |
| Kujari | `tem_kujari` | 16.384 m | 1,33 m/píxel |
| Korsac | `vtf_korsac` | 8.192 m | 0,67 m/píxel |
| Korsac (invierno) | `vtf_korsac_winter` | 8.192 m | 0,67 m/píxel |
| Bystrica | `woodland_acr` | 7.680 m | 0,62 m/píxel |
| Sahrani Sur | `saralite` | 10.240 m | 0,83 m/píxel |
| Shapur | `shapur_baf` | 2.048 m | 0,50 m/píxel |
| Sahrani Unida | `sara_dbe1` | 20.480 m | 1,67 m/píxel |
| Kunduz River | `kunduz_valley` | 10.240 m | 0,83 m/píxel |
| Utes | `utes` | 5.120 m | 0,50 m/píxel |
| Maksniemi | `maksniemi` | 11.264 m | 0,92 m/píxel |
| Takistan | `takistan` | 12.800 m | 1,04 m/píxel |
| Bukovina | `bootcamp_acr` | 3.840 m | 0,50 m/píxel |
| Desierto | `desert_e` | 2.048 m | 0,50 m/píxel |
| Zargabad | `zargabad` | 8.192 m | 0,67 m/píxel |
| Proving Grounds | `provinggrounds_pmc` | 2.048 m | 0,50 m/píxel |
| Zargabad 2025 | `cup_zargabad_a3` | 8.192 m | 0,67 m/píxel |
| Henderson Field | `fow_map_henderson` | 8.192 m | 0,67 m/píxel |
| Tarawa | `fow_map_tarawa` | 5.120 m | 0,50 m/píxel |
| NF Raate road winter | `raateroadw` | 16.384 m | 1,33 m/píxel |
| Carentan | `spex_carentan` | 7.680 m | 0,62 m/píxel |
| Lingèvres | `spex_lingevres` | 4.096 m | 0,50 m/píxel |
| Utah Beach | `spex_utah_beach` | 7.680 m | 0,62 m/píxel |
| NF Svartmarka | `tem_chernarus` | 15.360 m | 1,25 m/píxel |
| NF Svartmarka post-war | `tem_chernarusd` | 15.360 m | 1,25 m/píxel |
| NF Svartmarka Winter | `tem_chernarusw` | 15.360 m | 1,25 m/píxel |
| NF Ihantala | `tem_ihantalaww` | 4.096 m | 0,50 m/píxel |
| NF Ihantala Winter | `tem_ihantalawww` | 4.096 m | 0,50 m/píxel |
| NF Olhava | `tem_olhava` | 4.096 m | 0,50 m/píxel |
| NF Summa | `tem_summas` | 6.144 m | 0,50 m/píxel |
| NF Summa winter | `tem_summaw` | 6.144 m | 0,50 m/píxel |
| NF Suursaari | `tem_suursaari` | 12.288 m | 1,00 m/píxel |
| NF Suursaari winter | `tem_suursaariw` | 12.288 m | 1,00 m/píxel |
| NF Vinjesvingen | `tem_vinjesvingen` | 6.144 m | 0,50 m/píxel |

Cada carpeta contiene `orografia.webp`, `satelite.webp`, `relieve.webp` y `mapa.json`. Después de incorporar o cambiar una capa aprobada, ejecuta `python herramientas/actualizar-mapas.py` desde la carpeta principal. El script sincroniza el catálogo y genera `capas.js` para que el visor pueda abrir cada terreno desde disco.

Desde el icono **Textura del mapa**, elige una capa o selecciona **Importar textura** para añadir al terreno una imagen cenital PNG, JPEG, WebP o AVIF. Introduce el origen suroeste y las dimensiones en metros que cubre la imagen. Para un terreno completo sin márgenes normalmente se usa origen 0, 0 y el tamaño del mundo. El visor recuerda la imagen por terreno si el navegador permite almacenamiento local.

Blue on Blue cuenta impactos directos de proyectiles entre aliados si participa al menos un jugador. Blue on Blue muestra el atacante y suma sus impactos a aliados. La vista global cuenta cada impacto y cada baja aliada una sola vez. Actualiza `@ODIN` en el servidor antes de grabar una sesión nueva. Los RPT anteriores conservan los eventos que llegaron a registrar.

Los jugadores se muestran en azul, la IA hostil en rojo y los civiles visibles en lila. Los vehículos ocupados y vacíos se distinguen en la leyenda. El visor disimula una muestra aislada de pérdida de visión si el contacto vuelve a verse y sigue delante. Si el jugador gira o la pérdida continúa, el contacto se oculta.

El addon limita a 850 m la deteccion de contactos y los origenes de trazas enemigas.
La trama interior aproxima la oclusion mediante 240 muestras de linea de vision
en el campo frontal por jugador y captura. El PBO usa pruebas separadas a la posicion
real de cada enemigo. RPT anteriores: conservan sus contactos originales y permiten
mostrar el velo de distancia. La trama de terreno necesita datos de una grabacion nueva.
La demo contiene una trama simulada.

Pendiente de validacion en Arma 3: rendimiento de la malla con varios jugadores.

La vista global cuenta enemigos de infanteria identificados individualmente en toda la sesion. El total aparece como no disponible cuando el RPT no identifica el bando de los contactos.

Los vehículos detectados usan iconos por familia. El visor interpola su posición y rumbo entre muestras consecutivas del mismo vehículo. Las grabaciones nuevas guardan el sentido del desplazamiento y la orientación del casco para cuando el vehículo está parado. En grabaciones anteriores, el visor puede deducir el rumbo entre posiciones registradas.

**Vehículo** está debajo de **Estadísticas**. En la lista de jugadores, **Al mando** identifica al conductor o piloto efectivo, incluido el copiloto cuando toma los controles. Esta ficha muestra combustible, daño, motor, movilidad, velocidad, ocupantes y la munición disponible desde su puesto.

**Artillero** identifica al jugador que ocupa una torreta armada. Su ficha muestra el arma seleccionada, la munición de esa torreta y sus pilones asignados. Si hay varias torretas, cada artillero tiene su propia lectura. Los disparos, impactos y bajas se atribuyen al tirador. Si Arma solo identifica el vehículo que causó una baja, ODIN busca un impacto reciente registrado para ese mismo vehículo.

**Datos de vuelo** añade la altitud sobre el mar y la altura sobre el terreno o el agua, la velocidad horizontal y vertical, el rumbo, la dirección de avance, el cabeceo y el alabeo. Según la aeronave, incluye el tren retráctil, los flaps, las luces, el radar, el estacionario automático, la carga suspendida y la munición de cada pilón. La telemetría requiere una misión grabada con el PBO actualizado. Los HTML descargados incorporan la versión del visor que se usó al exportarlos.

Para guardar una grabación local, pulsa **Compartir grabación → Descargar HTML**. En ODIN web puedes copiar el enlace de una versión publicada. El control junto al tiempo oculta las líneas de disparo y mantiene los avisos visuales de disparo e impacto.


## Mapas, iconos y panel médico

- El icono de texturas y el selector de iconos de vehículos están juntos sobre el mapa. A es cenital, B es 3D de alto contraste y C es una miniatura 3D. El límite de zoom sube un 25 % en capas de teselas con la misma resolución. El aviso de ampliación identifica cuándo se está agrandando el último nivel de detalle.
- El importador admite imágenes independientes de orografía, satélite y relieve para un mismo terreno. El HTML compartido incluye la capa local activa. En el mapa, el nick RagnarJG lleva un contorno fino.
- Los modos 3D usan 16 vistas por familia y eligen el rumbo más próximo en pasos de 22,5°. El modo B tiñe la miniatura con el color de la unidad. El modo C conserva las texturas y muestra el color de la unidad en el indicador inferior. Los tres diseños están incluidos en el HTML exportado.
- Las grabaciones hechas con el PBO actualizado registran el lanzamiento de granadas y sus efectos por separado. El humo dura hasta 60 segundos de repetición. Al elegir un efecto en **Eventos**, el mapa se centra en su posición. Los AT de un RPT anterior pueden recuperar el impacto si está vinculado al mismo disparo. El visor marca las posiciones estimadas.
- El maniquí usa imágenes independientes por pieza, con variantes de fractura y de King LT. El símbolo de lesión torácica procede de KAT Advanced Medical. La ficha médica indica los estados y tratamientos que recibe el servidor en el RPT. Los RPT anteriores siguen mostrando sus datos originales disponibles.

Para regenerar las variantes del maniquí, ejecuta `python visor/recursos/maniqui/actualizar.py` desde la carpeta principal con Pillow instalado. El script incorpora las imágenes al HTML del visor.
