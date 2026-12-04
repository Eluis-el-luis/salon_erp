. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w11-preflight.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w11-prepared.json")) { throw 'W11 preparation state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w11-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w11-prepared.json",($labResult|ConvertTo-Json -Depth 40))
[pscustomobject]@{status=$labResult.status;item=$labResult.item;sale=$labResult.sale;initial_invoice=$labResult.initial_invoice;later_invoice=$labResult.later_invoice;stock=$labResult.before_item.existencia_actual;average=$labResult.before_item.costo_promedio;GL_before_cents=$labResult.attributed_inventory_GL_before_cents;historical_unchanged=$labResult.historical_unchanged;expectations_sha256=$labResult.expectations_sha256}|ConvertTo-Json
