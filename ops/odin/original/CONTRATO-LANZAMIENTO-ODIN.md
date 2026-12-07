# Control de grabación por lanzamiento de ODIN

ODIN consulta al cargar cada misión del dedicado. Laravel resuelve la política para esa ejecución. Si la respuesta desactiva la grabación, el addon omite el muestreo y la instalación de sus capturadores de combate y marcadores. Arma sigue escribiendo su RPT habitual. La política dura toda la ejecución, incluso cuando ODIN abre otra sesión después de que el servidor quede vacío.

## Despliegue en el dedicado

Copia `@ODIN/addons/odin.pbo` y `@ODIN/odin_launch_x64.dll` en esas mismas rutas del mod que carga el dedicado mediante `-serverMod`. La integración requiere Windows x64 y .NET Framework 4.8. Las variables deben estar disponibles en el **proceso de Arma** desde su arranque. Instala la actualización durante el siguiente reinicio previsto. Después, el dedicado consulta la política en cada carga de misión. Cada cambio del check se aplica al siguiente lanzamiento.

| Variable del proceso | Valor |
| --- | --- |
| `ODIN_LAUNCH_URL` | URL HTTPS completa del endpoint que implemente Laravel. Por ejemplo, `https://www.squadalpha.es/odin/api/v1/lanzamientos/resolver`. |
| `ODIN_LAUNCH_TOKEN` | Token Bearer que autoriza la resolución de políticas para ese servidor. Usa un secreto aleatorio independiente del token de importación de RPT, por ejemplo 64 caracteres hexadecimales. |
| `ODIN_LAUNCH_SERVER_ID` | Identificador acordado con Laravel. Admite de 1 a 80 caracteres ASCII entre letras, dígitos, `.`, `_` y `-`. |
| `ODIN_LAUNCH_PROFILE` | Opcional. Identificador de la instancia si no se utiliza el `profileName` que comunica Arma. Con varios dedicados que comparten variables, deja que cada uno comunique un perfil diferenciado. |
| `ODIN_LAUNCH_ON_ERROR` | `record` por defecto. Usa `skip` para omitir la grabación si el dedicado configurado recibe un error de política. |

La conexión sale del dedicado hacia Laravel con TLS 1.2 y la validación normal del certificado de Windows. La extensión impide redirecciones. Guarda el token en la configuración privada de la cuenta que arranca el dedicado. Laravel debe autenticarlo y comprobar que autoriza la pareja `server_id` y `profile` solicitada. El token y el cuerpo HTTP quedan fuera del RPT.

## Petición de ODIN

ODIN envía una petición `POST` a la URL configurada. Usa `Authorization: Bearer <token>`, `Content-Type: application/json; charset=utf-8` y `Accept: application/json`.

```json
{
  "instance_id": "2f0a866a-2606-4f69-9595-b55cbaa138f1",
  "server_id": "squad-alpha",
  "profile": "operativos-1",
  "mission_name": "Academia.Altis",
  "mission_source": "Academia",
  "world_name": "Altis",
  "observed_at": "2026-12-07T16:30:00.1234567Z"
}
```

`instance_id` es un UUID que genera ODIN para esta carga de Arma. `launch_id` es el UUID que Laravel generó para el intento de lanzamiento. `mission_name` y `mission_source` son los valores de `missionName` y `missionNameSource` de Arma. Acordad con el flujo de lanzamiento una comparación exacta tras normalizar, si procede, el prefijo, la ruta y la extensión del PBO. Usad `mission_source` como dato auxiliar. `observed_at` expresa la hora UTC del dedicado. La petición tiene un plazo de cinco segundos y corre en segundo plano. El addon espera hasta siete segundos y mantiene la decisión que haya tomado al salir de esa espera.

## Respuestas de Laravel

Devuelve `200 OK` con `Content-Type: application/json` y el siguiente cuerpo para una decisión válida. `instance_id` debe coincidir con la consulta y `enabled` debe ser un booleano JSON. `launch_id` debe ser un UUID no nulo. Limita la respuesta a 4.096 bytes.

```json
{
  "instance_id": "2f0a866a-2606-4f69-9595-b55cbaa138f1",
  "launch_id": "9a4f5b25-2b9f-45bf-ae2b-468a3054cde8",
  "enabled": false
}
```

| Respuesta o situación | Decisión de ODIN |
| --- | --- |
| `200` válido con `enabled: true` | Graba y añade `launch_id` a todos los inicios de sesión de esta carga. |
| `200` válido con `enabled: false` | Omite la telemetría ODIN. Puede escribir una línea de diagnóstico `[ODIN] Launch … recording policy: skip.` |
| `204 No Content` | Misión sin lanzamiento web reconocido. Graba en modo autónomo, sin `launch_id`. |
| `409 Conflict` | Lanzamiento ambiguo. Aplica `ODIN_LAUNCH_ON_ERROR`. |
| `401`, `403`, otros estados, error TLS o de red, espera agotada o respuesta inválida | Aplica `ODIN_LAUNCH_ON_ERROR`. Si graba, el RPT queda sin `launch_id`. |
| Variables de conexión sin configurar, extensión ausente o partida alojada fuera de un dedicado | Graba en modo autónomo. Una instalación con `skip` requiere que el dedicado cargue la extensión. |

Al recibir la consulta, Laravel debe buscar un lanzamiento web **ya solicitado**, vigente y pendiente para ese servidor, perfil, misión y terreno. `observed_at` debe caer dentro de la ventana de ese lanzamiento. Registra la relación con `instance_id` de forma atómica y devuelve la misma decisión si recibe otra consulta del mismo `instance_id`. Una consulta nueva no puede reclamar un `launch_id` ya vinculado. Si hay más de un candidato, devuelve `409`. Si no hay ninguno, devuelve `204`.

Con el mismo PBO, perfil y terreno, una carga manual puede coincidir con una solicitud web todavía pendiente. Desde Arma ambas cargas tienen la misma identidad observable. Mantén una ventana corta para reclamar cada solicitud y evita lanzar manualmente esa misma misión en ese perfil mientras la solicitud web siga pendiente.

## Formato de `ODIN START`

ODIN conserva el formato original y añade un campo al final cuando existe una asociación válida. Este es el orden exacto de los campos, con un espacio entre ellos.

```text
ODIN START <odin_session_id> <world> 850 combat odin2 bob1 combat3 serverOnly1 medical2 ordnance2 vehicle1 flight1 turret1 markers1 size=<world_size> launch_id=<uuid>
```

```text
ODIN START 2026-12-7-16-30-10-123-587214-1 Altis 850 combat odin2 bob1 combat3 serverOnly1 medical2 ordnance2 vehicle1 flight1 turret1 markers1 size=30720 launch_id=9a4f5b25-2b9f-45bf-ae2b-468a3054cde8
```

El RPT de una partida autónoma termina ese registro en `size=<world_size>`. El recolector envía la línea completa dentro del RPT comprimido usando el contrato de importación existente. Para asociar una grabación, Laravel lee `launch_id` de la línea `START` de **esa sesión** y comprueba que la asociación pertenece al servidor y perfil autenticados. Un lanzamiento puede tener varios `odin_session_id`.

## Fuentes y compilación

Desde la raíz del proyecto, ejecuta `python ODIN/compilar.py --extension`. Ese comando reconstruye el PBO de ODIN y la DLL para el dedicado Windows x64. La fuente SQF está en `ODIN/fuente`. El adaptador de Arma y la implementación HTTPS están en `ODIN/servidor/extension`.
