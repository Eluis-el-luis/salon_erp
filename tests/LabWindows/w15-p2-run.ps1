param()
$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot)
$evidence=Join-Path $repo 'docs\lab-w15-p2'
$root='E:\salon-lab-w15';$vm='54302c6b-b278-4411-aa44-07b6283e9a90'
$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$pipeName='salon-w15-54302c6b-maint';$guest='/opt/w15/p2-0001'
$bundle=Join-Path $evidence 'installation-payload-v2.tar.gz'
$review=Get-Content -LiteralPath (Join-Path $evidence 'host-review-v2.json') -Raw|ConvertFrom-Json
if((Get-FileHash -LiteralPath $bundle -Algorithm SHA256).Hash.ToLowerInvariant() -ne $review.archive_sha256){throw 'Frozen payload drift'}
if((Get-FileHash -LiteralPath $vbox -Algorithm SHA256).Hash.ToLowerInvariant() -ne '8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456'){throw 'VBox drift'}
foreach($path in @($root,"$root\vm","$root\vm\salon-demo-w15-p0")){if((Get-Item -LiteralPath $path -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected VM path'}}
function Info {
 $out=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($LASTEXITCODE -ne 0){throw 'Own VM query failed'}
 if($out -notmatch 'name="salon-demo-w15-p0"' -or $out -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $out -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'Own VM identity'}
 if(([regex]::Matches($out,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $out -match 'SharedFolderName|Forwarding\(' -or $out -notmatch '"W15-SATA-1-0"="none"' -or $out -notmatch '"W15-SATA-2-0"="none"'){throw 'Own VM isolation'}
 return $out
}
$initial=Info
if($initial -notmatch 'VMState="poweroff"' -or $initial -notmatch 'uart1="off"'){throw 'Expected off VM with serial disabled'}
$marker=Join-Path $evidence 'execution-started.json';if(Test-Path -LiteralPath $marker){throw 'P2 already attempted: no replay'}
[IO.File]::WriteAllText($marker,(@{utc=[DateTime]::UtcNow.ToString('o');vm_uuid=$vm;payload_sha256=$review.archive_sha256;structural_only=$true}|ConvertTo-Json))
[IO.File]::WriteAllText((Join-Path $evidence 'vm-before.txt'),$initial)
$pipe=$null;$started=$false;$script:buffer='';$script:all='';$script:pending=$null;$script:bytes=New-Object byte[] 16384
function Send-P2([string]$text){$data=[Text.Encoding]::UTF8.GetBytes($text);for($i=0;$i -lt $data.Length;$i+=32){$len=[Math]::Min(32,$data.Length-$i);$pipe.Write($data,$i,$len);$pipe.Flush();[Threading.Thread]::Sleep(3)}}
function Wait-P2([string]$pattern,[int]$seconds){
 $watch=[Diagnostics.Stopwatch]::StartNew();$last=0;$printed=@{}
 while($watch.Elapsed.TotalSeconds -lt $seconds){
  foreach($m in [regex]::Matches($script:buffer,'(?m)^P2\|(?:PROGRESS|RESULT)\|[^\r\n]+')){if(-not$printed.ContainsKey($m.Value)){[Console]::WriteLine($m.Value);$printed[$m.Value]=$true}}
  if($script:buffer -match $pattern){return}
  if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($script:bytes,0,$script:bytes.Length)}
  if($script:pending.Wait(500)){$count=$script:pending.Result;$script:pending=$null;if($count -eq 0){throw 'Private serial EOF'};$chunk=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count);$script:buffer+=$chunk;$script:all+=$chunk}
  if($watch.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('P2 bounded maintenance wait '+[int]$watch.Elapsed.TotalSeconds+'s');$last=$watch.Elapsed.TotalSeconds}
 }
 throw ('P2 private console timeout: '+$pattern+'; no raw console published')
}
function Command-P2([string]$text,[string]$tag,[int]$seconds=60){$script:buffer='';Send-P2 ($text+"`n");Wait-P2 ('(?m)^P2\|'+[regex]::Escape($tag)+'\|([0-9]+)\r?\n') $seconds;$match=[regex]::Match($script:buffer,('(?m)^P2\|'+[regex]::Escape($tag)+'\|([0-9]+)\r?\n'));if($match.Groups[1].Value -ne '0'){throw ('P2 command failed: '+$tag+' status '+$match.Groups[1].Value)}}
try{
 & $vbox modifyvm $vm --uart1 0x3f8 4 --uart-mode1 server "\\.\pipe\$pipeName";if($LASTEXITCODE -ne 0){throw 'Maintenance serial enable'}
 & $vbox startvm $vm --type headless;if($LASTEXITCODE -ne 0){throw 'Own VM start'};$started=$true
 $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', $pipeName,[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous);$pipe.Connect(30000)
 Add-Type @'
using System;using System.Runtime.InteropServices;
public static class W15P2PipeIdentity{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
 [uint32]$serverId=0;if(-not[W15P2PipeIdentity]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$serverId)){throw 'Private pipe PID'}
 $found=$false;$next=$serverId;$chain=@()
 foreach($i in 1..5){$p=Get-CimInstance Win32_Process -Filter "ProcessId=$next";if(-not$p -or $p.ExecutablePath -notlike 'C:\Program Files\Oracle\VirtualBox\*'){break};$chain+=@{pid=$p.ProcessId;ppid=$p.ParentProcessId;executable=$p.ExecutablePath};if($p.CommandLine -like "*$vm*"){$found=$true};$next=$p.ParentProcessId}
 if(-not$found){throw 'Pipe not owned by the authorized VM'}
 [IO.File]::WriteAllText((Join-Path $evidence 'maintenance-channel.json'),(@{vm_uuid=$vm;server_pid=$serverId;process_chain=$chain;private_authentication='P0 OS credential in memory/private pipe only; no argv/transcript'}|ConvertTo-Json -Depth 5))
 Send-P2 (([char]3)+"`n");Wait-P2 'login:' 240
 $script:buffer='';Send-P2 "w15prov`n";Wait-P2 '[Pp]assword:' 30
 $script:buffer='';$password=[IO.File]::ReadAllText("$root\private\w15prov.pass");Send-P2 ($password+"`n");$password=$null;Wait-P2 'w15prov@salon-w15[^\r\n]*\$' 60
 [Console]::WriteLine('P2 authenticated own offline VM maintenance; no secrets emitted')
 Command-P2 ("sudo -n test ! -e '$guest' && sudo -n mkdir -m 0700 '$guest'; r="+'$?'+"; printf '\nP2|DIRECTORY|%s\n' "+'"$r"') 'DIRECTORY'
 $data=[IO.File]::ReadAllBytes($bundle)
 for($offset=0;$offset -lt $data.Length;$offset+=1536){$len=[Math]::Min(1536,$data.Length-$offset);$b64=[Convert]::ToBase64String($data,$offset,$len)
  Command-P2 ("printf '%s' '$b64' | base64 -d | sudo -n tee -a '$guest/payload.tar.gz' >/dev/null; r="+'$?'+"; printf '\nP2|CHUNK$offset|%s\n' "+'"$r"') ("CHUNK$offset")
  if($offset%15360 -eq 0){[Console]::WriteLine('P2 transfer public payload '+$offset+'/'+$data.Length+' bytes')}
 }
 $hash=$review.archive_sha256
 Command-P2 ("printf '%s\n' '$hash  $guest/payload.tar.gz' | sudo -n sha256sum --check --status && sudo -n tar -xzf '$guest/payload.tar.gz' -C '$guest' --no-same-owner --no-same-permissions; r="+'$?'+"; printf '\nP2|PAYLOAD|%s\n' "+'"$r"') 'PAYLOAD'
 [Console]::WriteLine('P2 immutable payload verified; entering fresh preflight and controlled DDL')
 # Completion status is always captured. A stopped installer is never rerun.
 $script:buffer='';Send-P2 ("sudo -n /bin/bash '$guest/w15-p2-guest.sh'; r="+'$?'+"; printf '\nP2|COMMAND_DONE|%s\n' "+'"$r"'+"`n")
 Wait-P2 '(?m)^P2\|COMMAND_DONE\|[0-9]+\r?\n' 900
 $public=@([regex]::Matches($script:buffer,'(?m)^P2\|(?:PROGRESS|RESULT|GUEST_FINISHED|COMMAND_DONE)\|?[^\r\n]*')|ForEach-Object {$_.Value})
 [IO.File]::WriteAllText((Join-Path $evidence 'execution-public.json'),($public|ConvertTo-Json))
 # Entire new P2 directory is public code/technical evidence; credentials never copied there.
 $script:buffer='';Send-P2 ("sudo -n tar --exclude=./result-public.tar.gz --exclude=./payload.tar.gz -czf '$guest/result-public.tar.gz' -C '$guest' . && printf '\nP2|EXPORT|' && sudo -n base64 -w 0 '$guest/result-public.tar.gz' && printf '\nP2|EXPORT_DONE\n'`n")
 Wait-P2 '(?m)^P2\|EXPORT_DONE\r?\n' 120
 $export=[regex]::Match($script:buffer,'(?m)^P2\|EXPORT\|([A-Za-z0-9+/=]+)\r?\n');if(-not$export.Success){throw 'Public export missing'}
 $destination=Join-Path $evidence 'guest-public.tar.gz';if(Test-Path -LiteralPath $destination){throw 'No export overwrite'}
 [IO.File]::WriteAllBytes($destination,[Convert]::FromBase64String($export.Groups[1].Value))
 [Console]::WriteLine('P2 public structural evidence collected')
 $script:buffer='';Send-P2 "exit`n";Wait-P2 'login:' 30
}catch{
 [IO.File]::WriteAllText((Join-Path $evidence 'host-error.json'),(@{utc=[DateTime]::UtcNow.ToString('o');error=$_.Exception.Message;installation_replayed=$false}|ConvertTo-Json))
 throw
}finally{
 if($null -ne $pipe){$pipe.Dispose()};$script:all=$null;$script:buffer=$null;$password=$null
 $info=Info
 if($info -notmatch 'VMState="poweroff"'){
  & $vbox controlvm $vm acpipowerbutton;if($LASTEXITCODE -ne 0){throw 'Own graceful shutdown request'}
  $off=$false
  foreach($i in 1..120){Start-Sleep -Seconds 1;$info=Info;if($info -match 'VMState="poweroff"'){$off=$true;break};if($i%20 -eq 0){[Console]::WriteLine('P2 graceful shutdown wait '+$i+'s')}}
  if(-not$off){throw 'Own VM did not shut down orderly; no forced poweroff attempted'}
 }
 & $vbox modifyvm $vm --uart1 off --uart-mode1 disconnected;if($LASTEXITCODE -ne 0){throw 'Own maintenance UART closure'}
 $final=Info;if($final -notmatch 'VMState="poweroff"' -or $final -notmatch 'uart1="off"'){throw 'Final own VM state'}
 [IO.File]::WriteAllText((Join-Path $evidence 'vm-after.txt'),$final)
 [Console]::WriteLine('P2 own VM off; 8 NICs none; ISO absent; UART disconnected; no published ports')
}
