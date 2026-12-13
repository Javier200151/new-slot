# Windows PowerShell 5.1. Runs as SYSTEM in the existing protected ODIN-Web directory.
[CmdletBinding()]
param([switch]$UnaVez)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
$store=$PSScriptRoot
$root='C:\ODIN\misiones'
$mirror=Join-Path $root 'web-revisiones'
$base='https://www.squadalpha.es/odin/api/v1/archivo'
$importUrl='https://www.squadalpha.es/odin/api/v1/importaciones/servidor'
$log=Join-Path $store 'archivo-web.log'
$utf8=New-Object System.Text.UTF8Encoding($false)
$cutoff=[datetime]::Parse([IO.File]::ReadAllText((Join-Path $store 'inicio-importacion.utc')), [Globalization.CultureInfo]::InvariantCulture,[Globalization.DateTimeStyles]::RoundtripKind).ToUniversalTime()
$config=Get-Content -LiteralPath (Join-Path $store 'recolector.json') -Raw -Encoding UTF8 | ConvertFrom-Json
if($config.Archive -ine $root -or $config.RptRoot -ine 'C:\ProgramData\SqaMissionControl\servers\operativos\server'){throw 'Instalacion ODIN no reconocida.'}
foreach($p in @($store,$root)){if(!(Test-Path -LiteralPath $p -PathType Container) -or ((Get-Item -LiteralPath $p).Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'Ruta ODIN no segura.'}}
[void][IO.Directory]::CreateDirectory($mirror)
if((Get-Item -LiteralPath $mirror).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'El espejo no puede ser un enlace.'}
Add-Type -AssemblyName System.Security
Add-Type -AssemblyName System.Net.Http
$encrypted=[IO.File]::ReadAllBytes((Join-Path $store 'import-token.dpapi'))
$secret=[Security.Cryptography.ProtectedData]::Unprotect($encrypted,$null,'LocalMachine')
$handler=[Net.Http.HttpClientHandler]::new(); $handler.AllowAutoRedirect=$false
$client=[Net.Http.HttpClient]::new($handler); $client.Timeout=[TimeSpan]::FromSeconds(300)
$client.DefaultRequestHeaders.Authorization=[Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer',[Text.Encoding]::UTF8.GetString($secret))
$client.DefaultRequestHeaders.Accept.ParseAdd('application/json')
[Array]::Clear($secret,0,$secret.Length)
$known=@{}
function Log([string]$message){
    if((Test-Path -LiteralPath $log) -and (Get-Item -LiteralPath $log).Length -gt 5MB){Move-Item -LiteralPath $log -Destination "$log.previous" -Force}
    [IO.File]::AppendAllText($log,([datetime]::UtcNow.ToString('o')+' '+$message+"`r`n"),$utf8)
}
function Read-Response($response){
    $text=$response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
    if(!$response.IsSuccessStatusCode){
        $message='HTTP '+[int]$response.StatusCode
        try{$parsed=$text|ConvertFrom-Json; if($parsed.PSObject.Properties['message']){$message+=' '+[string]$parsed.message}}catch{}
        throw $message.Substring(0,[Math]::Min(240,$message.Length))
    }
    if($text){return ($text|ConvertFrom-Json)}
}
function Api([string]$method,[string]$path,$data=$null){
    $response=$null; $body=$null
    try{
        if($method -eq 'GET'){$response=$client.GetAsync($base+$path).GetAwaiter().GetResult()}
        else{$body=[Net.Http.StringContent]::new(($data|ConvertTo-Json -Compress -Depth 5),$utf8,'application/json');$response=$client.PostAsync($base+$path,$body).GetAwaiter().GetResult()}
        Read-Response $response
    }finally{if($null -ne $response){$response.Dispose()};if($null -ne $body){$body.Dispose()}}
}
function Object-Path($item){
    if([string]$item.id -cnotmatch '^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$' -or $item.kind -notin @('revision','import')){throw 'Identidad de objeto no valida.'}
    Join-Path $mirror ($item.kind+'-'+$item.id+'.bin')
}
function Valid-Object($item,[string]$path){
    if(!(Test-Path -LiteralPath $path -PathType Leaf)){return $false}
    $file=Get-Item -LiteralPath $path
    if(($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $file.Length -ne [long]$item.bytes){return $false}
    return (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ceq [string]$item.sha256
}
function Confirm-Object($item){[void](Api POST ('/objetos/'+$item.id+'/confirmar') @{sha256=$item.sha256;bytes=[long]$item.bytes})}
function Backup-Object($item){
    $path=Object-Path $item
    if(Test-Path -LiteralPath $path -PathType Leaf){
        if(Valid-Object $item $path){Confirm-Object $item;return}
        # Never overwrite or remove a Windows copy, even if it is corrupt.
        [void](Api POST ('/objetos/'+$item.id+'/ausente') @{});throw ('Copia existente distinta: '+$item.id)
    }
    $temp=Join-Path $mirror ([guid]::NewGuid().ToString('N')+'.partial')
    $response=$null;$dest=$null;$source=$null;$cts=[Threading.CancellationTokenSource]::new([TimeSpan]::FromSeconds(300))
    try{
        $response=$client.GetAsync($base+'/objetos/'+$item.id,[Net.Http.HttpCompletionOption]::ResponseHeadersRead).GetAwaiter().GetResult()
        if(!$response.IsSuccessStatusCode){throw ('Descarga HTTP '+[int]$response.StatusCode)}
        $source=$response.Content.ReadAsStreamAsync().GetAwaiter().GetResult();$dest=[IO.File]::Open($temp,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
        $buffer=New-Object byte[] 65536; $written=0L;$clock=[Diagnostics.Stopwatch]::StartNew()
        while(($n=$source.ReadAsync($buffer,0,$buffer.Length,$cts.Token).GetAwaiter().GetResult()) -gt 0){
            $written+=$n;if($written -gt [long]$item.bytes -or $clock.Elapsed.TotalSeconds -gt 300){throw 'Descarga excede tamano o tiempo.'};$dest.Write($buffer,0,$n)
        }
        $dest.Flush($true);$dest.Dispose();$dest=$null
        if(!(Valid-Object $item $temp)){throw 'Hash de copia no coincide.'}
        [IO.File]::Move($temp,$path)
        Confirm-Object $item
        Log ('Copia verificada '+$item.id)
    }finally{if($null -ne $dest){$dest.Dispose()};if($null -ne $source){$source.Dispose()};if($null -ne $response){$response.Dispose()};if([IO.File]::Exists($temp)){[IO.File]::Delete($temp)};$cts.Dispose()}
}
function Upload-File([string]$url,[string]$path,[string]$field,$fields){
    $form=[Net.Http.MultipartFormDataContent]::new();$response=$null;$stream=$null
    try{
        foreach($key in $fields.Keys){$form.Add([Net.Http.StringContent]::new([string]$fields[$key],$utf8),[string]$key)}
        $stream=[IO.File]::Open($path,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::Read)
        $part=[Net.Http.StreamContent]::new($stream);$part.Headers.ContentType=[Net.Http.Headers.MediaTypeHeaderValue]::new('application/octet-stream')
        $form.Add($part,$field,[IO.Path]::GetFileName($path))
        $response=$client.PostAsync($url,$form).GetAwaiter().GetResult();Read-Response $response
    }finally{if($null -ne $response){$response.Dispose()};$form.Dispose();if($null -ne $stream){$stream.Dispose()}}
}
function Restore-Object($item){
    $path=Object-Path $item
    if(!(Valid-Object $item $path)){[void](Api POST ('/objetos/'+$item.id+'/ausente') @{});throw ('Copia no disponible '+$item.id)}
    [void](Upload-File ($base+'/objetos/'+$item.id+'/recuperar') $path 'file' @{})
    Log ('Restaurado '+$item.id)
}
function Describe-Archive($file){
    $fingerprint="$($file.Length):$($file.LastWriteTimeUtc.Ticks)"
    if($known.ContainsKey($file.FullName) -and $known[$file.FullName].fingerprint -eq $fingerprint){return $known[$file.FullName].data}
    $stream=[IO.File]::Open($file.FullName,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::Read)
    $gzip=$null;$reader=$null
    try{
        $gzip=[IO.Compression.GZipStream]::new($stream,[IO.Compression.CompressionMode]::Decompress,$true)
        $reader=[IO.StreamReader]::new($gzip,$utf8,$true,65536,$true)
        $title=$file.BaseName;$line=$reader.ReadLine()
        if($line -like 'Mission name: *'){$title=$line.Substring(14);$line=$reader.ReadLine()}
        for($i=0;$i -lt 128 -and $null -ne $line -and $line -notmatch '^ODIN START ';$i++){$line=$reader.ReadLine()}
        if($line -notmatch '^ODIN START (\d+(?:-\d+)*) ([A-Za-z0-9_-]+)(?:\s|$)'){return $null}
        $id=$Matches[1];$world=$Matches[2];$parts=$id.Split('-');if($parts.Length -lt 6 -or $id.Length -gt 96){return $null}
        $start=[datetime]::new([int]$parts[0],[int]$parts[1],[int]$parts[2],[int]$parts[3],[int]$parts[4],[int]$parts[5],[DateTimeKind]::Utc)
        if($parts.Length -gt 6 -and $parts[6] -match '^\d{1,3}$'){$start=$start.AddMilliseconds([int]$parts[6])}
        if($start -lt $cutoff){return $null}
        $launch=$null;if($line -match ' launch_id=([0-9a-fA-F-]{36})$'){$launch=$Matches[1].ToLowerInvariant()}
        $reader.Dispose();$reader=$null;$gzip.Dispose();$gzip=$null;$stream.Position=0
        $sha=[Security.Cryptography.SHA256]::Create();try{$hash=[BitConverter]::ToString($sha.ComputeHash($stream)).Replace('-','').ToLowerInvariant()}finally{$sha.Dispose()}
        $data=@{session_id=$id;launch_id=$launch;world=$world;title=$title.Substring(0,[Math]::Min(255,$title.Length));sha256=$hash;bytes=[long]$stream.Length}
        $known[$file.FullName]=@{fingerprint=$fingerprint;data=$data};return $data
    }finally{if($null -ne $reader){$reader.Dispose()};if($null -ne $gzip){$gzip.Dispose()};$stream.Dispose()}
}
function Report-ObjectError($item,[string]$message){
    Log ($item.id+' '+$message)
    try{[void](Api POST ('/objetos/'+$item.id+'/error') @{message=$message.Substring(0,[Math]::Min(240,$message.Length))})}catch{Log $_.Exception.Message}
}
function Service-Jobs($jobs){
    foreach($item in @($jobs.restore)){try{Restore-Object $item}catch{Report-ObjectError $item $_.Exception.Message}}
    foreach($item in @($jobs.backup)){try{Backup-Object $item}catch{Report-ObjectError $item $_.Exception.Message}}
    foreach($item in @($jobs.verify)){try{if(Valid-Object $item (Object-Path $item)){Confirm-Object $item}else{[void](Api POST ('/objetos/'+$item.id+'/ausente') @{})}}catch{Report-ObjectError $item $_.Exception.Message}}
}
function Process-InventoryBatch($batch,$files){
    if($batch.Count -eq 0){return}
    $result=Api POST '/inventario/lote' @{items=@($batch.ToArray())}
    foreach($item in @($result.items)){
        if(!$item.upload){continue}
        $data=$files[$item.session_id].data;$file=$files[$item.session_id].file
        try{
            if((Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash.ToLowerInvariant() -cne $data.sha256){throw 'Archivo modificado durante inventario.'}
            $receipt=Upload-File $importUrl $file.FullName 'rpt' @{odin_session_id=$data.session_id;profile='operativos';mission_name=$data.title}
            [void](Api POST ('/inventario/'+$data.session_id+'/recibo') @{sha256=$data.sha256;import_id=$receipt.id})
            Log ('Recibo '+$data.session_id+' '+$receipt.estado)
        }catch{
            $message=$_.Exception.Message;[void](Api POST ('/inventario/'+$data.session_id+'/recibo') @{sha256=$data.sha256;error=$message.Substring(0,[Math]::Min(240,$message.Length))});Log ('Error importacion '+$data.session_id+' '+$message)
        }
        Service-Jobs (Api GET '/trabajos')
    }
}
function Reconcile{
    $seen=@{};$complete=$true;$scan=[guid]::NewGuid().ToString('D');$batch=[Collections.Generic.List[object]]::new()
    foreach($file in @(Get-ChildItem -LiteralPath $root -File -Filter '*.rpt.gz' | Where-Object{!($_.Attributes -band [IO.FileAttributes]::ReparsePoint)} | Sort-Object LastWriteTimeUtc -Descending)){
        try{
            $data=Describe-Archive $file;if($null -eq $data){continue};if($seen.ContainsKey($data.session_id)){continue}
            $data['scan_id']=$scan;$seen[$data.session_id]=@{data=$data;file=$file};$batch.Add($data)
            if($batch.Count -ge 25){Process-InventoryBatch $batch $seen;$batch.Clear();Service-Jobs (Api GET '/trabajos')}
        }catch{$complete=$false;Log ('Error inventario '+$file.Name+' '+$_.Exception.Message);$batch.Clear()}
    }
    if($batch.Count){Process-InventoryBatch $batch $seen}
    if($complete){[void](Api POST '/sincronizado' @{scan_id=$scan});Log ('Inventario completo '+$seen.Count)}
}
$next=[datetime]::MinValue
try{
    do{
        try{
            $jobs=Api GET '/trabajos'
            Service-Jobs $jobs
            if([datetime]::UtcNow -ge $next -or $jobs.sync_now){$next=[datetime]::UtcNow.AddMinutes([Math]::Max(1,[int]$jobs.sync_minutes));Reconcile}
        }catch{Log ('Error sincronizacion '+$_.Exception.Message)}
        if(!$UnaVez){Start-Sleep -Seconds 5}
    }while(!$UnaVez)
}finally{$client.Dispose();$handler.Dispose()}
