#Requires -RunAsAdministrator
[CmdletBinding()]
param()
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$root = 'C:\ProgramData\SqaMissionControl\servers\operativos\server'
$oldRoot = 'C:\Arma3Server\Servers'
$store = Join-Path $env:ProgramData 'ODIN-Web'
$source = 'C:\ODIN\pruebas\configuracion-web-odin'
$configPath = Join-Path $store 'recolector.json'
$privateCollector = Join-Path $store 'recoger-rpt.ps1'
$runner = Join-Path $store 'recoger-web.ps1'
$tokenPath = Join-Path $store 'import-token.dpapi'
$cutoff = Join-Path $store 'inicio-importacion.utc'
$state = Join-Path $store 'importaciones.json'
$task = Get-ScheduledTask -TaskPath '\' -TaskName 'ODIN-Recolector-Web'
if ($task.State -ne 'Disabled' -or @($task.Actions).Count -ne 1 -or
    $task.Principal.UserId -notin @('SYSTEM','NT AUTHORITY\SYSTEM','S-1-5-18') -or
    $task.Actions[0].Arguments -cne ('-NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -WindowStyle Hidden -File "{0}"' -f $runner)) {
    throw 'La tarea existente debe estar deshabilitada y corresponder al instalador oficial.'
}
$info = Get-ScheduledTaskInfo -TaskPath '\' -TaskName 'ODIN-Recolector-Web'
if ($info.LastTaskResult -eq 267009) { throw 'El recolector sigue ejecutandose.' }
foreach ($path in @($root,$store,$source,$configPath,$privateCollector,$runner,$tokenPath,
    (Join-Path $source 'Preparar-ODIN-Web.ps1'),(Join-Path $source 'recoger-rpt.ps1'))) {
    if (!(Test-Path -LiteralPath $path) -or ((Get-Item -LiteralPath $path).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Ruta ausente o punto de reanalisis: $path"
    }
}
# Do not operate on a different installation or rewrite credentials.
$rules = (Get-Acl -LiteralPath $store).GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])
if (!(Get-Acl -LiteralPath $store).AreAccessRulesProtected -or @($rules | Where-Object {
    $_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')
}).Count) { throw 'La carpeta privada no tiene los permisos esperados.' }
$config = Get-Content -LiteralPath $configPath -Raw -Encoding UTF8 | ConvertFrom-Json
if ($config.RptRoot -notin @($oldRoot,$root) -or $config.Archive -ine 'C:\ODIN\misiones') {
    throw 'Configuracion de recolector desconocida; no se modificara.'
}
$oldHash = 'AFB21268CAFA105AB5502FC5DEB121012E3AA94C4C86893B9BC599BDE8FD0278'
$newHash = (Get-FileHash -LiteralPath (Join-Path $PSScriptRoot 'recoger-rpt.ps1')).Hash
$currentHash = (Get-FileHash -LiteralPath $privateCollector).Hash
if ($currentHash -notin @($oldHash,$newHash)) { throw 'Version del recolector instalado no reconocida.' }
foreach ($name in 'recoger-rpt.ps1','Preparar-ODIN-Web.ps1','Actualizar-ODIN-MissionControl.ps1') {
    $tokens = $null; $errors = $null
    [void][System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot $name),[ref]$tokens,[ref]$errors)
    if ($errors.Count) { throw "Error de sintaxis en $name" }
}
$backup = Join-Path $store ('backup-011-' + [guid]::NewGuid().ToString('N'))
[void](New-Item -ItemType Directory -Path $backup)
# Preserve the original timestamp used by the installer as service-environment marker.
# This migration never changes the service environment.
$configTimestamp = (Get-Item -LiteralPath $configPath).LastWriteTimeUtc
$changes = @(
    @{ Path = $configPath; Backup = 'recolector.json' },
    @{ Path = $privateCollector; Backup = 'private-recoger-rpt.ps1' },
    @{ Path = (Join-Path $source 'recoger-rpt.ps1'); Backup = 'source-recoger-rpt.ps1' },
    @{ Path = (Join-Path $source 'Preparar-ODIN-Web.ps1'); Backup = 'source-Preparar-ODIN-Web.ps1' }
)
foreach ($entry in $changes) { Copy-Item -LiteralPath $entry.Path -Destination (Join-Path $backup $entry.Backup) }
$protected = @($tokenPath,$runner,$cutoff,$state) | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf }
$before = @{}; foreach ($path in $protected) { $before[$path] = (Get-FileHash -LiteralPath $path).Hash }
try {
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'recoger-rpt.ps1') -Destination $privateCollector -Force
    foreach ($name in 'recoger-rpt.ps1','Preparar-ODIN-Web.ps1') {
        $dest = Join-Path $source $name
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot $name) -Destination $dest -Force
        Unblock-File -LiteralPath $dest
    }
    Unblock-File -LiteralPath $privateCollector
    $config.RptRoot = $root
    $json = $config | ConvertTo-Json -Depth 10 -Compress
    [IO.File]::WriteAllText($configPath,$json,[Text.UTF8Encoding]::new($false))
    (Get-Item -LiteralPath $configPath).LastWriteTimeUtc = $configTimestamp
    foreach ($path in $protected) {
        if ((Get-FileHash -LiteralPath $path).Hash -ne $before[$path]) { throw 'Un archivo protegido ha cambiado.' }
    }
    if ((Get-FileHash -LiteralPath $privateCollector).Hash -ne $newHash -or
        (Get-ScheduledTask -TaskName 'ODIN-Recolector-Web').State -ne 'Disabled') { throw 'Verificacion posterior fallida.' }
} catch {
    foreach ($entry in $changes) { Copy-Item -LiteralPath (Join-Path $backup $entry.Backup) -Destination $entry.Path -Force }
    (Get-Item -LiteralPath $configPath).LastWriteTimeUtc = $configTimestamp
    throw
}
Write-Output "Recolector actualizado. Origen: $root"
Write-Output 'Perfil enviado: operativos. Tarea sigue Disabled. Tokens y corte UTC intactos.'
Write-Output "Respaldo privado: $backup"
& (Join-Path $source 'Preparar-ODIN-Web.ps1') -Verificar
