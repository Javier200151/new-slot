#Requires -RunAsAdministrator
[CmdletBinding()]
param([switch]$Aplicar)
$ErrorActionPreference='Stop'
$key='HKLM:\SYSTEM\CurrentControlSet\Services\SqaMissionControl'
$store='C:\ProgramData\ODIN-Web'
$reg=Get-Item -LiteralPath $key
try{if($reg.GetValueKind('Environment') -ne [Microsoft.Win32.RegistryValueKind]::MultiString){throw 'Environment no es MultiString.'};$old=[string[]]$reg.GetValue('Environment')}finally{$reg.Dispose()}
if(@($old|Where-Object{$_ -ceq 'ODIN_LAUNCH_URL=https://www.squadalpha.es/odin/api/v1/lanzamientos/resolver'}).Count -ne 1 -or @($old|Where-Object{$_ -match '^ODIN_LAUNCH_TOKEN=[a-fA-F0-9]{64}$'}).Count -ne 1){throw 'Configuracion ODIN no reconocida.'}
$current=@($old|Where-Object{$_ -match '^ODIN_LAUNCH_ON_ERROR='})
Write-Output ('Politica actual: '+($current -join ', '))
if(!$Aplicar){return}
if(Get-Process -Name 'arma3server*' -ErrorAction SilentlyContinue){throw 'Deten todos los procesos Arma antes de aplicar.'}
$acl=Get-Acl -LiteralPath $store
if(!$acl.AreAccessRulesProtected -or @($acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])|Where-Object{$_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @('S-1-5-18','S-1-5-32-544')}).Count){throw 'Carpeta privada no segura.'}
# Only this non-secret setting changes; keep backup of old setting, not token.
[IO.File]::WriteAllLines((Join-Path $store ('politica-anterior-'+[guid]::NewGuid().ToString('N')+'.txt')),[string[]]$current)
$new=@($old|Where-Object{$_ -notmatch '^ODIN_LAUNCH_ON_ERROR='})+@('ODIN_LAUNCH_ON_ERROR=skip')
Set-ItemProperty -LiteralPath $key -Name Environment -Value ([string[]]$new)
Write-Output 'Politica configurada en skip. Reinicia SqaMissionControl manualmente con todos los servidores detenidos.'
