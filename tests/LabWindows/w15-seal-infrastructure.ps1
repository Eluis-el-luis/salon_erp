$ErrorActionPreference='Stop'
$root='E:\salon-lab-w15';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$id='54302c6b-b278-4411-aa44-07b6283e9a90'
$initial=Get-Content -LiteralPath "$root\evidence\host-preflight.json" -Raw|ConvertFrom-Json
if((Get-FileHash -LiteralPath $vbox -Algorithm SHA256).Hash -ne $initial.vbox_sha256){throw 'VBox binary drift'}
$vm=(& $vbox showvminfo $id --machinereadable) -join "`n";if($LASTEXITCODE -ne 0){throw 'VM identity query failed'}
if($vm -notmatch 'VMState="poweroff"' -or ([regex]::Matches($vm,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $vm -notmatch 'uart1="off"' -or $vm -match 'SharedFolderNameMachineMapping|Forwarding\('){throw 'Final offline boundary differs'}
$registered=@(& $vbox list vms);if($LASTEXITCODE -ne 0){throw 'Registration query failed'}
$others=@($registered|Where-Object {$_ -notmatch [regex]::Escape($id)})
if(Compare-Object ($initial.registered_vms|Sort-Object) ($others|Sort-Object)){throw 'Prior registrations differ'}
$running=@(& $vbox list runningvms);if($LASTEXITCODE -ne 0){throw 'Running VM query failed'}
if(@($running|Where-Object {$_ -match [regex]::Escape($id)}).Count -ne 0){throw 'Own VM unexpectedly running'}
$medium=(& $vbox showmediuminfo disk a0b32a29-412d-4054-ab7f-725b0b3de13b) -join "`n";if($LASTEXITCODE -ne 0){throw 'Own disk metadata query failed'}
$acl=Get-Acl -LiteralPath $root
if(-not$acl.AreAccessRulesProtected -or @($acl.Access).Count -ne 3){throw 'New root DACL differs'}
foreach($entry in Get-ChildItem -LiteralPath $root -Force -Recurse){if($entry.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'New root redirected path detected'}}
$result=[ordered]@{utc=[DateTime]::UtcNow.ToString('o');vm_uuid=$id;state='poweroff';NICs=0;published_ports=0;shared_folders=0;UART='off/disconnected';vbox_sha256=$initial.vbox_sha256;
 previous_VM_registrations_preserved=$true;previous_VM_commands_issued=0;registered_VMs=$registered;running_VMs=$running;own_disk_metadata=$medium;
 root_DACL=@{protected=$acl.AreAccessRulesProtected;owner=$acl.Owner;rules=@($acl.Access|Select-Object IdentityReference,FileSystemRights,AccessControlType,IsInherited)};redirected_paths=$false;
 protected_resources_accessed=$false;ERP_schema_installed=$false;durable_schema_installed=$false;business_authorized=$false}
$path="$root\evidence\host-final.json";if(Test-Path -LiteralPath $path){throw 'No final evidence overwrite'}
[IO.File]::WriteAllText($path,($result|ConvertTo-Json -Depth 8))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w15-p0\host-final.json';[IO.File]::Copy($path,$local,$false)
Write-Output 'W15 final host attestation: own VM off, zero NICs/forwarding/shares, original VM registrations preserved, own path has no reparse points'
