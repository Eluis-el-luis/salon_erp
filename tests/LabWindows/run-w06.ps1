. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w06-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\LAB-W06-0001.json")) { throw 'W06 run state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w06-integration.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W06-0001.json",($labResult|ConvertTo-Json -Depth 50))
[pscustomobject]@{status=$labResult.status;assertions=$labResult.assertions;failed=$labResult.failed_assertions;connections=$labResult.connections;transaction_level=$labResult.transaction_level;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 5
