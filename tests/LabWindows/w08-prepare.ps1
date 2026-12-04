. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w08-schema.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w08-prepared.json")) { throw 'W08 preparation state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w08-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w08-prepared.json",($labResult|ConvertTo-Json -Depth 35))
[pscustomobject]@{status=$labResult.status;fixtures=$labResult.fixtures;quotas=$labResult.quotas;paid_fixture_run=$labResult.paid_fixture_run;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 8
