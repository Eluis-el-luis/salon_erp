param([Parameter(Mandatory=$true)][ValidateSet('preflight','grants','validation','install','verify')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
if($os.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'){throw 'R1B UUID rejected'}
$os | Add-Member -NotePropertyName binary_sha256 -NotePropertyValue (Get-FileHash -LiteralPath $LabMysql -Algorithm SHA256).Hash
$os | Add-Member -NotePropertyName executable -NotePropertyValue $LabMysql
$os | Add-Member -NotePropertyName configuration -NotePropertyValue "$LabRoot\my.ini"
$external="$LabRoot\evidence\w14-r1b-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'R1B phase exists; no overwrite/replay'}
if($Phase -eq 'install' -and (Test-Path -LiteralPath "$LabRoot\evidence\w14-r1b-progress.json")){throw 'R1B progress exists; do not repeat DDL'}
$payload=@{phase=$Phase;os=$os;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision'}
if($Phase -in @('grants','validation','install')){$payload.admin=Read-LabSecret 'admin'}
$result=Invoke-LabPhp "$PSScriptRoot\w14-r1b.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w14-r1b'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'R1B evidence directory redirected'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
[pscustomobject]@{phase=$Phase;status=$result.status;stage=$result.stage;reason=$result.reason;SQLSTATE=$result.SQLSTATE;driver_code=$result.driver_code;driver_message=$result.driver_message;DDL_completed=@($result.completed).Count;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;schema_complete=$result.schema_complete;constraint_counts=$result.constraint_counts;preservation=$result.preservation;connections=$result.connections;F1c_capability_enabled=$result.F1c_capability_enabled}|ConvertTo-Json -Depth 6
if($result.status -notin @('passed','installed')){throw 'R1B stopped; preserve state; no automatic retry'}
