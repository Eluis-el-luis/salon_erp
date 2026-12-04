param([Parameter(Mandatory=$true)][ValidateSet('preflight','principal','negatives','rollback')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
if($os.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'){throw 'R2 UUID rejected'}
$external="$LabRoot\evidence\w13-r2-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'R2 evidence exists; no replay'}
$payload=@{phase=$Phase;os=$os;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer'}
$result=Invoke-LabPhp "$PSScriptRoot\w13-r2.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w13-r2'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'R2 redirected evidence directory'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
[pscustomobject]@{phase=$Phase;status=$result.status;stage=$result.stage;reason=$result.reason;type=$result.type;SQLSTATE=$result.SQLSTATE;driver_code=$result.driver_code;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;historical_unchanged=$result.historical_unchanged;connections=$result.connections;documents=$result.documents;capability_calls=$result.capability_calls}|ConvertTo-Json -Depth 5
if($result.status -ne 'passed'){throw 'R2 stopped; preserve SQL state and do not execute later stages'}
