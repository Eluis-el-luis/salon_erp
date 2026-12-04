. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w08-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\LAB-W08-0001.json")) { throw 'W08 run state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w08-integration.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W08-0001.json",($labResult|ConvertTo-Json -Depth 55))
[pscustomobject]@{status=$labResult.status;assertions=$labResult.assertions;failed=$labResult.failed_assertions;connections=$labResult.connections;transaction_level=$labResult.transaction_level;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 5
