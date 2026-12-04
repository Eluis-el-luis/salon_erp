. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w07-preflight.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w07-schema.json")) { throw 'W07 DDL state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w07-schema.php" @{provision=(Read-LabSecret 'provision')}
[IO.File]::WriteAllText("$LabRoot\evidence\w07-schema.json",($labResult|ConvertTo-Json -Depth 15))
[pscustomobject]@{status=$labResult.status;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;grants_changed=$labResult.grants_changed;ddl_sha256=$labResult.ddl_sha256}|ConvertTo-Json
