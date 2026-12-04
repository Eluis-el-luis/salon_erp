param([Parameter(Mandatory=$true)][ValidateSet('ready','install','verify')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'){throw 'R1B pinned UUID required'}
$external="$LabRoot\evidence\w13-r1b-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'R1B evidence exists; no replay'}
if($Phase -eq 'install' -and (Test-Path -LiteralPath "$LabRoot\evidence\w13-r1b-progress.json")){throw 'R1B DDL attempt already recorded'}
$payload=@{phase=$Phase;os=$labOs;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision'}
if($Phase -ne 'verify'){$payload.admin=Read-LabSecret 'admin'}
$result=Invoke-LabPhp "$PSScriptRoot\w13-r1b.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w13-r1b'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'Redirected R1B evidence directory'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
$ddlCount=if($null -eq $result.completed){0}else{@($result.completed).Count}
[pscustomobject]@{phase=$Phase;status=$result.status;stage=$result.stage;reason=$result.reason;SQLSTATE=$result.SQLSTATE;driver_code=$result.driver_code;driver_message=$result.driver_message;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;DDL_completed=$ddlCount;connections=$result.connections;temporary_grants_revoked=$result.temporary_grants_revoked;historical_unchanged=$result.historical_unchanged;schema_complete=$result.schema_complete;grant_probe=$result.grant_probe;selftest=$result.selftest;capability_enabled=$result.capability_enabled}|ConvertTo-Json -Depth 5
if($result.status -notin @('passed','installed')){throw 'R1B stopped; preserve evidence; no DDL retries'}
