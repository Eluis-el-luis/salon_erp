. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if ((Test-Path -LiteralPath "$LabRoot\evidence\w05-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\run\LAB-W05-0001")) { throw 'W05 preparation replay refused' }
[void][IO.Directory]::CreateDirectory("$LabRoot\run\LAB-W05-0001")
$labResult=Invoke-LabPhp "$PSScriptRoot\w05-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w05-prepared.json",($labResult|ConvertTo-Json -Depth 22))
[pscustomobject]@{status=$labResult.status;cases=$labResult.cases;account_fixtures=$labResult.account_fixtures;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 6
