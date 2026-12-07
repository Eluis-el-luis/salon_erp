param([switch]$ConnectProvisioning,[switch]$ConnectMaintenance,[switch]$ConnectMaintenance4)
$ErrorActionPreference='Stop';$root='E:\salon-lab-w15';$id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$path="$root\private\serial-stage1.log"
if(Test-Path -LiteralPath "$root\private\serial-stage3.log"){$path="$root\private\serial-stage3.log"}
if(Test-Path -LiteralPath "$root\private\serial-stage4.log"){$path="$root\private\serial-stage4.log"}
if(Test-Path -LiteralPath "$root\private\serial-stage5.log"){$path="$root\private\serial-stage5.log"}
if(Test-Path -LiteralPath "$root\private\serial-finish.log"){$path="$root\private\serial-finish.log"}
if(Test-Path -LiteralPath "$root\private\serial-post-diagnostic.log"){$path="$root\private\serial-post-diagnostic.log"}
$recent=@(Get-ChildItem -LiteralPath "$root\private" -Filter 'serial-post-diagnostic-*.log' -File | Sort-Object CreationTimeUtc -Descending)
if($recent.Count -gt 0){$path=$recent[0].FullName}
if(-not(Test-Path -LiteralPath $path)){Write-Output 'W15 serial not created yet';exit 0}
$stream=[IO.File]::Open($path,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::ReadWrite)
$reader=New-Object IO.StreamReader($stream)
try{$serial=$reader.ReadToEnd();$serialLength=$stream.Length}finally{$reader.Dispose();$stream.Dispose()}
# Only our finite sanitized markers; never cloud-init/user-data/private logs.
$markers=@([regex]::Matches($serial,'W15\|(?:NETWORK_GUARD_READY|PACKAGES_READY|GUEST_CONTROL_READY|OFFLINE_MAINTENANCE_READY|ACCOUNTS_READY|SQL_IDENTITY|PROVISION_COMPLETE|ATTESTATION_COMPLETE|INFRASTRUCTURE_COMPLETE|FAILED)\|[^\r\n]*')|ForEach-Object {$_.Value})
$markers | Select-Object -Last 15
[regex]::Matches($serial,'(?:Get|Hit|Err):[0-9]+ [^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 5
[regex]::Matches($serial,'(?:Setting up|Unpacking) [a-zA-Z0-9.+:_-]+[^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 3
[regex]::Matches($serial,'W15\|(?:OWNER_STATUS|GC_DIAG)\|[^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 5
[regex]::Matches($serial,'W15\|GA_INSTALL_DIAG\|[^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 12
[regex]::Matches($serial,'Created symlink [^\r\n]*|Failed to start [^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 3
if($serial -match 'W15\|FAILED\|'){
 [regex]::Matches($serial,'[EW]: [^\r\n]*|Err:[^\r\n]*')|ForEach-Object {$_.Value}|Select-Object -Last 10
}
if($markers.Count -eq 0){
 [pscustomobject]@{serial_bytes=$serialLength;last_guest_uptime=@([regex]::Matches($serial,'\[\s*([0-9]+\.[0-9]+)\]')|ForEach-Object {$_.Groups[1].Value}|Select-Object -Last 3);boot=@([regex]::Matches($serial,'(?m)^.*(?:Linux version |Cloud-init v\.|Starting.*cloud-init|Started.*cloud-init|Timed out waiting|Failed to start|login:|[A-Z][a-z]+Error:).*$')|ForEach-Object {$_.Value}|Select-Object -Last 8)}|ConvertTo-Json -Depth 3
}
if($ConnectProvisioning -or $ConnectMaintenance -or $ConnectMaintenance4){
 $networkEvidence=if($ConnectMaintenance){'temporary-nat-maintenance3.json'}else{'temporary-nat-connected.json'}
 if($ConnectMaintenance -and $path -notlike '*serial-stage4.log'){throw 'Explicit maintenance3 stage required'}
 if($ConnectMaintenance4){if($path -notlike '*serial-stage5.log'){throw 'Explicit maintenance4 stage required'};$networkEvidence='temporary-nat-maintenance4.json'}
 if($serial -notmatch 'W15\|NETWORK_GUARD_READY\|' -or $serial -match 'W15\|FAILED\|'){throw 'Network guard not ready or guest failed'}
 if(Test-Path -LiteralPath "$root\evidence\$networkEvidence"){throw 'Do not repeat network transition'}
 $info=(& $vbox showvminfo $id --machinereadable) -join "`n"
 if($info -notmatch 'VMState="running"' -or $info -notmatch 'nic1="nat"' -or $info -match 'Forwarding\('){throw 'Own VM network differs'}
 & $vbox controlvm $id setlinkstate1 on
 if($LASTEXITCODE -ne 0){throw 'Own cable connection failed'}
 @{utc=[DateTime]::UtcNow.ToString('o');vm_uuid=$id;owner_authorized=$true;guard_marker_verified=$true;port_forwards=0;temporary=$true}|ConvertTo-Json | Set-Content -LiteralPath "$root\evidence\$networkEvidence"
 Write-Output 'W15 approved temporary NAT carrier enabled after guest guard'
}
