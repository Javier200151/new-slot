#Requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess, DefaultParameterSetName = 'Instalar')]
param(
    [string]$OdinRoot = 'C:\ODIN',
    [string]$RptRoot = 'C:\ProgramData\SqaMissionControl\servers\operativos\server',
    [string]$AddonRoot = 'C:\Mods_server\@ODIN',
    [Parameter(Mandatory, ParameterSetName = 'Verificar')][switch]$Verificar,
    [Parameter(Mandatory, ParameterSetName = 'Inicio')][switch]$FijarInicioImportacion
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
$privateCollector = Join-Path $storePath 'recoger-rpt.ps1'
$configPath = Join-Path $storePath 'recolector.json'
$cutoffPath = Join-Path $storePath 'inicio-importacion.utc'
$tokenPath = Join-Path $storePath 'import-token.dpapi'
$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$legacyArguments = '-NoProfile -NonInteractive -WindowStyle Hidden -File "{0}"' -f $runnerPath
$runnerArguments = '-NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -WindowStyle Hidden -File "{0}"' -f $runnerPath
$existingTask = Get-ScheduledTask -TaskPath '\' -TaskName $taskName -ErrorAction SilentlyContinue
$adminSids = 'S-1-5-18', 'S-1-5-32-544'
foreach ($path in @($storePath, $runnerPath, $privateCollector, $configPath, $cutoffPath, $tokenPath)) {
    if ((Test-Path -LiteralPath $path) -and
        ((Get-Item -LiteralPath $path).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw 'Una ruta privada de ODIN es un punto de reanalisis.'
    }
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

function Get-OdinHash([string]$Path) {
    if (Test-Path -LiteralPath $Path -PathType Leaf) { return (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash }
    return 'Falta el archivo'
}

function Get-OdinCutoff {
    if (!(Test-Path -LiteralPath $cutoffPath -PathType Leaf)) { return '' }
    $stamp = [IO.File]::ReadAllText($cutoffPath).Trim()
    $parsed = [datetime]::MinValue
    if (![datetime]::TryParseExact($stamp, 'o', [Globalization.CultureInfo]::InvariantCulture,
        [Globalization.DateTimeStyles]::RoundtripKind, [ref]$parsed) -or $parsed.Kind -ne 'Utc') {
        throw 'El inicio oficial guardado no es una fecha UTC valida. La importacion debe quedar deshabilitada.'
    }
    return $stamp
}

$cutoff = Get-OdinCutoff
if ($Verificar -or $FijarInicioImportacion) {
    $launchEnv = @{}
    foreach ($entry in $previous) {
        if ($entry -match '^(ODIN_LAUNCH_[A-Z_]+)=(.*)$') { $launchEnv[$Matches[1]] = $Matches[2] }
    }
    $settingsOk = $launchEnv['ODIN_LAUNCH_URL'] -ceq 'https://www.squadalpha.es/odin/api/v1/lanzamientos/resolver' -and
        $launchEnv['ODIN_LAUNCH_TOKEN'] -cmatch '^[0-9a-fA-F]{64}$' -and
        $launchEnv['ODIN_LAUNCH_SERVER_ID'] -ceq 'operativos' -and $launchEnv['ODIN_LAUNCH_ON_ERROR'] -cin @('record','skip')
    $privateFiles = @($runnerPath, $privateCollector, $configPath, $tokenPath)
    if ($cutoff) { $privateFiles += $cutoffPath }
    $privateOk = Test-Path -LiteralPath $storePath -PathType Container
    if ($privateOk) {
        $privateOk = (Get-Acl -LiteralPath $storePath).AreAccessRulesProtected
        foreach ($path in @($storePath) + $privateFiles) {
            if (!(Test-Path -LiteralPath $path)) { $privateOk = $false; continue }
            $rules = (Get-Acl -LiteralPath $path).GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])
            $writers = @($rules | Where-Object AccessControlType -eq Allow | ForEach-Object { $_.IdentityReference.Value })
            if (@($writers | Where-Object { $_ -notin $adminSids }).Count -or
                @($adminSids | Where-Object { $_ -notin $writers }).Count) { $privateOk = $false }
        }
    }
    $taskOk = $false
    if ($existingTask -and @($existingTask.Actions).Count -eq 1) {
        $taskOk = $existingTask.Principal.UserId -in ('SYSTEM', 'NT AUTHORITY\SYSTEM', 'S-1-5-18') -and
            $existingTask.Principal.LogonType -eq 'ServiceAccount' -and $existingTask.Actions[0].Execute -eq $powershell -and
            $existingTask.Actions[0].Arguments -ceq $runnerArguments -and $existingTask.Settings.MultipleInstances -eq 'IgnoreNew'
    }
    $pboHash = Get-OdinHash (Join-Path $AddonRoot 'addons\odin.pbo')
    $dllHash = Get-OdinHash (Join-Path $AddonRoot 'odin_launch_x64.dll')
    $pboOk = $pboHash -eq 'CC2D22EEC7A7832D2F123C5F7FB346024174F5815343FEF4FEDE34E9D894EE67'
    $dllOk = $dllHash -eq '8BB87B12DE2E3677CA6AF21513D3BF40681806B81B03E72F0074F1F12FC6EC50'
    $serviceReloaded = $false
    if ($service.ProcessId -gt 0 -and (Test-Path -LiteralPath $configPath -PathType Leaf)) {
        $process = Get-Process -Id $service.ProcessId -ErrorAction SilentlyContinue
        if ($process) { $serviceReloaded = $process.StartTime.ToUniversalTime() -ge (Get-Item -LiteralPath $configPath).LastWriteTimeUtc }
    }
    $collectorOk = $privateOk -and (Get-OdinHash $privateCollector) -eq (Get-OdinHash $sourceCollector)
    $sourceOk = $false
    if (Test-Path -LiteralPath $configPath -PathType Leaf) {
        $installedConfig = Get-Content -LiteralPath $configPath -Raw -Encoding UTF8 | ConvertFrom-Json
        $sourceOk = $installedConfig.RptRoot -ieq $RptRoot -and
            $installedConfig.Archive -ieq (Join-Path $OdinRoot 'misiones')
    }
    $disabled = $existingTask -and $existingTask.State -eq 'Disabled'
    if ($Verificar) {
        [pscustomobject]@{
            PboActual = $pboOk
            PboSHA256 = $pboHash
            DllActual = $dllOk
            DllSHA256 = $dllHash
            ConfiguracionDeLanzamientoPresente = $settingsOk
            PoliticaEnError = $launchEnv['ODIN_LAUNCH_ON_ERROR']
            ServicioRecargadoTrasConfigurar = $serviceReloaded
            RecolectorActual = $collectorOk
            RutaRPTCorrecta = $sourceOk
            RutaRPTEsperada = $RptRoot
            PermisosPrivadosCorrectos = $privateOk
            AccionYCuentaDeTareaCorrectas = $taskOk
            Tarea = if ($existingTask) { [string]$existingTask.State } else { 'Sin registrar' }
            InicioOficialUtc = if ($cutoff) { $cutoff } else { 'Sin fijar' }
        }
        return
    }
    if (!$sourceOk -or !$disabled -or !$taskOk -or !$privateOk -or !$settingsOk -or !$collectorOk -or !$pboOk -or !$dllOk -or !$serviceReloaded) {
        throw 'La instalacion necesita una revision antes de fijar el inicio. Ejecuta este script con -Verificar.'
    }
    if ($cutoff) {
        Write-Output "El inicio oficial sigue fijado en $cutoff. La tarea sigue deshabilitada."
        return
    }
    if (!$PSCmdlet.ShouldProcess($env:COMPUTERNAME, 'Fijar ahora el inicio de la importacion oficial')) { return }
    $cutoff = [datetime]::UtcNow.ToString('o', [Globalization.CultureInfo]::InvariantCulture)
    $temporary = Join-Path $storePath ([IO.Path]::GetRandomFileName())
    try {
        [IO.File]::WriteAllText($temporary, $cutoff, [Text.Encoding]::ASCII)
        [IO.File]::Move($temporary, $cutoffPath)
    } finally { if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) } }
    Write-Output "Inicio oficial fijado en $cutoff. La tarea sigue deshabilitada."
    return
}

