$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r6';$dest=Join-Path $dir 'host-preflight.json'
if(Test-Path -LiteralPath $dest){throw 'R6 host preflight already recorded'}
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$s=(& $vbox showvminfo $vm --machinereadable)-join "`n"
if($LASTEXITCODE -ne 0 -or $s -notmatch 'VMState="poweroff"' -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R6 VM state or identity mismatch'}
if(([regex]::Matches($s,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $s -match 'SharedFolderName|Forwarding\(' -or $s -notmatch '"W15-SATA-1-0"="none"' -or $s -notmatch '"W15-SATA-2-0"="none"'){throw 'R6 isolation mismatch'}
foreach($p in @('E:\salon-lab-w15','E:\salon-lab-w15\vm','E:\salon-lab-w15\vm\salon-demo-w15-p0')){if((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'R6 redirected VM path'}}
$vdi=Get-Item -LiteralPath 'E:\salon-lab-w15\vm\salon-demo-w15-p0\w15-system.vdi' -Force
$cfg=Get-Item -LiteralPath 'E:\salon-lab-w15\vm\salon-demo-w15-p0\salon-demo-w15-p0.vbox' -Force
foreach($f in @($vdi,$cfg)){if($f.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'R6 redirected disk/config'}}
$drive=Get-PSDrive -Name E;$binary=(Get-FileHash -LiteralPath $vbox -Algorithm SHA256).Hash.ToLowerInvariant()
if($binary -ne '8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456'){throw 'VBox binary drift'}
$owned=@(Get-CimInstance Win32_Process -Filter "Name='VBoxHeadless.exe' OR Name='VirtualBoxVM.exe'"|Where-Object {$_.CommandLine -and $_.CommandLine.Contains($vm)})
if($owned.Count){throw 'R6 poweroff contradicts UUID-bound executor'}
$v=@{passed=$true;utc=[DateTime]::UtcNow.ToString('o');VM_UUID=$vm;VDI_UUID='a0b32a29-412d-4054-ab7f-725b0b3de13b';VM_state='poweroff';UUID_bound_executors=0;NIC_none=8;host_E_free_bytes=$drive.Free;VDI_size_bytes=$vdi.Length;configuration_sha256=(Get-FileHash -LiteralPath $cfg.FullName -Algorithm SHA256).Hash.ToLowerInvariant();VBox_sha256=$binary;VDI_content_not_copied_or_hashed=$true;cold_copy_authorized=$false;cold_copy_performed=$false;configuration_not_copied=$true;VM_started=$false}
[IO.File]::WriteAllText((Join-Path $dir 'vm-preflight.txt'),$s);[IO.File]::WriteAllText($dest,($v|ConvertTo-Json));$v|ConvertTo-Json
