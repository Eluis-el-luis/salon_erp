. "$PSScriptRoot\common.ps1"
$labOs = Assert-LabServer
$labResult = Invoke-LabPhp "$PSScriptRoot\schema.php" @{ provision=(Read-LabSecret 'provision') }
[IO.File]::WriteAllText("$LabRoot\evidence\schema.json", ($labResult | ConvertTo-Json -Depth 12))
$labResult | ConvertTo-Json -Depth 12
