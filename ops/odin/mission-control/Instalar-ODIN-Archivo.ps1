#Requires -RunAsAdministrator
[CmdletBinding()]
param()
$ErrorActionPreference='Stop'
$store='C:\ProgramData\ODIN-Web'
$name='ODIN-Archivo-Web'
foreach($p in @($store,(Join-Path $store 'recolector.json'),(Join-Path $store 'import-token.dpapi'),(Join-Path $store 'inicio-importacion.utc'))){
    if(!(Test-Path -LiteralPath $p) -or ((Get-Item -LiteralPath $p).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Instalacion ODIN no segura o incompleta.'}
}
$acl=Get-Acl -LiteralPath $store
$rules=$acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])
if(!$acl.AreAccessRulesProtected -or @($rules|Where-Object{$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')}).Count){throw 'Permisos de la carpeta ODIN-Web no seguros.'}
$root='C:\ODIN\misiones'
$mirror=Join-Path $root 'web-revisiones'
if(!(Test-Path -LiteralPath $root -PathType Container) -or ((Get-Item -LiteralPath $root).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Directorio de archivos no seguro.'}
if(!(Test-Path -LiteralPath $mirror)){
    [void](New-Item -ItemType Directory -Path $mirror)
    $security=[Security.AccessControl.DirectorySecurity]::new();$security.SetAccessRuleProtection($true,$false)
    foreach($sid in @('S-1-5-18','S-1-5-32-544')){
        $identity=[Security.Principal.SecurityIdentifier]::new($sid)
        $security.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($identity,'FullControl','ContainerInherit, ObjectInherit','None','Allow'))
    }
    Set-Acl -LiteralPath $mirror -AclObject $security
}
if((Get-Item -LiteralPath $mirror).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Espejo no seguro.'}
$mirrorAcl=Get-Acl -LiteralPath $mirror
if(!$mirrorAcl.AreAccessRulesProtected -or @($mirrorAcl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])|Where-Object{$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')}).Count){throw 'Permisos del espejo no seguros.'}
$source=Join-Path $PSScriptRoot 'sincronizar-archivo.ps1'
$tokens=$null;$errors=$null;[void][System.Management.Automation.Language.Parser]::ParseFile($source,[ref]$tokens,[ref]$errors)
if($errors.Count){$errors|ForEach-Object{Write-Error $_.Message};throw 'Error de sintaxis.'}
$target=Join-Path $store 'sincronizar-archivo.ps1'
$existing=Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
if($existing){throw 'La tarea ya existe. No se sobrescribira automaticamente.'}
if(Test-Path -LiteralPath $target){throw 'Ya existe un script instalado. Revisar antes de reemplazar.'}
Copy-Item -LiteralPath $source -Destination $target
Unblock-File -LiteralPath $target
$exe=Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$action=New-ScheduledTaskAction -Execute $exe -Argument ('-NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -WindowStyle Hidden -File "{0}"' -f $target)
$trigger=New-ScheduledTaskTrigger -AtStartup
$principal=New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount
$settings=New-ScheduledTaskSettingsSet -StartWhenAvailable -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings | Out-Null
Start-ScheduledTask -TaskName $name
Write-Output 'Tarea ODIN-Archivo-Web iniciada. No se ha tocado el recolector existente ni sus credenciales.'
