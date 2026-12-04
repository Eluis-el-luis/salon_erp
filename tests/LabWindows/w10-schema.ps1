. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w10-preflight.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\w10-schema.json")) { throw 'W10 DDL state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w10-schema.php" @{provision=(Read-LabSecret 'provision');admin=(Read-LabSecret 'admin')}
[IO.File]::WriteAllText("$LabRoot\evidence\w10-schema.json",($labResult|ConvertTo-Json -Depth 15))
[pscustomobject]@{status=$labResult.status;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;temporary_grant_revoked=$labResult.temporary_grant_revoked;ddl_sha256=$labResult.ddl_sha256}|ConvertTo-Json
