[CmdletBinding()]
param(
    [string]$RptRoot = $(if ($env:ODIN_RPT_ROOT) { $env:ODIN_RPT_ROOT } else { 'C:\Arma3Server\Servers' }),
    [string]$ImportUrl = $env:ODIN_IMPORT_URL,
    [string]$StatePath = (Join-Path $env:LOCALAPPDATA 'ODIN\importaciones.json'),
    [string]$ArchivarEn,
    [switch]$RutasLocales,
    [switch]$Vigilar,
    [switch]$SincronizarWeb,
    [ValidateRange(1, 1440)][int]$MinutosInactividad = 15,
    [switch]$Listar
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$recordPattern = '\bODIN (START|PLAYER|END|DETAIL|EVENT|CONTACTS|MEDICAL|VEHICLE) ([\d-]+) (.*)$'
$odinUtf8 = New-Object System.Text.UTF8Encoding($false)
$odinStrictUtf8 = New-Object System.Text.UTF8Encoding($false, $true)

function Read-OdinRpt([string]$Path) {
    $sharing = [IO.FileShare]::ReadWrite -bor [IO.FileShare]::Delete
    $stream = [IO.File]::Open($Path, [IO.FileMode]::Open, [IO.FileAccess]::Read, $sharing)
    try {
        $reader = [IO.StreamReader]::new($stream, $odinStrictUtf8, $true, 65536, $true)
        try {
            $text = $reader.ReadToEnd()
        } catch {
            if ($_.Exception.GetBaseException() -isnot [Text.DecoderFallbackException]) { throw }
            $stream.Position = 0
            $alternative = [IO.StreamReader]::new($stream, [Text.Encoding]::GetEncoding(1252), $true, 65536, $true)
            try { $text = $alternative.ReadToEnd() } finally { $alternative.Dispose() }
        } finally {
            $reader.Dispose()
        }
        # The server may still be writing the last line.
        return $text.Substring(0, $text.LastIndexOf([char]10) + 1)
    } finally {
        $stream.Dispose()
    }
}

function Test-OdinPlayer([string]$Payload) {
    try {
        # SQF doubles embedded quotes and leaves literal backslashes in strings.
        $json = [regex]::Replace($Payload, '"(?:""|[^"])*"', {
            param($token)
            $value = $token.Value.Substring(1, $token.Length - 2)
            return '"' + $value.Replace('\', '\\').Replace('""', '\"') + '"'
        })
        $fields = ConvertFrom-Json -InputObject $json -ErrorAction Stop
        if ($fields -isnot [array] -or $fields.Count -lt 7) { return $false }
        $stamp = $fields[0]
        $player = $fields[1]
        if ($stamp -isnot [ValueType] -or $stamp -is [bool] -or $stamp -lt 0 -or
            $player -isnot [ValueType] -or $player -is [bool] -or
            $fields[2] -isnot [string] -or $fields[3] -isnot [string] -or $fields[6] -isnot [array]) {
            return $false
        }
        foreach ($vector in @($fields[4], $fields[5])) {
            if ($vector -isnot [array] -or $vector.Count -lt 2) { return $false }
            foreach ($value in $vector) {
                if ($value -isnot [ValueType] -or $value -is [bool] -or
                    [double]::IsInfinity([double]$value) -or [double]::IsNaN([double]$value)) { return $false }
            }
        }
        return $true
    } catch { return $false }
}

function Get-OdinSessions([string]$Text, [string]$FallbackTitle, [bool]$IncludeStarted) {
    $sessions = @{}
    $missionFile = ''
    $missionTitle = ''
    $currentSession = $null
    $reader = [IO.StringReader]::new($Text)
    try {
        while ($null -ne ($line = $reader.ReadLine())) {
            if ($line -match '(?:^|\s)Mission (name|file):\s*(.+?)\s*$') {
                if ($Matches[1] -eq 'file') {
                    $missionFile = $Matches[2]
                    $missionTitle = ''
                } else { $missionTitle = $Matches[2] }
            }
            if ($line -cmatch '"(ODIN .*)"\s*$') { $line = $Matches[1].Replace('""', '"') }
            if ($line -cnotmatch $recordPattern) { continue }
            $kind, $id, $payload = $Matches[1], $Matches[2], $Matches[3]
            if ($id.Length -gt 96 -or $id -notmatch '^\d+(?:-\d+)*$') { continue }
            if (-not $sessions.ContainsKey($id)) {
                $sessions[$id] = [pscustomobject]@{
                    Id = $id
                    Mission = $FallbackTitle
                    World = ''
                    Started = $false
                    Closed = $false
                    Superseded = $false
                    HasPlayer = $false
                    Records = [System.Text.StringBuilder]::new()
                }
            }
            $session = $sessions[$id]
            switch ($kind) {
                'START' {
                    if ($null -ne $currentSession -and $currentSession.Id -ne $id) {
                        $currentSession.Superseded = $true
                    }
                    $currentSession = $session
                    $session.Started = $true
                    $session.Mission = if ($missionTitle) { $missionTitle } elseif ($missionFile) { $missionFile } else { $FallbackTitle }
                    $session.World = ($payload -split '\s+', 2)[0]
                }
                'PLAYER' {
                    if (-not $session.HasPlayer) { $session.HasPlayer = Test-OdinPlayer $payload }
                }
                'END' {
                    if ($payload -match '^\d+(?:\.\d+)?(?:[eE][+-]?\d+)?(?:\s|$)') { $session.Closed = $true }
                }
            }
            [void]$session.Records.Append('ODIN ').Append($kind).Append(' ').Append($id).Append(' ').Append($payload).Append("`n")
        }
    } finally {
        $reader.Dispose()
    }
    $sessions.Values | Where-Object { $_.HasPlayer -or ($IncludeStarted -and $_.Started) } | Sort-Object Id
}

function Compress-OdinRpt([string]$Content) {
    $output = [IO.MemoryStream]::new()
    try {
        $gzip = [IO.Compression.GZipStream]::new($output, [IO.Compression.CompressionLevel]::Optimal, $true)
        $writer = [IO.StreamWriter]::new($gzip, $odinUtf8)
        try { $writer.Write($Content) } finally { $writer.Dispose() }
        return ,$output.ToArray()
    } finally { $output.Dispose() }
}

function Get-OdinGzipLength([string]$Path) {
    if (-not [IO.File]::Exists($Path)) { return -1 }
    $share = [IO.FileShare]::ReadWrite -bor [IO.FileShare]::Delete
    $stream = [IO.File]::Open($Path, [IO.FileMode]::Open, [IO.FileAccess]::Read, $share)
    try {
        if ($stream.Length -lt 20 -or $stream.ReadByte() -ne 31 -or $stream.ReadByte() -ne 139) { return -1 }
        [void]$stream.Seek(-4, [IO.SeekOrigin]::End)
        $reader = [IO.BinaryReader]::new($stream)
        return $reader.ReadUInt32()
    } finally { $stream.Dispose() }
}

function Save-OdinArchive($Session, [string]$Directory, [bool]$Final) {
    $plain = Join-Path $Directory "odin-$($Session.Id).rpt"
    $packed = "$plain.gz"
    $content = "Mission name: $($Session.Mission)`n" + $Session.Records.ToString()
    $size = $odinUtf8.GetByteCount($content)
    $packedSize = Get-OdinGzipLength $packed
    if ($size -lt $packedSize) { return }
    $plainExists = [IO.File]::Exists($plain)
    if ($Final -and $plainExists -and -not $content.StartsWith([IO.File]::ReadAllText($plain), [StringComparison]::Ordinal)) {
        throw "La copia local de $($Session.Id) difiere del RPT de origen."
    }
    if (-not $Final -and ($size -eq $packedSize -or
        ($plainExists -and (Get-Item -LiteralPath $plain).Length -ge $size))) { return }
    $destination = if ($Final) { $packed } else { $plain }

    $temporary = [IO.Path]::Combine($Directory, [IO.Path]::GetRandomFileName())
    try {
        if (-not $Final -or $plainExists -or $size -gt $packedSize) {
            if ($Final) { [IO.File]::WriteAllBytes($temporary, (Compress-OdinRpt $content)) }
            else { [IO.File]::WriteAllText($temporary, $content, $odinUtf8) }
            if ([IO.File]::Exists($destination)) {
                [IO.File]::Replace($temporary, $destination, [System.Management.Automation.Language.NullString]::Value)
            } else {
                [IO.File]::Move($temporary, $destination)
            }
        }
        if ($Final -and $plainExists) { [IO.File]::Delete($plain) }
    } finally {
        if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) }
    }
}

