$ErrorActionPreference='Stop';$root='E:\salon-lab-w15';$id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
& 'C:\Python314\python.exe' (Join-Path $PSScriptRoot 'w15-build-maintenance2.py');if($LASTEXITCODE -ne 0){throw 'Maintenance2 seed failed'}
& $vbox controlvm $id setlinkstate1 off;if($LASTEXITCODE -ne 0){throw 'Own cable disconnect failed'}
& $vbox controlvm $id acpipowerbutton;if($LASTEXITCODE -ne 0){throw 'Own ACPI request failed'}
$off=$false
foreach($n in 1..45){$info=(& $vbox showvminfo $id --machinereadable) -join "`n";if($info -match 'VMState="poweroff"'){$off=$true;break};Start-Sleep -Seconds 1}
if(-not$off){throw 'Guest has not shut down: no forced poweroff'}
Copy-Item -LiteralPath "$root\private\serial-stage1.log" -Destination "$root\private\serial-maintenance1-preserved.log"
& $vbox modifyvm $id --uart-mode1 file "$root\private\serial-stage3.log";if($LASTEXITCODE -ne 0){throw 'New serial file'}
& $vbox storageattach $id --storagectl W15-SATA --port 1 --device 0 --type dvddrive --medium "$root\private\nocloud-maintenance2.iso";if($LASTEXITCODE -ne 0){throw 'Own maintenance2 seed attach'}
& $vbox startvm $id --type headless;if($LASTEXITCODE -ne 0){throw 'Own maintenance2 boot'}
