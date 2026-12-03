. "$PSScriptRoot\common.ps1"
$labOs = Assert-LabServer
$labResult = Invoke-LabPhp "$PSScriptRoot\h01.php" @{ runtime=(Read-LabSecret 'runtime'); observer=(Read-LabSecret 'observer') }
$labResult | Add-Member -NotePropertyName os -NotePropertyValue $labOs
$labEvidencePath = "$LabRoot\evidence\$($labResult.run).json"
if (Test-Path -LiteralPath $labEvidencePath) { throw 'Evidence file already exists; overwrite refused' }
[IO.File]::WriteAllText($labEvidencePath, ($labResult | ConvertTo-Json -Depth 14))
$labResult | ConvertTo-Json -Depth 14
