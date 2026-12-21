#Requires -RunAsAdministrator
[CmdletBinding()]
param([switch]$SoloArchivo)
$ErrorActionPreference='Stop'
$store='C:\ProgramData\ODIN-Web'
$target=Join-Path $store 'recoger-rpt.ps1'
$source=Join-Path $PSScriptRoot 'recoger-rpt.ps1'
$task=Get-ScheduledTask -TaskName 'ODIN-Recolector-Web'
$bridge=Get-ScheduledTask -TaskName 'ODIN-Archivo-Web' -ErrorAction SilentlyContinue
if($SoloArchivo -and (!$bridge -or $bridge.State -ne 'Running')){throw 'Comprueba que ODIN-Archivo-Web esta funcionando antes de delegar las subidas.'}
if($task.Principal.UserId -notin @('SYSTEM','NT AUTHORITY\SYSTEM','S-1-5-18') -or @($task.Actions).Count -ne 1 -or $task.Actions[0].Arguments -notmatch 'recoger-web\.ps1"$'){throw 'Tarea original no reconocida.'}
$acl=Get-Acl -LiteralPath $store
if(!$acl.AreAccessRulesProtected -or @($acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])|Where-Object{$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')}).Count){throw 'Carpeta ODIN-Web no segura.'}
foreach($p in @($store,$target,$source,(Join-Path $store 'inicio-importacion.utc'),(Join-Path $store 'import-token.dpapi'),(Join-Path $store 'recoger-web.ps1'))){if(!(Test-Path -LiteralPath $p) -or ((Get-Item -LiteralPath $p).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Ruta ODIN no segura.'}}
$knownPrevious=@('BC409AA6D193354C6F5FAFB9631678B104EBF6D37C2E9AC8EA4AD4A6AB300AEE','A8ECA01494905DEB0A4759DEC413C9D6318B7441A63DF682BBA31D9AB93B59D')
$newHash=(Get-FileHash -LiteralPath $source).Hash
if((Get-FileHash -LiteralPath $target).Hash -notin @($knownPrevious+@($newHash))){throw 'Version instalada no reconocida. No se modificara.'}
$tokens=$null;$errors=$null;[void][System.Management.Automation.Language.Parser]::ParseFile($source,[ref]$tokens,[ref]$errors)
if($errors.Count){throw 'El nuevo recolector tiene errores de sintaxis.'}
$backup=Join-Path $store ('backup-archivo-'+[guid]::NewGuid().ToString('N'));[void](New-Item -ItemType Directory -Path $backup)
$marker=Join-Path $store 'archivo-bridge-activo'
$wasMarked=Test-Path -LiteralPath $marker
if($wasMarked -and ((Get-Item -LiteralPath $marker).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Marcador no seguro.'}
$wasDisabled=$task.State -eq 'Disabled'
try{
Disable-ScheduledTask -TaskName 'ODIN-Recolector-Web' | Out-Null
Stop-ScheduledTask -TaskName 'ODIN-Recolector-Web'
Start-Sleep -Seconds 2
if((Get-ScheduledTaskInfo -TaskName 'ODIN-Recolector-Web').LastTaskResult -eq 267009){throw 'Recolector sigue activo; no se modificara.'}
Copy-Item -LiteralPath $target -Destination (Join-Path $backup 'recoger-rpt.ps1')
    Copy-Item -LiteralPath $source -Destination $target -Force
    Unblock-File -LiteralPath $target
    if((Get-FileHash -LiteralPath $target).Hash -cne $newHash){throw 'Verificacion de copia incorrecta.'}
    if($SoloArchivo){[IO.File]::WriteAllText($marker,'bridge owns uploads')}
    elseif(Test-Path -LiteralPath $marker){Remove-Item -LiteralPath $marker}
    if(!$wasDisabled){Enable-ScheduledTask -TaskName 'ODIN-Recolector-Web'|Out-Null;Start-ScheduledTask -TaskName 'ODIN-Recolector-Web'}
}catch{
    if(Test-Path -LiteralPath (Join-Path $backup 'recoger-rpt.ps1')){Copy-Item -LiteralPath (Join-Path $backup 'recoger-rpt.ps1') -Destination $target -Force}
    if($wasMarked){[IO.File]::WriteAllText($marker,'bridge owns uploads')}elseif(Test-Path -LiteralPath $marker){Remove-Item -LiteralPath $marker}
    if(!$wasDisabled){Enable-ScheduledTask -TaskName 'ODIN-Recolector-Web'|Out-Null;Start-ScheduledTask -TaskName 'ODIN-Recolector-Web'}
    throw
}
Write-Output "Recolector actualizado. Backup: $backup. Solo archivo: $SoloArchivo. No se ha modificado importaciones.json ni la fecha de corte."