if ($existingTask -and ($existingTask.State -ne 'Disabled' -or @($existingTask.Actions).Count -ne 1 -or
    $existingTask.Actions[0].Arguments -cnotin @($runnerArguments, $legacyArguments))) {
    throw 'ODIN-Recolector-Web ya existe y no corresponde a una tarea deshabilitada de este instalador.'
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
# Protect the runner and the encrypted import token before the task can see either.
$security = [Security.AccessControl.DirectorySecurity]::new()
$security.SetAccessRuleProtection($true, $false)
foreach ($sid in $adminSids) {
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
    [IO.File]::WriteAllBytes($tokenPath, $cipher)
} finally { [Array]::Clear($tokenBytes, 0, $tokenBytes.Length); $importToken = $null }

Copy-Item -LiteralPath $sourceCollector -Destination $privateCollector -Force
$config = @{ RptRoot = $RptRoot; Archive = (Join-Path $OdinRoot 'misiones') } | ConvertTo-Json -Compress
@'
$ErrorActionPreference = 'Stop'
$cutoffFile = Join-Path $PSScriptRoot 'inicio-importacion.utc'
if (!(Test-Path -LiteralPath $cutoffFile -PathType Leaf)) {
    throw 'La importacion web requiere fijar el inicio oficial.'
}
$cutoff = [IO.File]::ReadAllText($cutoffFile).Trim()
if (!$cutoff) { throw 'Falta la fecha de inicio oficial.' }
Add-Type -AssemblyName System.Security
$settings = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'recolector.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$cipher = [IO.File]::ReadAllBytes((Join-Path $PSScriptRoot 'import-token.dpapi'))
$bytes = [Security.Cryptography.ProtectedData]::Unprotect($cipher, $null, 'LocalMachine')
try {
    $env:ODIN_IMPORT_URL = 'https://www.squadalpha.es/odin/api/v1/importaciones/servidor'
    $env:ODIN_IMPORT_TOKEN = [Text.Encoding]::UTF8.GetString($bytes)
    & (Join-Path $PSScriptRoot 'recoger-rpt.ps1') -RptRoot $settings.RptRoot `
        -StatePath (Join-Path $PSScriptRoot 'importaciones.json') -InicioImportacionUtc $cutoff `
        -ArchivarEn $settings.Archive -SincronizarWeb -Vigilar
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

$action = New-ScheduledTaskAction -Execute $powershell -Argument $runnerArguments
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
    'ODIN_LAUNCH_ON_ERROR=skip'
)
try {
    [void](New-ItemProperty -LiteralPath $registryPath -Name Environment -PropertyType MultiString -Value ([string[]]$newEnvironment) -Force)
} catch {
    throw 'El recolector queda deshabilitado. No se pudo guardar el entorno de SQA Mission Control.'
} finally { $launchToken = $null; $newEnvironment = $null }
Set-Content -LiteralPath $configPath -Value $config -Encoding UTF8

$readyTask = Get-ScheduledTask -TaskName $taskName
if ($readyTask.State -ne 'Disabled') { throw 'Comprueba que la tarea web sigue deshabilitada.' }
Write-Output 'Entorno de ODIN preparado. Recolector web registrado y deshabilitado.'
Write-Output 'Durante la prueba conjunta, reinicia SqaMissionControl y arranca una mision de prueba para revisar la resolucion.'
Write-Output 'Antes de la primera actividad oficial, fija el limite con -FijarInicioImportacion. Las sesiones anteriores quedan excluidas.'
