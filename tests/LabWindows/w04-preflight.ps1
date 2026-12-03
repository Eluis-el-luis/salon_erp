. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\w04-preflight.json") { throw 'W04 preflight already recorded' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w04-preflight.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
$labResult|Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\w04-preflight.json",($labResult|ConvertTo-Json -Depth 12))
[pscustomobject]@{status=$labResult.status;uuid=$labOs.uuid;pid=$labOs.pid;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;w01_w02_w03_unchanged=$labResult.w03_full_snapshot_unchanged;row_lock_status=$labResult.row_lock_status;metadata_access=$labResult.runtime_metadata_access}|ConvertTo-Json -Depth 6