function Get-OdinFiles {
    $locations = @()
    if (Test-Path -LiteralPath $root -PathType Container) {
        $locations += $root
        $locations += Get-ChildItem -LiteralPath $root -Directory | Where-Object {
            $_.Name -notmatch '_hc\d*$' -and -not ($_.Attributes -band [IO.FileAttributes]::ReparsePoint)
        } | Select-Object -ExpandProperty FullName
    }
    if ($RutasLocales) {
        $locations += @(
            (Join-Path $env:USERPROFILE 'AppData\Local\Arma 3'),
            (Join-Path $env:USERPROFILE 'AppData\Local\Arma 3 Server'),
            (Join-Path $env:USERPROFILE 'Downloads')
        )
    }
    $pattern = if ($RutasLocales) { 'arma3*.rpt' } else { 'arma3server*.rpt' }
    foreach ($location in $locations | Select-Object -Unique) {
        if (-not (Test-Path -LiteralPath $location -PathType Container)) { continue }
        Get-ChildItem -LiteralPath $location -File -Filter $pattern | Where-Object {
            $_.Extension -eq '.rpt' -and -not ($_.Attributes -band [IO.FileAttributes]::ReparsePoint)
        }
    }
}

function Save-OdinState([hashtable]$Files, [string]$Destination) {
    $parent = Split-Path -Parent $Destination
    [void][IO.Directory]::CreateDirectory($parent)
    $temporary = [IO.Path]::Combine($parent, [IO.Path]::GetRandomFileName())
    try {
        $json = @{ source = $root; endpoint = $endpoint.AbsoluteUri; files = $Files } | ConvertTo-Json -Depth 6
        [IO.File]::WriteAllText($temporary, $json, $odinUtf8)
        if ([IO.File]::Exists($Destination)) { [IO.File]::Replace($temporary, $Destination, [System.Management.Automation.Language.NullString]::Value) }
        else { [IO.File]::Move($temporary, $Destination) }
    } finally {
        if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) }
    }
}

