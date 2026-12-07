$ErrorActionPreference='Stop';$root='E:\salon-lab-w15';$id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
& 'C:\Python314\python.exe' (Join-Path $PSScriptRoot 'w15-build-recovery.py');if($LASTEXITCODE -ne 0){throw 'Maintenance seed failed'}
& $vbox controlvm $id setlinkstate1 off;if($LASTEXITCODE -ne 0){throw 'Own cable disconnect failed'}
& $vbox controlvm $id acpipowerbutton;if($LASTEXITCODE -ne 0){throw 'Own ACPI request failed'}
$off=$false
foreach($n in 1..30){$info=(& $vbox showvminfo $id --machinereadable) -join "`n";if($info -match 'VMState="poweroff"'){$off=$true;break};Start-Sleep -Seconds 1}
if(-not$off){throw 'Guest has not shut down: no forced poweroff'}
& $vbox storageattach $id --storagectl W15-SATA --port 1 --device 0 --type dvddrive --medium "$root\private\nocloud-maintenance.iso";if($LASTEXITCODE -ne 0){throw 'Own maintenance seed attach'}
& $vbox startvm $id --type headless;if($LASTEXITCODE -ne 0){throw 'Own maintenance boot'}
@{reason='Public DNS unavailable during approved provisioning; offline guest-control recovery';business_SQL=$false;datadir_initialized=$false;network_cable='off';utc=[DateTime]::UtcNow.ToString('o')}|ConvertTo-Json|Set-Content -LiteralPath "$root\evidence\offline-maintenance.json"
