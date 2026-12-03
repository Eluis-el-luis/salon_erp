param([switch]$ReusePendingSecrets)
# Resume only the post-initialization account phase; never initialize existing data.
. "$PSScriptRoot\common.ps1"
$labOsEvidence = Assert-LabServer
if (Test-Path -LiteralPath "$LabRoot\evidence\provision.json") { throw 'Account phase already completed' }
if (@(Get-ChildItem -LiteralPath "$LabRoot\secrets" -File).Count -and -not $ReusePendingSecrets) { throw 'Account phase already attempted; refuse to overwrite credentials' }
$labLog = Read-LabBootstrapLog
if ($labLog -notmatch 'A temporary password is generated for root@localhost: ([^\r\n]+)') { throw 'Missing temporary credential; no connection attempted' }
$labTemporary = $Matches[1].Trim()
$labSecrets = @{}
foreach ($labSecretName in @('admin','provision','runtime','observer')) {
    if ($ReusePendingSecrets) { $labSecrets[$labSecretName] = Read-LabSecret $labSecretName }
    else { $labSecrets[$labSecretName] = New-LabSecret; Save-LabSecret $labSecretName $labSecrets[$labSecretName] }
}
$labSecrets['temporary'] = $labTemporary
if (Test-Path -LiteralPath "$LabRoot\run\admin-rotated.marker") { $labSecrets['resume_rotated_admin'] = $true }
$labSqlEvidence = Invoke-LabPhp "$PSScriptRoot\provision.php" $labSecrets
Redact-LabBootstrapLog
$labTemporary = $null; $labSecrets.Clear(); $labLog = $null
$labEvidence = [ordered]@{ os=$labOsEvidence; sql=$labSqlEvidence; initial_password_redacted=$true }
[IO.File]::WriteAllText("$LabRoot\evidence\provision.json", ($labEvidence | ConvertTo-Json -Depth 10))
$labEvidence | ConvertTo-Json -Depth 10
