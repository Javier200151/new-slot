# Parche 011 — recolector del nuevo Launcher

Adaptacion de los scripts originales del paquete definitivo 009 (no sustituye la carpeta original del autor). Solo el servidor principal confirmado en `C:\ProgramData\SqaMissionControl\servers\operativos\server`; sin recursion, sin HC, sin academias. El perfil HTTP es `operativos`, no `server`. La ruta antigua FASTER se mantiene en el recolector original y no se usa por la tarea actualizada.

## Windows (Administrador)

Extraer el ZIP Windows en `C:\ODIN\pruebas\parche-011` (distinto de la carpeta de instalacion existente). Ejecutar:

```powershell
Set-Location 'C:\ODIN\pruebas\parche-011'
Get-ChildItem -File -Filter '*.ps1' | Unblock-File
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Test-ODIN-MissionControl.ps1
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Actualizar-ODIN-MissionControl.ps1
```

La segunda instruccion debe ejecutarse solo si la primera prueba da OK. El actualizador exige la tarea Disabled y la instalacion reconocida, guarda copias en la carpeta privada ODIN-Web, actualiza el recolector privado y la fuente de diagnostico y cambia solo RptRoot en recolector.json. Mantiene el sello de configuracion del servicio (no modifica su entorno), el runner, token DPAPI, corte y estado existentes. El cambio de raiz invalida el indice de archivos de la raiz antigua por diseno del recolector; Laravel conserva su deduplicacion. No solicita tokens, no habilita tarea ni reinicia servicios. No modifica el recolector local autonomo en C:\ODIN\ODIN\servidor ni el Launcher. El instalador actualizado permite verificar la ruta y los hashes del addon en Mods_server. No volver a ejecutar la instalacion completa si ya esta configurada.

Comprobar `RutaRPTCorrecta=True`, `RecolectorActual=True`, `Tarea=Disabled` y los restantes campos del diagnostico. Si ya existe un corte UTC, conservarlo: las sesiones nuevas de prueba posteriores a ese corte pueden ser elegibles. No cambiarlo automaticamente. Si no existe, fijarlo justo antes de la prueba autorizada con el instalador actualizado en la carpeta de configuracion original. No habilitar el recolector hasta verificar el RPT, la decision record y el launch_id. Las campanas tienen NombrePerfil propio en el JSON del Launcher: verificar su -name y ruta de RPT reales antes de dar soporte por confirmado; no inferirlos ni seleccionar perfiles manualmente. No cambiar el Launcher.

El test suministrado ejecuta el parser de PowerShell y comprueba una fixture sintetica con sesiones antiguas y nuevas, RPT de HC/academias y subcarpetas. No usa red ni credenciales. La prueba Windows y la prueba real son obligatorias antes de activar la tarea. No se ha ejecutado PowerShell en el entorno de preparacion del parche.


## Ubicación definitiva del addon (12/12/2026)

El addon debe mantenerse físicamente en `C:\@Odin`. No mover `C:\ODIN\misiones`, los RPT ni la carpeta privada del recolector. La configuración actual del Launcher resuelve `@ODIN` bajo `C:\Mods_server`. Antes de modificar sus JSON, confirmar con su autor que acepta la ruta absoluta `C:\@Odin`. Alternativa sin cambiar JSON: una unión NTFS desde `C:\Mods_server\@ODIN` hacia `C:\@Odin`, después de verificar hashes y realizar respaldo, con los servidores detenidos. El comando de diagnóstico existente admite `-Verificar -AddonRoot 'C:\@Odin'`. No volver a ejecutar el instalador ni cambiar el corte UTC.
