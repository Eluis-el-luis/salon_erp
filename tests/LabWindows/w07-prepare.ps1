. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w07-schema.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w07-prepared.json")) { throw 'W07 preparation state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w07-prepare.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
[IO.File]::WriteAllText("$LabRoot\evidence\w07-prepared.json",($labResult|ConvertTo-Json -Depth 25))
[pscustomobject]@{status=$labResult.status;fixtures=$labResult.fixtures;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json -Depth 6
