. "$PSScriptRoot\common.ps1"
$labOs = Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'LAB-W01 UUID rejected' }
$labResult = Invoke-LabPhp "$PSScriptRoot\preflight-w02.php" @{ runtime=(Read-LabSecret 'runtime'); observer=(Read-LabSecret 'observer'); provision=(Read-LabSecret 'provision') }
if (Test-Path -LiteralPath "$LabRoot\evidence\w02-preflight.json") { throw 'W02 preflight evidence already exists' }
$labResult | Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\w02-preflight.json", ($labResult | ConvertTo-Json -Depth 14))
[pscustomobject]@{ status=$labResult.status; uuid=$labOs.uuid; pid=$labOs.pid; tables=$labResult.tables.Count; h01_unchanged=$labResult.original_h01_unchanged; single_connection=$labResult.one_laravel_connection; snapshot_sha256=$labResult.snapshot_sha256 } | ConvertTo-Json
