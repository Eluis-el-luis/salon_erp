# One-time LAB-W01 correction after error 1130, before any SQL succeeded.
# No password bypass; retain datadir/UUID, revise only new lab configuration.
. "$PSScriptRoot\common.ps1"
$labVerified = Assert-LabServer
if (Test-Path -LiteralPath "$LabRoot\evidence\provision.json") { throw 'Provisioned server: correction refused' }
$labOldConfig = [IO.File]::ReadAllText("$LabRoot\my.ini")
$labNewConfig = [IO.File]::ReadAllText("$PSScriptRoot\my.ini.template")
if (-not $labOldConfig.Contains('skip-name-resolve=ON') -or -not $labNewConfig.Contains('skip-name-resolve=OFF')) { throw 'Unexpected configuration revision' }
# Stop only the already verified Windows monitor and its already verified child.
Stop-Process -Id $labVerified.launcher_pid -Force
if ($labVerified.pid -ne $labVerified.launcher_pid) { Stop-Process -Id $labVerified.pid -Force }
Wait-Process -Id $labVerified.pid -ErrorAction SilentlyContinue
if (@(Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 3317 }).Count) { throw 'Listener remained after lab process stop' }
Copy-Item -LiteralPath "$PSScriptRoot\my.ini.template" -Destination "$LabRoot\my.ini"
$labIdentity = [IO.File]::ReadAllText("$LabRoot\identity.json") | ConvertFrom-Json
$labIdentity | Add-Member -NotePropertyName previous_config_sha256 -NotePropertyValue $labIdentity.config_sha256
$labIdentity.config_sha256 = (Get-FileHash -LiteralPath "$LabRoot\my.ini" -Algorithm SHA256).Hash
[IO.File]::WriteAllText("$LabRoot\identity.json", ($labIdentity | ConvertTo-Json))
$labServer = Start-Process -FilePath $LabMysql -ArgumentList '--defaults-file=E:/salon-lab-w01/my.ini' -WindowStyle Hidden -PassThru -RedirectStandardOutput "$LabRoot\logs\restart.stdout" -RedirectStandardError "$LabRoot\logs\restart.stderr"
[IO.File]::WriteAllText("$LabRoot\run\launched.pid", [string]$labServer.Id)
$labReady=$false
for ($labAttempt=0; $labAttempt -lt 80; $labAttempt++) {
    if ($labServer.HasExited) { throw 'Lab restart failed; private logs retained' }
    if (@(Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 3317 }).Count) { $labReady=$true; break }
    Start-Sleep -Milliseconds 250
}
if (-not $labReady) { throw 'Lab restart timeout' }
Assert-LabServer | ConvertTo-Json
