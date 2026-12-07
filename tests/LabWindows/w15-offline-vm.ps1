param([switch]$StartOffline)
$ErrorActionPreference='Stop';$root='E:\salon-lab-w15';$id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$off=$false
foreach($n in 1..40){$info=(& $vbox showvminfo $id --machinereadable) -join "`n";if($info -match 'VMState="poweroff"'){$off=$true;break};Start-Sleep -Seconds 1}
if(-not$off){throw 'Own VM must be gracefully off before removing NICs'}
$normalizedInfo=$info.Replace('\\','\')
if($info -notmatch 'name="salon-demo-w15-p0"' -or $normalizedInfo -notmatch [regex]::Escape('E:\salon-lab-w15\vm\salon-demo-w15-p0\')){throw 'Own resource identity'}
$a=@('modifyvm',$id)
if($StartOffline){$a+=@('--uart1','0x3f8','4','--uart-mode1','server','\\.\pipe\salon-w15-54302c6b-maint')}
else{$a+=@('--uart1','off','--uart-mode1','disconnected')}
foreach($i in 1..8){$a+=@("--nic$i",'none')}
& $vbox @a;if($LASTEXITCODE -ne 0){throw 'Own offline configuration'}
foreach($port in 1..2){
 $slot=[regex]::Match($info,('(?m)^"W15-SATA-'+$port+'-0"="([^"]*)"'))
 if(-not$slot.Success -or $slot.Groups[1].Value -eq 'none'){continue}
 $media=$slot.Groups[1].Value.Replace('\\','\')
 if(-not$media.StartsWith($root+'\') -or -not$media.EndsWith('.iso')){throw 'Unexpected own VM media: do not detach'}
 & $vbox storageattach $id --storagectl W15-SATA --port $port --device 0 --type dvddrive --medium none
 if($LASTEXITCODE -ne 0){throw 'Own media detach'}
}
$final=(& $vbox showvminfo $id --machinereadable) -join "`n"
if(([regex]::Matches($final,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $final -match 'SharedFolderNameMachineMapping|Forwarding\('){throw 'Offline final contract'}
$evidenceName=if($StartOffline){'offline-vm.txt'}else{'final-vm.txt'}
if(Test-Path -LiteralPath "$root\evidence\$evidenceName"){throw 'No VM evidence overwrite'}
$final | Set-Content -LiteralPath "$root\evidence\$evidenceName"
if($StartOffline){& $vbox startvm $id --type headless;if($LASTEXITCODE -ne 0){throw 'Own offline reboot'}}
Write-Output 'W15 all 8 NIC slots none; both ISO media detached; no shared folders or forwarding'
