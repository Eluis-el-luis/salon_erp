. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w09-preflight.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w09-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\run\LAB-W09-0001")) { throw 'W09 preparation state rejected' }
[void][IO.Directory]::CreateDirectory("$LabRoot\run\LAB-W09-0001")
$labResult=Invoke-LabPhp "$PSScriptRoot\w09-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w09-prepared.json",($labResult|ConvertTo-Json -Depth 35))
[pscustomobject]@{status=$labResult.status;actors=$labResult.actors;insufficient_item=$labResult.cases.insufficient.item;sufficient_item=$labResult.cases.sufficient.item;historical_unchanged=$labResult.historical_unchanged;DDL_executed=$labResult.DDL_executed}|ConvertTo-Json -Depth 6
