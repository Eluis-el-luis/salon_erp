# Single-use initializer. Owner authorization LAB-W01, 2026-12-02.
. "$PSScriptRoot\common.ps1"
Assert-LabPaths
if (Test-Path -LiteralPath $LabRoot) { throw 'Laboratory root already exists: initialization refused' }
if (@(Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 3317 }).Count) { throw 'Port 3317 occupied' }
$labServices = @(Get-CimInstance Win32_Service | Where-Object { $_.PathName -match 'salon-lab-w01' })
$labProcesses = @(Get-CimInstance Win32_Process | Where-Object { $_.Name -match 'mysqld|mariadbd' })
if ($labServices.Count -or $labProcesses.Count) { throw 'Unexpected MySQL process/service; initialization refused' }

[void][IO.Directory]::CreateDirectory($LabRoot)
$labSid = [Security.Principal.WindowsIdentity]::GetCurrent().User
$labAcl = New-Object Security.AccessControl.DirectorySecurity
$labAcl.SetAccessRuleProtection($true, $false)
$labAcl.SetOwner($labSid)
foreach ($labAllowedSid in @($labSid, (New-Object Security.Principal.SecurityIdentifier('S-1-5-18')))) {
    $labRule = New-Object Security.AccessControl.FileSystemAccessRule($labAllowedSid, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')
    [void]$labAcl.AddAccessRule($labRule)
}
Set-Acl -LiteralPath $LabRoot -AclObject $labAcl
foreach ($labSubdir in @('data','logs','tmp','run','secrets','evidence')) { [void][IO.Directory]::CreateDirectory("$LabRoot\$labSubdir") }
Copy-Item -LiteralPath "$PSScriptRoot\my.ini.template" -Destination "$LabRoot\my.ini"
Assert-LabPaths
if (@(Get-ChildItem -LiteralPath "$LabRoot\data" -Force).Count) { throw 'New datadir not empty' }
# Exactly one initialization, output stays in private files and is never displayed.
$labInit = Start-Process -FilePath $LabMysql -ArgumentList '--defaults-file=E:/salon-lab-w01/my.ini','--initialize' -WindowStyle Hidden -PassThru -Wait -RedirectStandardOutput "$LabRoot\logs\initialize.stdout" -RedirectStandardError "$LabRoot\logs\initialize.stderr"
if ($labInit.ExitCode -ne 0) { throw 'Initialization failed; private logs retained, no automatic retry' }
$labAuto = [IO.File]::ReadAllText("$LabRoot\data\auto.cnf")
if ($labAuto -notmatch '(?m)^server-uuid=([a-f0-9-]{36})\s*$') { throw 'Missing new UUID' }
$labUuid = $Matches[1]
$labIdentity = [ordered]@{ contract='LAB-W01-W03-v1'; host='127.0.0.1'; port=3317; datadir='E:/salon-lab-w01/data/'; schema='salon_lab_core'; version='8.4.3'; uuid=$labUuid; config_sha256=(Get-FileHash -LiteralPath "$LabRoot\my.ini" -Algorithm SHA256).Hash; initialized_utc=[DateTime]::UtcNow.ToString('o'); bin_sha256=$LabMysqlHash }
[IO.File]::WriteAllText("$LabRoot\identity.json", ($labIdentity | ConvertTo-Json))
if (@(Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 3317 }).Count) { throw 'Port became occupied before start' }
$labServer = Start-Process -FilePath $LabMysql -ArgumentList '--defaults-file=E:/salon-lab-w01/my.ini' -WindowStyle Hidden -PassThru -RedirectStandardOutput "$LabRoot\logs\server.stdout" -RedirectStandardError "$LabRoot\logs\server.stderr"
[IO.File]::WriteAllText("$LabRoot\run\launched.pid", [string]$labServer.Id)
$labReady = $false
for ($labAttempt=0; $labAttempt -lt 40; $labAttempt++) {
    if ($labServer.HasExited) { throw 'New server exited; private logs retained' }
    if (@(Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 3317 }).Count) { $labReady=$true; break }
    Start-Sleep -Milliseconds 250
}
if (-not $labReady) { throw 'New server did not become ready' }
& "$PSScriptRoot\finish-provision.ps1"
