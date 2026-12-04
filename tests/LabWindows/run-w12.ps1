param([Parameter(Mandatory=$true)][ValidateSet('preflight','prepare','verify')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$labOs = Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
$labResult = Invoke-LabPhp "$PSScriptRoot\w12.php" @{phase=$Phase;runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
if ($labResult.status -notin @('passed','prepared')) { throw 'W12 phase did not pass' }
$labResult | Add-Member -NotePropertyName os -NotePropertyValue $labOs
$labEvidenceName = if ($Phase -eq 'verify') { 'w12-result.json' } else { "w12-$Phase.json" }
if (Test-Path -LiteralPath "$LabRoot\evidence\$labEvidenceName") { throw 'Evidence overwrite rejected' }
[IO.File]::WriteAllText("$LabRoot\evidence\$labEvidenceName", ($labResult | ConvertTo-Json -Depth 70))
$labLocal = Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w12'
if (Test-Path -LiteralPath $labLocal) {
    if ((Get-Item -LiteralPath $labLocal).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Redirected evidence path rejected' }
} else { [void](New-Item -ItemType Directory -Path $labLocal) }
$labLocalName = if ($Phase -eq 'verify') { 'result.json' } elseif ($Phase -eq 'prepare') { 'prepared.json' } else { 'preflight.json' }
$labLocalFile = Join-Path $labLocal $labLocalName
if (Test-Path -LiteralPath $labLocalFile) { throw 'Local evidence overwrite rejected' }
[IO.File]::Copy("$LabRoot\evidence\$labEvidenceName", $labLocalFile, $false)
[pscustomobject]@{phase=$Phase;status=$labResult.status;uuid=$labOs.uuid;assertions_passed=$labResult.assertions_passed;assertions_failed=$labResult.assertions_failed;connections=$labResult.connections;tables=$labResult.table_count;historical_unchanged=$labResult.historical_unchanged;PIN_cleared=$labResult.ephemeral_PIN_cleared}|ConvertTo-Json -Depth 5
