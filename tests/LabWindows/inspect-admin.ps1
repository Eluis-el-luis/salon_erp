. "$PSScriptRoot\common.ps1"
$labVerified = Assert-LabServer
$labInspection = Invoke-LabPhp "$PSScriptRoot\inspect-admin.php" @{ admin=(Read-LabSecret 'admin') }
if ($labInspection.status -ne 'inspected') { throw 'Inspection did not complete' }
[IO.File]::WriteAllText("$LabRoot\evidence\admin-inspection.json", ($labInspection | ConvertTo-Json -Depth 8))
# The previous attempt stopped after ALTER USER; a successful private login with
# the saved new secret confirms rotation without resetting or exposing it.
[IO.File]::WriteAllText("$LabRoot\run\admin-rotated.marker", 'Root credential rotation confirmed by private authenticated inspection.')
$labInspection | ConvertTo-Json -Depth 8
