. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
$external="$LabRoot\evidence\w13-r2-concurrency.json"
if(Test-Path -LiteralPath $external){throw 'R2 race replay rejected'}
$result=Invoke-LabPhp "$PSScriptRoot\w13-r2-race.php" @{runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';os=$os}
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
[IO.File]::Copy($external,(Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w13-r2\concurrency.json'),$false)
[pscustomobject]@{status=$result.status;stage=$result.stage;reason=$result.reason;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;connections=$result.connections;fixture=$result.fixture;historical_unchanged=$result.historical_unchanged}|ConvertTo-Json -Depth 5
if($result.status -ne 'passed'){throw 'R2 race stopped; preserve evidence'}
