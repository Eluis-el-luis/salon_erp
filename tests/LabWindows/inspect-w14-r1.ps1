. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
$external="$LabRoot\evidence\w14-r1-inspection.json"
if(Test-Path -LiteralPath $external){throw 'R1 inspection evidence already exists'}
$result=Invoke-LabPhp "$PSScriptRoot\w14-r1-inspect.php" @{runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision';os=$os}
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
[IO.File]::Copy($external,(Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w14-r1\inspection.json'),$false)
[pscustomobject]@{status=$result.status;reason=$result.reason;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;preservation=$result.preservation;connections=$result.connections;installed_counts=$result.installed_F1c_counts;remaining=@($result.remaining_original_positions).Count;W11=$result.W11;F1c_capability_enabled=$result.F1c_capability_enabled}|ConvertTo-Json -Depth 5
if($result.status -ne 'passed'){throw 'R1 read-only inspection failed'}
