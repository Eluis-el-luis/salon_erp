. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w06-preflight.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w06-schema.json")) { throw 'W06 DDL state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w06-schema.php" @{provision=(Read-LabSecret 'provision');admin=(Read-LabSecret 'admin')}
[IO.File]::WriteAllText("$LabRoot\evidence\w06-schema.json",($labResult|ConvertTo-Json -Depth 15))
[pscustomobject]@{status=$labResult.status;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;temporary_grant_revoked=$labResult.temporary_grant_revoked;ddl_sha256=$labResult.ddl_sha256}|ConvertTo-Json
