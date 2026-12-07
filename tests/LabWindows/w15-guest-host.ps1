param([ValidateSet('inventory','collect','copy-sources','shutdown','status','network-guard','resume-provision','finalize')][string]$Action)
$ErrorActionPreference='Stop'
$root='E:\salon-lab-w15';$id='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$auth=@('--username','w15prov','--passwordfile',"$root\private\w15prov.pass")
function V([string[]]$a){ & $vbox @a; if($LASTEXITCODE -ne 0){throw 'Own guest-control action failed'} }
function Run([string[]]$a){V (@('guestcontrol',$id,'run')+$auth+@('--exe','/usr/bin/sudo','--timeout','120000','--wait-stdout','--wait-stderr','--','sudo','-n')+$a)}
switch($Action){
 'finalize' {
  V (@('guestcontrol',$id,'copyto')+$auth+@((Join-Path $PSScriptRoot 'w15-finalize-guest.sh'),'/home/w15prov/w15-finalize-guest.sh'))
  Run @('/bin/bash','/home/w15prov/w15-finalize-guest.sh')
 }
 'network-guard' {
  V (@('guestcontrol',$id,'copyto')+$auth+@((Join-Path $PSScriptRoot 'w15-network-maintenance.sh'),'/home/w15prov/w15-network-maintenance.sh'))
  Run @('/bin/bash','/home/w15prov/w15-network-maintenance.sh')
 }
 'resume-provision' {
  if(Test-Path -LiteralPath "$root\evidence\resume-started.json"){throw 'No automatic provisioning replay'}
  V (@('guestcontrol',$id,'copyto')+$auth+@("$root\media\w15-provision-resume.sh",'/home/w15prov/w15-provision-resume.sh'))
  # Bounded guest process invokes a fixed detached root systemd unit; no secrets in argv.
  Run @('/usr/bin/install','-o','root','-g','root','-m','0700','/home/w15prov/w15-provision-resume.sh','/opt/w15/bootstrap/w15-provision-resume.sh')
  @{utc=[DateTime]::UtcNow.ToString('o');script_sha256=(Get-FileHash -LiteralPath "$root\media\w15-provision-resume.sh" -Algorithm SHA256).Hash}|ConvertTo-Json|Set-Content -LiteralPath "$root\evidence\resume-started.json"
  Run @('/bin/systemd-run','--unit=w15-provision-resume','/bin/bash','/opt/w15/bootstrap/w15-provision-resume.sh')
 }
 'status' {Run @('/bin/systemctl','is-active','w15-mysql.service','w15-guest-control.service')}
 'inventory' {
  V (@('guestcontrol',$id,'copyto')+$auth+@((Join-Path $PSScriptRoot 'w15-guest-inventory.sh'),'/home/w15prov/w15-guest-inventory.sh'))
  Run @('/usr/bin/install','-o','root','-g','root','-m','0700','/home/w15prov/w15-guest-inventory.sh','/opt/w15/bootstrap/w15-guest-inventory.sh')
  Run @('/bin/bash','/opt/w15/bootstrap/w15-guest-inventory.sh')
 }
 'copy-sources' {
  V (@('guestcontrol',$id,'copyto')+$auth+@("$root\media\w15-sources.tar.gz",'/home/w15prov/w15-sources.tar.gz'))
  Run @('/usr/bin/mkdir','-p','/opt/w15/sources')
  Run @('/bin/tar','-xzf','/home/w15prov/w15-sources.tar.gz','-C','/opt/w15/sources','--no-same-owner','--no-same-permissions')
  Run @('/bin/chown','-R','root:root','/opt/w15/sources')
  Run @('/bin/chmod','-R','go-w','/opt/w15/sources')
 }
 'collect' {
  # Archive only this fixed public technical evidence tree; never secrets or cloud-init logs.
  Run @('/bin/tar','-czf','/home/w15prov/w15-public-evidence.tar.gz','-C','/var/lib/w15','infrastructure','final-identity.json','setup-identity.json','provision-routes.json','package-candidates.txt','sury-key-public.txt','mysql-key-public.txt','mysqld-dependencies.txt')
  Run @('/bin/chown','w15prov:w15prov','/home/w15prov/w15-public-evidence.tar.gz')
  V (@('guestcontrol',$id,'copyfrom')+$auth+@('/home/w15prov/w15-public-evidence.tar.gz',"$root\evidence\w15-public-evidence.tar.gz"))
 }
 'shutdown' {Run @('/bin/systemctl','poweroff')}
}
