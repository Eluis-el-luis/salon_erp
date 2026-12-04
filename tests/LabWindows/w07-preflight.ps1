. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\w07-preflight.json") { throw 'W07 preflight already recorded' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w07-preflight.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
$labResult|Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\w07-preflight.json",($labResult|ConvertTo-Json -Depth 20))
[pscustomobject]@{status=$labResult.status;uuid=$labOs.uuid;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;historical_unchanged=$labResult.w01_w06_unchanged}|ConvertTo-Json
