param([Parameter(Mandatory=$true)][ValidateSet('preflight','install','verify','inspect')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'){throw 'R1 pinned UUID required'}
$external="$LabRoot\evidence\w13-r1-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'R1 evidence already exists; no replay'}
if($Phase -eq 'install' -and (Test-Path -LiteralPath "$LabRoot\evidence\w13-r1-progress.json")){throw 'R1 installation already attempted; preserve progress'}
$payload=@{phase=$Phase;os=$labOs;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision'}
if($Phase -eq 'install'){$payload.admin=Read-LabSecret 'admin'}
$result=Invoke-LabPhp "$PSScriptRoot\w13-r1.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w13-r1'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'Redirected R1 evidence directory'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
$ddlCount=if($null -eq $result.completed){0}else{@($result.completed).Count}
[pscustomobject]@{phase=$Phase;status=$result.status;stage=$result.stage;reason=$result.reason;SQLSTATE=$result.SQLSTATE;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;DDL_completed=$ddlCount;connections=$result.connections;temporary_grants_revoked=$result.temporary_grants_revoked;historical_unchanged=$result.historical_unchanged;capability_enabled=$result.capability_enabled}|ConvertTo-Json -Depth 5
if($result.status -notin @('passed','installed')){throw 'R1 stopped; preserve evidence; do not retry DDL'}
