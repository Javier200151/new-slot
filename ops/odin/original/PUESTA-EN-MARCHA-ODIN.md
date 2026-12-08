# Puesta en marcha de ODIN V3 en Squad ALPHA

## 1. Preparar los archivos en el dedicado

En Escritorio remoto, copia allí el ZIP y extrae su contenido en `C:\ODIN\pruebas\configuracion-web-odin`. Deja los dos archivos `.ps1` juntos. Abre **Windows PowerShell** con el botón derecho y selecciona **Ejecutar como administrador**. Ejecuta estos comandos en el dedicado.

```powershell
Set-Location 'C:\ODIN\pruebas\configuracion-web-odin'
Get-FileHash -Algorithm SHA256 -LiteralPath '.\@ODIN\addons\odin.pbo', '.\@ODIN\odin_launch_x64.dll'
```

| Archivo | SHA-256 esperado |
|---|---|
| `odin.pbo` | `CC2D22EEC7A7832D2F123C5F7FB346024174F5815343FEF4FEDE34E9D894EE67` |
| `odin_launch_x64.dll` | `8BB87B12DE2E3677CA6AF21513D3BF40681806B81B03E72F0074F1F12FC6EC50` |

Con el paquete obtenido de esta conversación, desbloquea los dos scripts para la próxima comprobación. El ajuste de ejecución del comando afecta únicamente a ese PowerShell.

```powershell
Unblock-File -LiteralPath '.\Preparar-ODIN-Web.ps1', '.\recoger-rpt.ps1'
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Preparar-ODIN-Web.ps1 -Verificar
```

`PboActual` y `DllActual` identifican la versión que se encuentra en `C:\Arma3Server\@ODIN`. En una instalación nueva, `Tarea` aparece como `Sin registrar`.

## 2. Actualizar los archivos de @ODIN si hace falta

Si alguno de los dos resultados de versión es `False`, espera a que el dedicado esté libre. Este bloque se detiene si encuentra un servidor de Arma abierto. Guarda los binarios anteriores y copia los nuevos en el @ODIN que usa el servidor.

```powershell
& {
    if (Get-Process -Name arma3server, arma3server_x64 -ErrorAction SilentlyContinue) {
        throw 'Hay un dedicado Arma abierto. Haz el cambio con el servidor libre.'
    }
    $destino = 'C:\Arma3Server\@ODIN'
    $respaldo = Join-Path 'C:\ODIN\respaldos' ('addon-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
    New-Item -ItemType Directory -Path "$respaldo\addons" -Force -ErrorAction Stop | Out-Null
    foreach ($archivo in 'addons\odin.pbo', 'odin_launch_x64.dll') {
        if (Test-Path -LiteralPath "$destino\$archivo" -PathType Leaf) {
            Copy-Item -LiteralPath "$destino\$archivo" -Destination "$respaldo\$archivo" -ErrorAction Stop
        }
        Copy-Item -LiteralPath ".\@ODIN\$archivo" -Destination "$destino\$archivo" -Force -ErrorAction Stop
    }
    powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Preparar-ODIN-Web.ps1 -Verificar
}
```

Los dos campos de versión deben dar `True`.

## 3. Instalar la configuración

```powershell
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Preparar-ODIN-Web.ps1
```

Introduce el primer token, el de importación, en el primer aviso. El segundo aviso pide el token de resolución de lanzamientos. PowerShell oculta la entrada. Introduce los tokens solo en esos dos avisos.

El instalador configura el endpoint de lanzamientos en el entorno de `SqaMissionControl`, con servidor `operativos` y política de error `record`. Guarda el token de importación cifrado con DPAPI en la carpeta privada de ODIN. La tarea queda registrada en estado `Disabled`. En una primera instalación, `InicioOficialUtc` aparecerá como `Sin fijar`.

## 4. Recargar el servicio con el dedicado libre

Este paso espera a una ventana sin partidas. Al arrancar de nuevo, el servicio puede transmitir el entorno actualizado a los nuevos procesos de Arma que lance.

