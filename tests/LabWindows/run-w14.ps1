param([Parameter(Mandatory=$true)][ValidateSet('preflight','install','verify')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
if($os.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'){throw 'W14 UUID rejected'}
$external="$LabRoot\evidence\w14-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'W14 evidence exists; no replay'}
if($Phase -eq 'install' -and (Test-Path -LiteralPath "$LabRoot\evidence\w14-progress.json")){throw 'W14 DDL was attempted; preserve partial state'}
$payload=@{phase=$Phase;os=$os;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision'}
if($Phase -eq 'install'){$payload.admin=Read-LabSecret 'admin'}
$result=Invoke-LabPhp "$PSScriptRoot\w14.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w14'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'Redirected W14 evidence path'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
$count=if($null -eq $result.completed){0}else{@($result.completed).Count}
[pscustomobject]@{phase=$Phase;status=$result.status;stage=$result.stage;reason=$result.reason;SQLSTATE=$result.SQLSTATE;driver_code=$result.driver_code;driver_message=$result.driver_message;DDL_completed=$count;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;schema_complete=$result.schema_complete;preservation=$result.preservation;connections=$result.connections;F1c_capability_enabled=$result.F1c_capability_enabled}|ConvertTo-Json -Depth 5
if($result.status -notin @('passed','installed')){throw 'W14 stopped; no retries or business after partial DDL'}
