#Requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess)]
param(
    [string]$OdinRoot = 'C:\ODIN',
    [string]$RptRoot = 'C:\Arma3Server\Servers'
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$serviceName = 'SqaMissionControl'
$service = Get-CimInstance Win32_Service -Filter "Name='$serviceName'"
if (!$service -or $service.StartName -ne 'LocalSystem') {
    throw 'No se ha encontrado SQA Mission Control bajo Local System en esta maquina.'
}
if (!(Test-Path -LiteralPath $RptRoot -PathType Container)) { throw 'Falta la carpeta de RPT del dedicado.' }
$collector = Join-Path $OdinRoot 'ODIN\servidor\recoger-rpt.ps1'
$sourceCollector = Join-Path $PSScriptRoot 'recoger-rpt.ps1'
if (!(Test-Path -LiteralPath $collector -PathType Leaf)) { throw 'Falta el recolector local de ODIN.' }
if (!(Test-Path -LiteralPath $sourceCollector -PathType Leaf)) { throw 'Coloca el recolector actualizado junto a este instalador.' }
$taskName = 'ODIN-Recolector-Web'
$storePath = Join-Path $env:ProgramData 'ODIN-Web'
$runnerPath = Join-Path $storePath 'recoger-web.ps1'
$existingTask = Get-ScheduledTask -TaskPath '\' -TaskName $taskName -ErrorAction SilentlyContinue
if ($existingTask -and ($existingTask.State -ne 'Disabled' -or @($existingTask.Actions).Count -ne 1 -or
    $existingTask.Actions[0].Arguments -notlike "*-File `"$runnerPath`"")) {
    throw 'ODIN-Recolector-Web ya existe y no corresponde a una tarea deshabilitada de este instalador.'
}
if ((Test-Path -LiteralPath $storePath) -and
    ((Get-Item -LiteralPath $storePath).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
    throw 'La carpeta privada de ODIN es un punto de reanalisis.'
}
$registryPath = "HKLM:\SYSTEM\CurrentControlSet\Services\$serviceName"
$serviceKey = Get-Item -LiteralPath $registryPath
try {
    if ($serviceKey.GetValueNames() -contains 'Environment' -and
        $serviceKey.GetValueKind('Environment') -ne [Microsoft.Win32.RegistryValueKind]::MultiString) {
        throw 'El valor Environment del servicio tiene un formato inesperado.'
    }
    $previous = @($serviceKey.GetValue('Environment', [string[]]@()))
} finally {
    $serviceKey.Dispose()
}
if ($previous -match '(?i)^ODIN_LAUNCH_PROFILE=.+') {
    throw 'El servicio ya fuerza un perfil global. Comprueba ese valor antes de asociar varios perfiles.'
}

if (!$PSCmdlet.ShouldProcess($env:COMPUTERNAME, 'Preparar ODIN y registrar el recolector web deshabilitado')) { return }

function Read-OdinToken([string]$Prompt) {
    $secret = Read-Host $Prompt -AsSecureString
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
    try { $token = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer); $secret.Dispose() }
    if ($token -cnotmatch '^[a-fA-F0-9]{64}$') { throw 'El token debe tener 64 caracteres hexadecimales.' }
    return $token
}

$importToken = Read-OdinToken 'Token de importacion de grabaciones'
$launchToken = Read-OdinToken 'Token de resolucion de lanzamientos'
if ($importToken -ceq $launchToken) { throw 'Las dos credenciales deben ser distintas.' }
$powershell = Get-Command pwsh.exe -ErrorAction SilentlyContinue
if (!$powershell) { $powershell = Get-Command powershell.exe }

# Protect the runner and the encrypted import token before the task can see either.
$security = [Security.AccessControl.DirectorySecurity]::new()
$security.SetAccessRuleProtection($true, $false)
foreach ($sid in 'S-1-5-18', 'S-1-5-32-544') {
    $identity = [Security.Principal.SecurityIdentifier]::new($sid)
    $rule = [Security.AccessControl.FileSystemAccessRule]::new($identity, 'FullControl',
        'ContainerInherit, ObjectInherit', 'None', 'Allow')
    $security.AddAccessRule($rule)
}
[void][IO.Directory]::CreateDirectory($storePath)
Set-Acl -LiteralPath $storePath -AclObject $security
Add-Type -AssemblyName System.Security
$tokenBytes = [Text.Encoding]::UTF8.GetBytes($importToken)
try {
    $cipher = [Security.Cryptography.ProtectedData]::Protect($tokenBytes, $null, 'LocalMachine')
    [IO.File]::WriteAllBytes((Join-Path $storePath 'import-token.dpapi'), $cipher)
} finally { [Array]::Clear($tokenBytes, 0, $tokenBytes.Length); $importToken = $null }

$config = @{ Collector = $collector; RptRoot = $RptRoot } | ConvertTo-Json -Compress
Set-Content -LiteralPath (Join-Path $storePath 'recolector.json') -Value $config -Encoding UTF8
@'
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Security
$settings = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'recolector.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$cipher = [IO.File]::ReadAllBytes((Join-Path $PSScriptRoot 'import-token.dpapi'))
$bytes = [Security.Cryptography.ProtectedData]::Unprotect($cipher, $null, 'LocalMachine')
try {
    $env:ODIN_IMPORT_URL = 'https://www.squadalpha.es/odin/api/v1/importaciones/servidor'
    $env:ODIN_IMPORT_TOKEN = [Text.Encoding]::UTF8.GetString($bytes)
    & $settings.Collector -RptRoot $settings.RptRoot -StatePath (Join-Path $PSScriptRoot 'importaciones.json') -Vigilar
} finally {
    [Array]::Clear($bytes, 0, $bytes.Length)
    Remove-Item Env:ODIN_IMPORT_TOKEN -ErrorAction SilentlyContinue
}
'@ | Set-Content -LiteralPath $runnerPath -Encoding UTF8

if ((Get-FileHash -LiteralPath $collector).Hash -ne (Get-FileHash -LiteralPath $sourceCollector).Hash) {
    $backupPath = Join-Path $storePath 'recoger-rpt.anterior.ps1'
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $collector -Destination $backupPath }
    Copy-Item -LiteralPath $sourceCollector -Destination $collector
}

$action = New-ScheduledTaskAction -Execute $powershell.Source -Argument ('-NoProfile -NonInteractive -WindowStyle Hidden -File "{0}"' -f $runnerPath)
$trigger = New-ScheduledTaskTrigger -AtStartup
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount
$settings = New-ScheduledTaskSettingsSet -Disable -StartWhenAvailable -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew
$task = New-ScheduledTask -Action $action -Trigger $trigger -Principal $principal -Settings $settings
[void](Register-ScheduledTask -TaskName $taskName -InputObject $task -Force)

$newEnvironment = @($previous | Where-Object { $_ -notmatch '(?i)^ODIN_LAUNCH_(URL|TOKEN|SERVER_ID|ON_ERROR)=' })
$newEnvironment += @(
    'ODIN_LAUNCH_URL=https://www.squadalpha.es/odin/api/v1/lanzamientos/resolver'
    "ODIN_LAUNCH_TOKEN=$launchToken"
    'ODIN_LAUNCH_SERVER_ID=operativos'
    'ODIN_LAUNCH_ON_ERROR=record'
)
try {
    [void](New-ItemProperty -LiteralPath $registryPath -Name Environment -PropertyType MultiString -Value ([string[]]$newEnvironment) -Force)
} catch {
    throw 'El recolector queda deshabilitado. No se pudo guardar el entorno de SQA Mission Control.'
} finally { $launchToken = $null; $newEnvironment = $null }

$readyTask = Get-ScheduledTask -TaskName $taskName
if ($readyTask.State -ne 'Disabled') { throw 'Comprueba que la tarea web sigue deshabilitada.' }
Write-Output 'Entorno de ODIN preparado. Recolector web registrado y deshabilitado.'
Write-Output 'Durante la prueba conjunta, reinicia SqaMissionControl y arranca una mision de prueba para revisar la resolucion.'
Write-Output 'Habilitar y arrancar ODIN-Recolector-Web recorrera los RPT historicos disponibles en el dedicado.'
