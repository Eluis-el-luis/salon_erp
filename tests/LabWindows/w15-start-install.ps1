$ErrorActionPreference='Stop'
$w15Root='E:\salon-lab-w15';$w15Id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
function V([string[]]$a){ & $vbox @a; if($LASTEXITCODE -ne 0){throw 'Own W15 VBox command failed'} }
$info=(& $vbox showvminfo $w15Id --machinereadable) -join "`n"
if($info -notmatch 'VMState="poweroff"' -or $info -match 'storagecontrollername' -or $info -notmatch 'name="salon-demo-w15-p0"'){throw 'Expected only own empty VM'}
$manifest=Get-Content -LiteralPath "$w15Root\evidence\media-built.json" -Raw | ConvertFrom-Json
$raw=$manifest.raw_path
if(-not $raw.StartsWith("$w15Root\media\raw\") -or -not(Test-Path -LiteralPath $raw)){throw 'Own raw image only'}
$disk="$w15Root\vm\salon-demo-w15-p0\w15-system.vdi"
if(Test-Path -LiteralPath $disk){throw 'Never recreate an existing disk'}
V @('convertfromraw',$raw,$disk,'--format','VDI')
V @('modifymedium','disk',$disk,'--resize','20480')
V @('modifyvm',$w15Id,'--memory','3072','--cpus','2','--nic1','nat','--cable-connected1','off','--nic-type1','82540EM','--nat-localhostreachable1','off','--nat-dns-pass-domain1','off','--nat-forward-broadcast1','off','--nat-enable-tftp1','off','--uart1','0x3f8','4','--uart-mode1','file',"$w15Root\private\serial-stage1.log")
V @('storagectl',$w15Id,'--name','W15-SATA','--add','sata','--controller','IntelAhci','--portcount','3','--bootable','on')
V @('storageattach',$w15Id,'--storagectl','W15-SATA','--port','0','--device','0','--type','hdd','--medium',$disk)
V @('storageattach',$w15Id,'--storagectl','W15-SATA','--port','1','--device','0','--type','dvddrive','--medium',"$w15Root\private\nocloud-seed.iso")
V @('storageattach',$w15Id,'--storagectl','W15-SATA','--port','2','--device','0','--type','dvddrive','--medium',"$w15Root\media\VBoxGuestAdditions.iso")
& $vbox showvminfo $w15Id --machinereadable | Set-Content -LiteralPath "$w15Root\evidence\before-install-vm.txt"
V @('startvm',$w15Id,'--type','headless')
