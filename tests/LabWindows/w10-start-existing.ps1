# Only the reviewed manual startup segment of W01. No initialization/accounts.
. "$PSScriptRoot\common.ps1"
Assert-LabPaths
$labIdentity=[IO.File]::ReadAllText("$LabRoot\identity.json")|ConvertFrom-Json
if ($labIdentity.host -ne '127.0.0.1' -or $labIdentity.port -ne 3317 -or $labIdentity.schema -ne 'salon_lab_core' -or $labIdentity.datadir -ne 'E:/salon-lab-w01/data/' -or $labIdentity.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'Existing manifest rejected' }
if ((Get-FileHash -LiteralPath "$LabRoot\my.ini" -Algorithm SHA256).Hash -ne '999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E') { throw 'Existing configuration rejected' }
if ([IO.File]::ReadAllText("$LabRoot\data\auto.cnf") -notmatch '(?m)^server-uuid=9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b\s*$') { throw 'Existing datadir UUID rejected' }
if (@(Get-NetTCPConnection -State Listen | Where-Object LocalPort -eq 3317).Count) { throw 'Port occupied; startup refused' }
if (@(Get-CimInstance Win32_Process -Filter "Name='mysqld.exe'" | Where-Object { $_.CommandLine -like '*salon-lab-w01*' }).Count) { throw 'Lab process exists; startup refused' }
if (@(Get-CimInstance Win32_Service | Where-Object { $_.PathName -like '*salon-lab-w01*' }).Count) { throw 'Unexpected laboratory service' }
if (Test-Path -LiteralPath "$LabRoot\evidence\w10-start.json") { throw 'W10 startup already recorded' }
$labOldPids=@([IO.File]::ReadAllText("$LabRoot\run\launched.pid").Trim(),[IO.File]::ReadAllText("$LabRoot\run\mysqld.pid").Trim())
$labServer=Start-Process -FilePath $LabMysql -ArgumentList '--defaults-file=E:/salon-lab-w01/my.ini' -WindowStyle Hidden -PassThru -RedirectStandardOutput "$LabRoot\logs\w10-server.stdout" -RedirectStandardError "$LabRoot\logs\w10-server.stderr"
[IO.File]::WriteAllText("$LabRoot\run\launched.pid",[string]$labServer.Id)
$labReady=$false
for ($labAttempt=0;$labAttempt -lt 40;$labAttempt++) {
    if ($labServer.HasExited) { throw 'Existing lab failed to start; preserve private logs' }
    if (@(Get-NetTCPConnection -State Listen -LocalPort 3317 -ErrorAction SilentlyContinue).Count) { $labReady=$true; break }
    Start-Sleep -Milliseconds 250
}
if (-not $labReady) { throw 'Existing lab startup timeout' }
$labOs=Assert-LabServer
$labEvidence=[ordered]@{status='started_existing_datadir';previous_pids=$labOldPids;os=$labOs;initialized=$false;configuration_changed=$false;utc=[DateTime]::UtcNow.ToString('o')}
[IO.File]::WriteAllText("$LabRoot\evidence\w10-start.json",($labEvidence|ConvertTo-Json -Depth 10))
$labEvidence|ConvertTo-Json -Depth 10
