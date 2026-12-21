[CmdletBinding()]
param()
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
foreach ($name in 'recoger-rpt.ps1','Preparar-ODIN-Web.ps1','Actualizar-ODIN-MissionControl.ps1','Test-ODIN-MissionControl.ps1') {
    $tokens = $null; $errors = $null
    [void][System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot $name),[ref]$tokens,[ref]$errors)
    if ($errors.Count) { throw "Error de sintaxis en $name" }
}
$collector = Join-Path $PSScriptRoot 'recoger-rpt.ps1'
$root = Join-Path ([IO.Path]::GetTempPath()) ('odin-test-' + [guid]::NewGuid().ToString('N'))
try {
    $main = Join-Path $root 'server'
    foreach ($dir in $main,(Join-Path $main 'nested'),(Join-Path $root 'hc1'),(Join-Path $root 'hc2'),(Join-Path $root 'hc3'),(Join-Path $root 'Academia')) {
        [void](New-Item -ItemType Directory -Path $dir -Force)
    }
    function New-TestSession([string]$id) {
        @(
            "ODIN START $id Altis 850 combat odin2",
            ('ODIN PLAYER {0} [0,1,"Test","Alpha",[1,2,3],[0,1,0],[]]' -f $id),
            "ODIN END $id 30"
        ) -join "`n"
    }
    $old = '2026-12-07-12-0-0-0-1-1'; $new = '2026-12-08-12-0-0-0-1-1'
    Set-Content -LiteralPath (Join-Path $main 'arma3server_test.rpt') -Value ((New-TestSession $old) + "`n" + (New-TestSession $new)) -Encoding UTF8
    foreach ($dir in (Join-Path $main 'nested'),(Join-Path $root 'hc1'),(Join-Path $root 'hc2'),(Join-Path $root 'hc3'),(Join-Path $root 'Academia')) {
        Set-Content -LiteralPath (Join-Path $dir 'arma3server_excluded.rpt') -Value (New-TestSession $new) -Encoding UTF8
    }
    # Collector must not discard new ODIN record kinds just because Laravel does not yet know them.
    Add-Content -LiteralPath (Join-Path $main 'arma3server_test.rpt') -Value @(
        'ODIN GLOBAL 2026-12-08-12-0-0-0-1-1 [4,"e1","B_HMG_01_high_F","vehicle",[1,2,3],0,[0,0,0],true,"WEST","","M2",1]',
        'ODIN SENSOR_V2 2026-12-08-12-0-0-0-1-1 [5,"future"]'
    ) -Encoding UTF8
    $cutoff = '2026-12-08T11:00:00.0000000Z'
    $result = @(& $collector -RptRoot $main -PerfilFijo operativos -Listar -InicioImportacionUtc $cutoff)
    if ($result.Count -ne 1 -or $result[0].Perfil -ne 'operativos' -or $result[0].Sesion -ne $new -or $result[0].Rpt -ne 'arma3server_test.rpt') {
        throw 'Fallo en ruta, perfil, exclusion de subcarpetas o corte historico.'
    }
    $archive = Join-Path $root 'archive'
    [void](& $collector -RptRoot $main -PerfilFijo operativos -ArchivarEn $archive -InicioImportacionUtc $cutoff -MinutosInactividad 1)
    $compressed = @(Get-ChildItem -LiteralPath $archive -File -Filter '*.rpt.gz')
    if ($compressed.Count -ne 1) { throw 'El recolector no genero el archivo de la sesion seleccionada.' }
    $fs = [IO.File]::OpenRead($compressed[0].FullName)
    $gz = [IO.Compression.GZipStream]::new($fs,[IO.Compression.CompressionMode]::Decompress)
    $reader = [IO.StreamReader]::new($gz,[Text.Encoding]::UTF8)
    try { $contents = $reader.ReadToEnd() } finally { $reader.Dispose() }
    if (!$contents.Contains('ODIN GLOBAL '+$new+' ') -or !$contents.Contains('ODIN SENSOR_V2 '+$new+' ') -or
        $contents.Contains('ODIN PLAYER '+$old+' ')) {
        throw 'El archivo no conserva GLOBAL y tipos futuros, o ha mezclado sesiones.'
    }
    Write-Output 'OK: sintaxis PowerShell, perfil operativos, solo RPT directos, exclusion HC/academias y corte UTC.'
    Write-Output 'OK: archivo conserva GLOBAL y tipos ODIN futuros, sin mezclar sesiones.'
    Write-Output 'Prueba local sin red, sin credenciales y sin importaciones.'
} finally { if (Test-Path -LiteralPath $root) { Remove-Item -LiteralPath $root -Recurse -Force } }