```powershell
& {
    if (Get-Process -Name arma3server, arma3server_x64 -ErrorAction SilentlyContinue) {
        throw 'Hay un dedicado Arma abierto. Espera al cierre antes de reiniciar el servicio.'
    }
    Restart-Service -Name SqaMissionControl -ErrorAction Stop
    Get-Service -Name SqaMissionControl | Select-Object Name, Status
    powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Preparar-ODIN-Web.ps1 -Verificar
}
```

Comprueba que el servicio está `Running`, los campos de comprobación dan `True` y la tarea sigue `Disabled`. Este diagnóstico muestra estados y hashes, sin mostrar las credenciales. Envía a Javier el resultado de `-Verificar` para coordinar la prueba. La confirmación de herencia llega al revisar el RPT de un proceso de Arma lanzado desde la web.

## 5. Hacer la prueba conjunta con Javier

**Ejecuta este paso cuando Javier confirme la ventana y habilite la política en Laravel.** Antes de lanzar la primera actividad, registra el inicio oficial.

```powershell
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Preparar-ODIN-Web.ps1 -FijarInicioImportacion
Get-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Select-Object TaskName, State
```

La fecha persiste entre reinicios. Volver a ejecutar el comando conserva la primera fecha fijada. El recolector decide por el inicio UTC de cada sesión, incluso si un mismo RPT contiene sesiones de antes y de después. La tarea sigue deshabilitada.

1. Lanza desde la web una actividad corta con grabación habilitada. Entra con un jugador para que se escriban muestras.
2. Revisa el RPT de ese lanzamiento. Debe mostrar una decisión `record` y `ODIN START` con el mismo `launch_id` que registra Laravel.
3. Cierra la actividad y comprueba `ODIN END`. Ejecuta el bloque siguiente solo cuando Javier autorice el envío de prueba.

```powershell
Enable-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Out-Null
Start-ScheduledTask -TaskName 'ODIN-Recolector-Web'
Get-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Select-Object TaskName, State
```

Al completarse el minuto de cierre más el tiempo de detección, debe aparecer el archivo `.rpt.gz` en `C:\ODIN\misiones`. Javier puede comprobar que la importación termina y se asocia al mismo operativo.

```powershell
Get-ChildItem 'C:\ODIN\misiones' -Filter '*.rpt.gz' -File |
    Sort-Object LastWriteTime -Descending | Select-Object -First 3 Name, Length, LastWriteTime
```

4. Lanza otra actividad con grabación deshabilitada. El RPT debe mostrar una decisión `skip` para ese lanzamiento. Comprueba en Laravel la ausencia de una segunda grabación.
5. Si habéis autorizado solo la prueba, vuelve a deshabilitar la tarea cuando termine. La fecha oficial se conserva.

```powershell
Disable-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Out-Null
Stop-ScheduledTask -TaskName 'ODIN-Recolector-Web'
Get-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Select-Object TaskName, State
```

### Encontrar las líneas de un RPT

Este ejemplo usa Martes. Para otro perfil, cambia el identificador de la carpeta por el de esa actividad.

```powershell
$perfil = '_c70f3b7257f14dde9461730ac9be1fd8'
$rpt = Get-ChildItem "C:\Arma3Server\Servers\$perfil" -File -Filter 'arma3server*.rpt' |
    Sort-Object LastWriteTime -Descending | Select-Object -First 1
if ($rpt) {
    Select-String -LiteralPath $rpt.FullName -Pattern '\[ODIN\] (Launch|No web launch|Invalid launch policy)', 'ODIN START', 'ODIN END' |
        Select-Object -Last 12
}
```

Si la resolución falla con la política `record`, ODIN puede grabar igualmente y faltar el `launch_id`. La prueba de asociación requiere que aparezca el identificador esperado. Si falla el envío, comprueba el estado del worker con Javier. Para revisar el estado de la tarea, ejecuta `Get-ScheduledTaskInfo -TaskName 'ODIN-Recolector-Web'`. Comparte únicamente la salida de diagnóstico y las líneas de ODIN relevantes.
