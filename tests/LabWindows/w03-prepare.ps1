. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\w03-prepared.json") { throw 'W03 preparation already completed' }
if (Test-Path -LiteralPath "$LabRoot\run\LAB-W03-0001") { throw 'W03 run directory already exists' }
[void][IO.Directory]::CreateDirectory("$LabRoot\run\LAB-W03-0001")
$labResult=Invoke-LabPhp "$PSScriptRoot\w03-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w03-prepared.json",($labResult|ConvertTo-Json -Depth 20))
[pscustomobject]@{status=$labResult.status;run=$labResult.run;merma_item=$labResult.merma_item;income_item=$labResult.income_item;initial_purchase=$labResult.initial_purchase;approval_a=$labResult.approval_a;approval_b=$labResult.approval_b;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
