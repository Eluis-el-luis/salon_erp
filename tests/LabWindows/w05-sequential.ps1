. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\w05-sequential.json") { throw 'W05 sequential scenarios already completed' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w05-sequential.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w05-sequential.json",($labResult|ConvertTo-Json -Depth 26))
[pscustomobject]@{status=$labResult.status;assertions=$labResult.assertions;ordinary_balance=$labResult.ordinary.debt.saldo_pendiente;repeated_balance=$labResult.repeated_request_characterization.debt.saldo_pendiente;idempotency_supported=$labResult.idempotency_supported;rollback_reached=$labResult.rollback_checkpoint.reached;observer_unchanged=$labResult.rollback_checkpoint.observer_unchanged;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