function Send-OdinSession($Client, [uri]$Endpoint, [string]$Profile, $Session) {
    $form = [Net.Http.MultipartFormDataContent]::new()
    $response = $null
    try {
        $form.Add([Net.Http.StringContent]::new($Session.Id), 'odin_session_id')
        $form.Add([Net.Http.StringContent]::new($Profile, $odinUtf8), 'profile')
        $form.Add([Net.Http.StringContent]::new($Session.Mission, $odinUtf8), 'mission_name')
        $payload = [Net.Http.ByteArrayContent]::new((Compress-OdinRpt ($Session.Records.ToString())))
        $payload.Headers.ContentType = [Net.Http.Headers.MediaTypeHeaderValue]::new('application/gzip')
        $form.Add($payload, 'rpt', "odin-$($Session.Id).rpt.gz")
        $response = $Client.PostAsync($Endpoint, $form).GetAwaiter().GetResult()
        if (-not $response.IsSuccessStatusCode) { throw "El importador devolvio HTTP $([int]$response.StatusCode)." }
        $receipt = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult() | ConvertFrom-Json
        if ($receipt.estado -notin @('pendiente', 'procesando', 'lista', 'error') -or -not $receipt.id) {
            throw 'El servidor no confirmo la importacion.'
        }
        if ($receipt.estado -eq 'error') { Write-Warning "Importacion $($receipt.id) requiere revision en Laravel." }
    } finally {
        if ($null -ne $response) { $response.Dispose() }
        $form.Dispose()
    }
}

$root = [IO.Path]::GetFullPath($RptRoot)
if (-not $RutasLocales -and -not (Test-Path -LiteralPath $root -PathType Container)) {
    throw 'La ruta de RPT debe ser una carpeta.'
}
$archive = $ArchivarEn -and -not $Listar
$upload = -not $Listar -and (-not $ArchivarEn -or $SincronizarWeb)
if ($archive) {
    $ArchivarEn = [IO.Path]::GetFullPath($ArchivarEn)
    [void][IO.Directory]::CreateDirectory($ArchivarEn)
}

