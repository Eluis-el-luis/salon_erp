. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if ((Test-Path -LiteralPath "$LabRoot\evidence\w04-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\run\LAB-W04-0001")) { throw 'W04 preparation replay refused' }
[void][IO.Directory]::CreateDirectory("$LabRoot\run\LAB-W04-0001")
$labResult=Invoke-LabPhp "$PSScriptRoot\w04-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w04-prepared.json",($labResult|ConvertTo-Json -Depth 22))
[pscustomobject]@{status=$labResult.status;merma_first_item=$labResult.merma_first_item;merma_first_purchase=$labResult.merma_first_purchase;purchase_first_item=$labResult.purchase_first_item;purchase_first_purchase=$labResult.purchase_first_purchase;expectations=$labResult.expectations;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 7
