# Read-only verification. No SQL and no secret decryption.
. "$PSScriptRoot\common.ps1"
$labVerified = Assert-LabServer
$labAllowedSids = @([Security.Principal.WindowsIdentity]::GetCurrent().User.Value, 'S-1-5-18')
$labAcl = Get-Acl -LiteralPath $LabRoot
$labRules = @($labAcl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]))
if (-not $labAcl.AreAccessRulesProtected -or $labRules.Count -ne 2 -or @($labRules | Where-Object { $_.IdentityReference.Value -notin $labAllowedSids }).Count) { throw 'Private root ACL rejected' }
$labSecretEvidence = @()
foreach ($labName in @('admin','provision','runtime','observer')) {
    $labPath = "$LabRoot\secrets\$labName.dpapi"
    $labSecretAcl = Get-Acl -LiteralPath $labPath
    $labSecretRules = @($labSecretAcl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]))
    if (@($labSecretRules | Where-Object { $_.IdentityReference.Value -notin $labAllowedSids }).Count -or -not [IO.File]::ReadAllText($labPath).StartsWith('01000000d08c9ddf')) { throw 'Secret ACL or DPAPI format rejected' }
    $labSecretEvidence += [pscustomobject]@{ name=$labName; dpapi=$true; private_acl=$true }
}
$labLog = Read-LabBootstrapLog
if ($labLog -notmatch 'A temporary password is generated for root@localhost: X+(\r?\n|$)') { throw 'Temporary password was not redacted' }
$labLog = $null
$labResult = [ordered]@{ status='verified'; checked_utc=[DateTime]::UtcNow.ToString('o'); os=$labVerified; private_root_acl=$true; secrets=$labSecretEvidence; initial_password_redacted=$true; ddl_sha256=(Get-FileHash -LiteralPath "$PSScriptRoot\schema.sql" -Algorithm SHA256).Hash }
[IO.File]::WriteAllText("$LabRoot\evidence\artifact-verification.json", ($labResult | ConvertTo-Json -Depth 8))
$labResult | ConvertTo-Json -Depth 8