$state = @{}
$archived = @{}
$endpoint = $null
$client = $null
$stateChanged = $false
$errors = 0
if ($upload) {
    if (-not [uri]::TryCreate($ImportUrl, [UriKind]::Absolute, [ref]$endpoint) -or
        $endpoint.Scheme -ne 'https' -or $endpoint.UserInfo -or -not $env:ODIN_IMPORT_TOKEN) {
        throw 'Configura ODIN_IMPORT_URL con un endpoint HTTPS y ODIN_IMPORT_TOKEN con el token del servidor.'
    }
    $StatePath = [IO.Path]::GetFullPath($StatePath)
    if (Test-Path -LiteralPath $StatePath -PathType Leaf) {
        $saved = Get-Content -LiteralPath $StatePath -Raw -Encoding UTF8 | ConvertFrom-Json
        if ($saved.source -eq $root -and $saved.endpoint -eq $endpoint.AbsoluteUri) {
            foreach ($property in $saved.files.PSObject.Properties) { $state[$property.Name] = $property.Value }
        }
    }
    Add-Type -AssemblyName System.Net.Http
    $handler = [Net.Http.HttpClientHandler]::new()
    $handler.AllowAutoRedirect = $false
    $client = [Net.Http.HttpClient]::new($handler)
    $client.Timeout = [TimeSpan]::FromSeconds(60)
    $client.DefaultRequestHeaders.Authorization = [Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer', $env:ODIN_IMPORT_TOKEN)
    $client.DefaultRequestHeaders.Accept.ParseAdd('application/json')
}

try {
    do {
        $errors = 0
        foreach ($file in Get-OdinFiles) {
            $profile = $file.Directory.Name
            $key = if ($RutasLocales) { $file.FullName } else { "$profile/$($file.Name)" }
            $idle = ([DateTime]::UtcNow - $file.LastWriteTimeUtc).TotalMinutes -ge $MinutosInactividad
            $fingerprint = "$($file.Length):$($file.LastWriteTimeUtc.Ticks):$idle"
            $needsArchive = $archive -and $archived[$key] -ne $fingerprint
            $needsUpload = $upload -and $state[$key] -ne $fingerprint
            if (-not ($Listar -or $needsArchive -or $needsUpload)) { continue }
            try {
                $sessions = @(Get-OdinSessions (Read-OdinRpt $file.FullName) $file.BaseName $needsArchive)
                foreach ($session in $sessions) {
                    $final = $session.Closed -or $session.Superseded -or $idle
                    if ($needsArchive) { Save-OdinArchive $session $ArchivarEn $final }
                    $sessionKey = "$key#$($session.Id)"
                    $version = "$($session.Records.Length):$($session.Closed)"
                    if ($needsUpload -and $final -and $session.HasPlayer -and $state[$sessionKey] -ne $version) {
                        Send-OdinSession $client $endpoint $profile $session
                        $state[$sessionKey] = $version
                        $stateChanged = $true
                    }
                    if (-not $Vigilar) {
                        [pscustomobject]@{
                            Perfil = $profile
                            Rpt = $file.Name
                            Sesion = $session.Id
                            Mision = $session.Mission
                            Terreno = $session.World
                            Cerrada = $session.Closed
                        }
                    }
                }
                if ($needsArchive) { $archived[$key] = $fingerprint }
                if ($needsUpload) {
                    $state[$key] = $fingerprint
                    $stateChanged = $true
                }
            } catch {
                $errors++
                Write-Warning "No se pudo procesar $key - $($_.Exception.Message)"
            }
        }
        if ($stateChanged) {
            Save-OdinState $state $StatePath
            $stateChanged = $false
        }
        if ($Vigilar) { Start-Sleep -Seconds 20 }
    } while ($Vigilar)
} finally {
    if ($null -ne $client) { $client.Dispose() }
    if ($stateChanged) { Save-OdinState $state $StatePath }
}
if ($errors) { exit 1 }
