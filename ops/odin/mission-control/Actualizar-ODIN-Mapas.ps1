#Requires -RunAsAdministrator
[CmdletBinding()]
param()
$ErrorActionPreference='Stop'
Set-StrictMode -Version Latest
$store='C:\ProgramData\ODIN-Web'
$name='ODIN-Archivo-Web'
$target=Join-Path $store 'sincronizar-archivo.ps1'
$source=Join-Path $PSScriptRoot 'sincronizar-archivo.ps1'
foreach($p in @($store,$target,$source,(Join-Path $store 'import-token.dpapi'),(Join-Path $store 'inicio-importacion.utc'))){
    if(!(Test-Path -LiteralPath $p) -or ((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Instalacion ODIN no segura o incompleta.'}
}
foreach($p in @('C:\ODIN','C:\ODIN\visor','C:\ODIN\visor\mapa')){
    if(!(Test-Path -LiteralPath $p -PathType Container) -or ((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw ('Falta la carpeta original de mapas: '+$p)}
}
$acl=Get-Acl -LiteralPath $store
$rules=$acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])
if(!$acl.AreAccessRulesProtected -or @($rules|Where-Object{$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')}).Count){throw 'Permisos de la carpeta ODIN-Web no seguros.'}
$task=Get-ScheduledTask -TaskName $name
if($task.Principal.UserId -notin @('SYSTEM','NT AUTHORITY\SYSTEM','S-1-5-18') -or @($task.Actions).Count -ne 1 -or $task.Actions[0].Arguments -notmatch [regex]::Escape($target)){throw 'Tarea instalada no reconocida.'}
$tokens=$null;$errors=$null
[void][System.Management.Automation.Language.Parser]::ParseFile($source,[ref]$tokens,[ref]$errors)
if($errors.Count){$errors|ForEach-Object{Write-Host $_.Message};throw 'El nuevo script no supera la comprobacion de sintaxis.'}
$current=(Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash.ToLowerInvariant()
$new=(Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLowerInvariant()
if($current -ceq $new){Write-Host 'El sincronizador de mapas ya esta instalado.';if($task.State -ne 'Running'){Start-ScheduledTask -TaskName $name};return}
$expected='312a5dba9d704470164e7e0266178516447fb0982d5b9ef0af3b717124dcd79e'
if($current -cne $expected){throw 'El sincronizador actual no coincide con el parche 023-024. No se sobrescribe automaticamente.'}
$backup=Join-Path $store ('backup-mapas-025-'+[guid]::NewGuid().ToString('N'))
[void](New-Item -ItemType Directory -Path $backup)
$old=Join-Path $backup 'sincronizar-archivo.ps1'
$temp=Join-Path $store ('mapas-025-'+[guid]::NewGuid().ToString('N')+'.tmp')
$replaced=$false
try{
    Copy-Item -LiteralPath $target -Destination $old
    Copy-Item -LiteralPath $source -Destination $temp
    Unblock-File -LiteralPath $temp
    Stop-ScheduledTask -TaskName $name
    for($i=0;$i -lt 30 -and (Get-ScheduledTask -TaskName $name).State -eq 'Running';$i++){Start-Sleep -Seconds 1}
    if((Get-ScheduledTask -TaskName $name).State -eq 'Running'){throw 'No se ha podido detener la tarea de sincronizacion.'}
    [IO.File]::Replace($temp,$target,$null);$replaced=$true
    if((Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash.ToLowerInvariant() -cne $new){throw 'La copia instalada no coincide con el paquete.'}
    Start-ScheduledTask -TaskName $name
    Write-Host ('ODIN-Archivo-Web actualizado. Backup: '+$backup)
    Write-Host 'No se han modificado los mapas, las grabaciones, la fecha de corte ni el recolector RPT.'
}catch{
    $failure=$_.Exception.Message
    if($replaced){Stop-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue;Copy-Item -LiteralPath $old -Destination $target -Force}
    Start-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
    throw $failure
}finally{if(Test-Path -LiteralPath $temp){Remove-Item -LiteralPath $temp -Force}}
