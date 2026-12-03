. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b' -or -not (Test-Path -LiteralPath "$LabRoot\evidence\w05-preflight.json")) { throw 'W05 preflight required' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w05-schema.php" @{provision=(Read-LabSecret 'provision')}
[IO.File]::WriteAllText("$LabRoot\evidence\w05-schema.json",($labResult|ConvertTo-Json -Depth 12))
[pscustomobject]@{status=$labResult.status;tables=$labResult.tables.Count;foreign_keys=$labResult.foreign_keys;historical_unchanged=$labResult.historical_unchanged;ddl_sha256=$labResult.ddl_sha256}|ConvertTo-Json
