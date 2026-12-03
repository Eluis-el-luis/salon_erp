. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w06-schema.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w06-prepared.json")) { throw 'W06 preparation state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w06-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w06-prepared.json",($labResult|ConvertTo-Json -Depth 25))
[pscustomobject]@{status=$labResult.status;item=$labResult.item;invoice=$labResult.invoice;ap=$labResult.ap;stock=$labResult.stock_after_purchase.existencia_actual;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
