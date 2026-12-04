param([Parameter(Mandatory=$true)][ValidateSet('preflight','schema','inspection')][string]$Phase,[ValidateRange(1,2)][int]$Attempt=1)
. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'Pinned W01 UUID required' }
if($Phase -eq 'schema' -and (Test-Path -LiteralPath "$LabRoot\evidence\w13-ddl-progress.json")){throw 'Partial DDL preserved; automatic resumption prohibited'}
$payload=@{phase=$Phase;os=$labOs;attempt=$Attempt}
if($Phase -eq 'schema') { $payload.provision=Read-LabSecret 'provision'; $payload.admin=Read-LabSecret 'admin' }
else { $payload.runtime=Read-LabSecret 'runtime'; $payload.observer=Read-LabSecret 'observer' }
if($Phase -eq 'inspection'){$payload.provision=Read-LabSecret 'provision'}
$script=if($Phase -eq 'inspection'){"$PSScriptRoot\w13-inspect.php"}else{"$PSScriptRoot\w13-install.php"}
$result=Invoke-LabPhp $script $payload
$result|Add-Member -NotePropertyName os -NotePropertyValue $labOs
$suffix=if($Attempt -eq 1){$Phase}else{"$Phase-attempt$Attempt"}
$external="$LabRoot\evidence\w13-$suffix.json"
if(Test-Path -LiteralPath $external){throw 'W13 evidence already exists'}
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 80))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w13'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'Redirected evidence path'}
[IO.File]::Copy($external,(Join-Path $local "$suffix.json"),$false)
$ddlCount=if($null -ne $result.statements){@($result.statements).Count}elseif($null -ne $result.completed_statements){@($result.completed_statements).Count}else{0}
[pscustomobject]@{phase=$Phase;status=$result.status;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;historical_unchanged=$result.historical_unchanged;DDL_statements=$ddlCount;connections=$result.connections;outcome=$result.outcome}|ConvertTo-Json -Depth 5
if($result.status -notin @('passed','installed','prepared')){throw 'W13 phase stopped; preserve evidence'}
