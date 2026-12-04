. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w10-schema.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w10-prepared.json")) { throw 'W10 preparation state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w10-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w10-prepared.json",($labResult|ConvertTo-Json -Depth 35))
[pscustomobject]@{status=$labResult.status;held_sale=$labResult.cases.held.sale;applied_sale=$labResult.cases.applied.sale;rollback_sale=$labResult.cases.rollback.sale;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
