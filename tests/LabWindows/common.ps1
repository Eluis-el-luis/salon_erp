$ErrorActionPreference = 'Stop'
$LabRoot = 'E:\salon-lab-w01'
$LabMysql = 'E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe'
$LabPhp = 'E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
$LabMysqlHash = 'EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E'

function Assert-LabPaths {
    if ((Get-FileHash -LiteralPath $LabMysql -Algorithm SHA256).Hash -ne $LabMysqlHash) { throw 'MySQL binary hash rejected' }
    foreach ($labPath in @('E:\', $LabRoot)) {
        if (Test-Path -LiteralPath $labPath) {
            if ((Get-Item -LiteralPath $labPath -Force).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Redirected laboratory path rejected' }
        }
    }
    if (Test-Path -LiteralPath $LabRoot) {
        foreach ($labEntry in Get-ChildItem -LiteralPath $LabRoot -Force -Recurse) {
            if ($labEntry.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Reparse point inside laboratory rejected' }
            if (-not $labEntry.FullName.StartsWith($LabRoot + '\', [StringComparison]::OrdinalIgnoreCase)) { throw 'Path escaped laboratory' }
        }
    }
}

function New-LabSecret {
    $labBytes = New-Object byte[] 36
    $labRng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $labRng.GetBytes($labBytes); [Convert]::ToBase64String($labBytes) } finally { $labRng.Dispose() }
}

function Save-LabSecret([string]$Name, [string]$Secret) {
    if ($Name -notin @('admin','provision','runtime','observer')) { throw 'Secret name rejected' }
    $labSecure = ConvertTo-SecureString -String $Secret -AsPlainText -Force
    $labEncrypted = ConvertFrom-SecureString -SecureString $labSecure
    [IO.File]::WriteAllText("$LabRoot\secrets\$Name.dpapi", $labEncrypted)
}

function Read-LabSecret([string]$Name) {
    if ($Name -notin @('admin','provision','runtime','observer')) { throw 'Secret name rejected' }
    $labSecure = ConvertTo-SecureString ([IO.File]::ReadAllText("$LabRoot\secrets\$Name.dpapi"))
    $labPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($labSecure)
    try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($labPointer) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($labPointer) }
}

function Invoke-LabPhp([string]$Script, [hashtable]$Payload) {
    # Secrets travel only over the anonymous stdin pipe, never argv or environment.
    $labStart = New-Object Diagnostics.ProcessStartInfo
    $labStart.FileName = $LabPhp
    $labStart.Arguments = '-d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d memory_limit=128M -d max_execution_time=60 "' + $Script + '"'
    $labStart.UseShellExecute = $false
    $labStart.CreateNoWindow = $true
    $labStart.RedirectStandardInput = $true
    $labStart.RedirectStandardOutput = $true
    $labStart.RedirectStandardError = $true
    $labProcess = New-Object Diagnostics.Process
    $labProcess.StartInfo = $labStart
    [void]$labProcess.Start()
    $labProcess.StandardInput.Write(($Payload | ConvertTo-Json -Depth 8 -Compress))
    $labProcess.StandardInput.Close()
    $labOutput = $labProcess.StandardOutput.ReadToEnd()
    $labError = $labProcess.StandardError.ReadToEnd()
    $labProcess.WaitForExit()
    # Do not print native stderr/exception messages: they can contain SQL or parameters.
    if ($labProcess.ExitCode -ne 0) {
        $labSafeResult = $null
        try { $labSafeResult = $labOutput | ConvertFrom-Json } catch { }
        if ($labSafeResult -and $labSafeResult.stage -match '^[a-z0-9_.-]+$') {
            if ($labSafeResult.observed) { [IO.File]::WriteAllText("$LabRoot\evidence\last-safe-failure.json", ($labSafeResult | ConvertTo-Json -Depth 8)) }
            throw ('Laboratory PHP failed at stage ' + $labSafeResult.stage + '; error code ' + [int]$labSafeResult.code)
        }
        throw 'Laboratory PHP failed; raw output suppressed to protect secrets'
    }
    if ($labError.Length -gt 0) { throw 'Unexpected PHP stderr; raw output suppressed' }
    $labOutput | ConvertFrom-Json
}

function Assert-LabServer {
    Assert-LabPaths
    $labIdentity = [IO.File]::ReadAllText("$LabRoot\identity.json") | ConvertFrom-Json
    if ($labIdentity.host -ne '127.0.0.1' -or $labIdentity.port -ne 3317 -or $labIdentity.datadir -ne 'E:/salon-lab-w01/data/' -or $labIdentity.schema -ne 'salon_lab_core') { throw 'Pinned identity rejected' }
    if ((Get-FileHash -LiteralPath "$LabRoot\my.ini" -Algorithm SHA256).Hash -ne $labIdentity.config_sha256) { throw 'Configuration changed' }
    $labAuto = [IO.File]::ReadAllText("$LabRoot\data\auto.cnf")
    if ($labAuto -notmatch ('(?m)^server-uuid=' + [regex]::Escape($labIdentity.uuid) + '\s*$')) { throw 'Datadir UUID changed' }
    $labLauncherId = [int]([IO.File]::ReadAllText("$LabRoot\run\launched.pid"))
    $labServerId = [int]([IO.File]::ReadAllText("$LabRoot\run\mysqld.pid").Trim())
    $labLauncher = Get-CimInstance Win32_Process -Filter "ProcessId=$labLauncherId"
    $labProc = Get-CimInstance Win32_Process -Filter "ProcessId=$labServerId"
    $labExpectedCommand = '^\s*"?' + [regex]::Escape($LabMysql) + '"?\s+--defaults-file=E:/salon-lab-w01/my\.ini\s*$'
    foreach ($labVerifiedProc in @($labLauncher, $labProc)) {
        if (-not $labVerifiedProc -or $labVerifiedProc.ExecutablePath -ne $LabMysql -or $labVerifiedProc.CommandLine -notmatch $labExpectedCommand) { throw 'Server process identity rejected' }
    }
    if ($labServerId -ne $labLauncherId -and $labProc.ParentProcessId -ne $labLauncherId) { throw 'Server child is not owned by approved launcher' }
    $labListeners = @(Get-NetTCPConnection -State Listen | Where-Object { $_.OwningProcess -in @($labServerId,$labLauncherId) -or $_.LocalPort -eq 3317 })
    if ($labListeners.Count -ne 1 -or $labListeners[0].LocalAddress -ne '127.0.0.1' -or $labListeners[0].LocalPort -ne 3317 -or $labListeners[0].OwningProcess -ne $labServerId) { throw 'Server listener identity rejected' }
    [pscustomobject]@{ pid=$labServerId; launcher_pid=$labLauncherId; bind='127.0.0.1'; port=3317; uuid=$labIdentity.uuid; config_sha256=$labIdentity.config_sha256 }
}

function Read-LabBootstrapLog {
    $labStream = [IO.File]::Open("$LabRoot\logs\mysql-error.log", [IO.FileMode]::Open, [IO.FileAccess]::Read, [IO.FileShare]::ReadWrite)
    $labReader = New-Object IO.StreamReader($labStream)
    try { $labReader.ReadToEnd() } finally { $labReader.Dispose(); $labStream.Dispose() }
}

function Redact-LabBootstrapLog {
    # Replace only the obsolete temporary password, in-place and with equal byte length.
    # No truncation, movement or copying of a log currently held open by MySQL.
    $labText = Read-LabBootstrapLog
    $labMatch = [regex]::Match($labText, 'A temporary password is generated for root@localhost: ([^\r\n]+)')
    if (-not $labMatch.Success) { throw 'Bootstrap log redaction target missing' }
    $labSecretGroup = $labMatch.Groups[1]
    $labOffset = [Text.Encoding]::UTF8.GetByteCount($labText.Substring(0, $labSecretGroup.Index))
    $labMask = [Text.Encoding]::UTF8.GetBytes(('X' * $labSecretGroup.Length))
    $labStream = [IO.File]::Open("$LabRoot\logs\mysql-error.log", [IO.FileMode]::Open, [IO.FileAccess]::Write, [IO.FileShare]::ReadWrite)
    try { [void]$labStream.Seek($labOffset, [IO.SeekOrigin]::Begin); $labStream.Write($labMask, 0, $labMask.Length); $labStream.Flush() } finally { $labStream.Dispose() }
    $labText = $null
}
