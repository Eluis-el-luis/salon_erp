. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w02-schema.php" @{provision=(Read-LabSecret 'provision')}
[IO.File]::WriteAllText("$LabRoot\evidence\w02-schema.json",($labResult|ConvertTo-Json -Depth 12))
[pscustomobject]@{status=$labResult.status; tables=$labResult.tables.Count; foreign_keys=$labResult.foreign_keys.Count; original_rows_unchanged=$labResult.original_rows_unchanged; ddl_sha256=$labResult.ddl_sha256}|ConvertTo-Json
