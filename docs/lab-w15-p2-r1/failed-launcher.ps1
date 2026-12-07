$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$repo=Split-Path (Split-Path $PSScriptRoot);$evidence=Join-Path $repo 'docs\lab-w15-p2-r1'
$review=Get-Content -LiteralPath (Join-Path $evidence 'host-review.json') -Raw|ConvertFrom-Json
$run=$review.run_id;$guest='/opt/w15/p2-r1-0001';$root='E:\salon-lab-w15'
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$pipeName='salon-w15-54302c6b-maint'
$bundle=Join-Path $evidence 'payload.tar.gz';$proof=@();$ttyState=$null
if($run -notmatch '^P2R1-[A-F0-9]{32}$'){throw 'R1 immutable run identity'}
foreach($pair in @(@($bundle,$review.archive_sha256),@((Join-Path $repo 'tests\LabWindows\f1c-segregated-target.w15-p0.observed.json'),'7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'),@((Join-Path $repo 'docs\lab-w15-p1\ddl-manifest.json'),$review.payload_files.'ddl-manifest.json'),@($vbox,'8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456'))){if((Get-FileHash -LiteralPath $pair[0] -Algorithm SHA256).Hash.ToLowerInvariant() -ne $pair[1]){throw 'R1 frozen file drift'}}
$launch=Get-Content -LiteralPath (Join-Path $evidence 'launch-contract.json') -Raw|ConvertFrom-Json
foreach($entry in $launch.files.PSObject.Properties){if((Get-FileHash -LiteralPath (Join-Path $repo $entry.Name) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $entry.Value){throw 'R1 launcher/source drift'}}
foreach($p in @($root,"$root\vm","$root\vm\salon-demo-w15-p0")){if((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'R1 redirected VM path'}}
function Info-R1 {
 $out=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($LASTEXITCODE -ne 0){throw 'R1 VM metadata unavailable'}
 if($out -notmatch 'name="salon-demo-w15-p0"' -or $out -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $out -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R1 wrong VM/VDI'}
 if(([regex]::Matches($out,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $out -match 'SharedFolderName|Forwarding\(' -or $out -notmatch '"W15-SATA-1-0"="none"' -or $out -notmatch '"W15-SATA-2-0"="none"'){throw 'R1 isolation mismatch'}
 return $out
}
$before=Info-R1;if($before -notmatch 'VMState="poweroff"' -or $before -notmatch 'uart1="off"'){throw 'R1 requires off VM, closed UART'}
$others=@(& $vbox list vms|Where-Object {$_ -notmatch [regex]::Escape($vm)});if($LASTEXITCODE -ne 0){throw 'VM inventory'}
$marker=Join-Path $evidence 'execution-started.json';if(Test-Path -LiteralPath $marker){throw 'R1 already attempted; no replay'}
[IO.File]::WriteAllText($marker,(@{utc=[DateTime]::UtcNow.ToString('o');run_id=$run;VM_UUID=$vm;payload_sha256=$review.archive_sha256;previous_VM_registrations=$others;prior_P2_preserved=$true}|ConvertTo-Json))
[IO.File]::WriteAllText((Join-Path $evidence 'vm-before.txt'),$before)
$pipe=$null;$script:buffer='';$script:pending=$null;$script:bytes=New-Object byte[] 16384
function Send-R1([string]$text){$data=[Text.Encoding]::UTF8.GetBytes($text);for($i=0;$i -lt $data.Length;$i+=32){$len=[Math]::Min(32,$data.Length-$i);$pipe.Write($data,$i,$len);$pipe.Flush();[Threading.Thread]::Sleep(5)}}
function Pump-R1 {
 if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($script:bytes,0,$script:bytes.Length)}
 if($script:pending.Wait(250)){$count=$script:pending.Result;$script:pending=$null;if($count -eq 0){throw 'R1 private serial EOF'};$script:buffer+=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count)}
}
function Wait-R1Raw([string]$pattern,[int]$seconds){$watch=[Diagnostics.Stopwatch]::StartNew();$last=0;while($watch.Elapsed.TotalSeconds -lt $seconds){if($script:buffer -match $pattern){return};Pump-R1;if($watch.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('R1 bounded maintenance wait '+[int]$watch.Elapsed.TotalSeconds+'s');$last=$watch.Elapsed.TotalSeconds}};throw 'R1 private console timeout; no operation repeated'}
function Wait-R1([string]$Tag,[int]$Seconds=60,[bool]$Data=$false,[bool]$AllowTimeout=$false){
 $watch=[Diagnostics.Stopwatch]::StartNew();$printed=@{};$last=0
 while($watch.Elapsed.TotalSeconds -lt $Seconds){
  foreach($m in [regex]::Matches($script:buffer,('(?m)^W15R1\|'+[regex]::Escape($run)+'\|INSTALL\|P2\|[^\r\n]+'))){if(-not$printed.ContainsKey($m.Value)){[Console]::WriteLine($m.Value);$printed[$m.Value]=$true}}
  $found=Read-W15R1Marker $script:buffer $run $Tag $Data;if($null -ne $found){return $found}
  Pump-R1
  if($watch.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('R1 waiting for '+$Tag+' '+[int]$watch.Elapsed.TotalSeconds+'s');$last=$watch.Elapsed.TotalSeconds}
 }
 if($AllowTimeout){return $null};throw ('R1 timeout for '+$Tag+'; reconcile without repeating effects')
}
function Invoke-R1([string]$Command,[string]$Tag,[int]$Seconds=60,[int]$Expected=0){
 $null=Get-W15R1Pattern $run $Tag
 $wrapped='(set -o pipefail; '+$Command+'); w15_r1_rc=$?; printf ''\nW15R1|'+$run+'|'+$Tag+'|%s\n'' "$w15_r1_rc"'
 $script:buffer='';Send-R1 ($wrapped+"`n");$ack=Wait-R1 $Tag $Seconds
 if($Expected -ge 0 -and [int]$ack.value -ne $Expected){throw ('R1 command rejected '+$Tag+' exit '+$ack.value)}
 return @{value=$ack.value;ending=$ack.ending;text=$script:buffer}
}
function Php-R1([string]$Code,[string]$Tag){
 $Code=$Code.Replace('__RUN__',$run).Replace('__TAG__',$Tag)
 $b64=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($Code));if($b64.Length -gt 3300){throw 'R1 code exceeds canonical terminal bound'}
 $ack=Invoke-R1 ("printf '%s' '$b64' | base64 -d | sudo -n /usr/bin/php8.3 -n") ($Tag+'_ACK') 60 -1
 $data=Read-W15R1Marker $ack.text $run $Tag $true;if($null -eq $data){throw ('R1 missing typed data '+$Tag)}
 $object=[Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($data.value))|ConvertFrom-Json
 return @{code=[int]$ack.value;data=$object}
}
try{
 & $vbox modifyvm $vm --uart1 0x3f8 4 --uart-mode1 server "\\.\pipe\$pipeName";if($LASTEXITCODE -ne 0){throw 'R1 maintenance UART'}
 & $vbox startvm $vm --type headless;if($LASTEXITCODE -ne 0){throw 'R1 VM start'}
 $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', $pipeName,[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous);$pipe.Connect(30000)
 Add-Type @'
using System;using System.Runtime.InteropServices;public static class W15R1PipeIdentity{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
 [uint32]$serverId=0;if(-not[W15R1PipeIdentity]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$serverId)){throw 'R1 pipe PID unavailable'}
 $valid=$false;$next=$serverId;$chain=@();foreach($i in 1..5){$p=Get-CimInstance Win32_Process -Filter "ProcessId=$next";if(-not$p -or $p.ExecutablePath -notlike 'C:\Program Files\Oracle\VirtualBox\*'){break};$chain+=@{pid=$p.ProcessId;ppid=$p.ParentProcessId;executable=$p.ExecutablePath};if($p.CommandLine -like "*$vm*"){$valid=$true};$next=$p.ParentProcessId};if(-not$valid){throw 'R1 pipe not owned by approved VM'}
 [IO.File]::WriteAllText((Join-Path $evidence 'maintenance-channel.json'),(@{run_id=$run;vm_uuid=$vm;server_pid=$serverId;process_chain=$chain;secrets='memory/private console only; no raw transcript'}|ConvertTo-Json -Depth 6))
 Send-R1 (([char]3)+"`n");Wait-R1Raw 'login:' 240;$script:buffer='';Send-R1 "w15prov`n";Wait-R1Raw '[Pp]assword:' 30
 $script:buffer='';$password=[IO.File]::ReadAllText("$root\private\w15prov.pass");Send-R1 ($password+"`n");$password=$null;Wait-R1Raw 'w15prov@salon-w15[^\r\n]*\$' 60
 [Console]::WriteLine('R1 private maintenance authenticated; no SQL sent')
 $initialAck=Invoke-R1 'true' 'INITIAL';$proof+=@{test='first_real_marker';code=$initialAck.value;run_id=$run}
 $tty=Invoke-R1 'stty -g' 'TTY_STATE';$match=[regex]::Match($tty.text,'(?m)^[a-f0-9]+(?::[a-f0-9]+)+\r?$');if(-not$match.Success){throw 'R1 TTY state not captured'};$ttyState=$match.Value.Trim()
 $null=Invoke-R1 'stty -echo -onlcr' 'TTY_MODE'
 foreach($kind in @('LF','CRLF')){
  $term=if($kind -eq 'LF'){'\n'}else{'\r\n'};$script:buffer='';Send-R1 ("printf '$term"+"W15R1|$run|$kind|0$term'`n");$ack=Wait-R1 $kind 30
  $want=if($kind -eq 'LF'){"`n"}else{"`r`n"};if($ack.ending -ne $want){throw ('R1 real terminator mismatch '+$kind)};$proof+=@{test=$kind;terminator_verified=$true;code=$ack.value;run_id=$run}
 }
 $ack=Invoke-R1 'false' 'EXPECTED_ERROR' 30 1;$proof+=@{test='effective_nonzero_exit';code=$ack.value}
 $script:buffer='';Send-R1 ("printf 'echo> W15R1|$run|ECHO|0\n'`n");if($null -ne (Wait-R1 'ECHO' 2 $false $true)){throw 'R1 command echo accepted'};$proof+=@{test='echo_rejected_timeout';passed=$true}
 $script:buffer='';Send-R1 "printf '\nW15R1|OTHER-0000000000000000|WRONG_RUN|0\n'`n";if($null -ne (Wait-R1 'WRONG_RUN' 2 $false $true)){throw 'R1 wrong run accepted'};$proof+=@{test='wrong_run_rejected_timeout';passed=$true};$null=Invoke-R1 'true' 'AFTER_TIMEOUT'
 $inspect=@'
<?php $p='/opt/w15/p2-0001';$parents=[];$ok=true;foreach(['/opt','/opt/w15']as$a){$s=lstat($a);$parents[]=['path'=>$a,'uid'=>$s['uid'],'mode'=>decoct($s['mode']&07777),'link'=>is_link($a),'real'=>realpath($a)];if(is_link($a)||realpath($a)!==$a||$s['uid']!==0||($s['mode']&0022))$ok=false;}$exists=file_exists($p)||is_link($p);$s=$exists?lstat($p):null;$contents=$exists&&is_dir($p)&&!is_link($p)?array_values(array_diff(scandir($p),['.','..'])):[];$valid=!$exists||(is_dir($p)&&!is_link($p)&&realpath($p)===$p&&$s['uid']===0&&$s['gid']===0&&($s['mode']&07777)===0700&&$contents===[]);$v=['path'=>$p,'exists'=>$exists,'is_directory'=>is_dir($p),'link'=>is_link($p),'owner_uid'=>$s['uid']??null,'owner_gid'=>$s['gid']??null,'mode'=>$s?decoct($s['mode']&07777):null,'contents'=>$contents,'parents'=>$parents,'accepted'=>$ok&&$valid];echo "\nW15R1|__RUN__|__TAG__|".base64_encode(json_encode($v))."\n";exit($ok&&$valid?0:3);
'@
 $old=Php-R1 $inspect 'OLD_DIRECTORY';[IO.File]::WriteAllText((Join-Path $evidence 'old-directory-before.json'),($old.data|ConvertTo-Json -Depth 8));if($old.code -ne 0 -or -not$old.data.accepted){throw 'R1 unexpected P2 directory state'}
 if(-not$old.data.exists){$null=Invoke-R1 'sudo -n mkdir -m 0700 /opt/w15/p2-0001' 'CREATE_OLD_DIRECTORY';$old=Php-R1 $inspect 'OLD_DIRECTORY_AFTER_CREATE';if($old.code -ne 0 -or -not$old.data.exists){throw 'R1 old directory creation not verified'}}
 [IO.File]::WriteAllText((Join-Path $evidence 'old-directory-preserved.json'),($old.data|ConvertTo-Json -Depth 8));[Console]::WriteLine('R1 previous directory inspected and preserved; no P2 marker removed')
 $null=Invoke-R1 ("sudo -n test ! -e '$guest' && sudo -n test ! -L '$guest' && sudo -n mkdir -m 0700 '$guest'") 'NEW_DIRECTORY'
 # Deliberately omit acknowledgement for a new technical sentinel, then reconcile by reading it.
 $script:buffer='';Send-R1 ("printf '%s' '$run' | sudo -n tee '$guest/channel-sentinel' >/dev/null`n")
 $sentinel=@'
<?php $p='/opt/w15/p2-r1-0001/channel-sentinel';$s=lstat($p);$v=['exists'=>is_file($p),'link'=>is_link($p),'run_matches'=>file_get_contents($p)==='__RUN__','owner_uid'=>$s['uid'],'mode'=>decoct($s['mode']&07777)];echo "\nW15R1|__RUN__|__TAG__|".base64_encode(json_encode($v))."\n";exit($v['exists']&&!$v['link']&&$v['run_matches']&&$v['owner_uid']===0?0:3);
'@
 $reconciled=Php-R1 $sentinel 'RECOVER_STATE';if($reconciled.code -ne 0){throw 'R1 lost-result state not reconciled'};$proof+=@{test='lost_ack_reconciled_by_read_without_repeating_write';state=$reconciled.data}
 [IO.File]::WriteAllText((Join-Path $evidence 'channel-live-proof.json'),(@{run_id=$run;passed=$true;tests=$proof;SQL_executed=0;payload_transfer_started=$false}|ConvertTo-Json -Depth 8))
 [Console]::WriteLine('R1 live channel passed LF/CRLF, exit, echo/run rejection, timeout and read-only reconciliation')
 $data=[IO.File]::ReadAllBytes($bundle)
 for($offset=0;$offset -lt $data.Length;$offset+=1536){$len=[Math]::Min(1536,$data.Length-$offset);$b64=[Convert]::ToBase64String($data,$offset,$len);$null=Invoke-R1 ("printf '%s' '$b64' | base64 -d | sudo -n tee -a '$guest/payload.tar.gz' >/dev/null") ('CHUNK'+$offset);if($offset%15360 -eq 0){[Console]::WriteLine('R1 payload transfer '+$offset+'/'+$data.Length)}}
 $hash=$review.archive_sha256;$null=Invoke-R1 ("printf '%s\n' '$hash  $guest/payload.tar.gz' | sudo -n sha256sum --check --status && sudo -n tar -xzf '$guest/payload.tar.gz' -C '$guest' --no-same-owner --no-same-permissions") 'PAYLOAD'
 [Console]::WriteLine('R1 payload hash verified; entering fresh SQL preflight')
 $command="sudo -n /bin/bash '$guest/w15-p2-guest.sh' | while IFS= read -r w15_r1_line; do case "+'"$w15_r1_line"'+" in P2\|*) printf 'W15R1|$run|INSTALL|%s\n' "+'"$w15_r1_line"'+";; *) printf '%s\n' "+'"$w15_r1_line"'+";; esac; done"
 $out=Invoke-R1 $command 'COMMAND_DONE' 900 -1
 $public=@([regex]::Matches($out.text,('(?m)^W15R1\|'+[regex]::Escape($run)+'\|INSTALL\|[^\r\n]+'))|ForEach-Object {$_.Value})
 [IO.File]::WriteAllText((Join-Path $evidence 'execution-public.json'),(@{exit_code=$out.value;run_id=$run;markers=$public}|ConvertTo-Json))
 $script:buffer='';Send-R1 ("sudo -n tar --exclude=./result-public.tar.gz --exclude=./payload.tar.gz -czf '$guest/result-public.tar.gz' -C '$guest' . && printf '\nW15R1|$run|EXPORT|' && sudo -n base64 -w 0 '$guest/result-public.tar.gz' && printf '\n'`n")
 $export=Wait-R1 'EXPORT' 120 $true;$destination=Join-Path $evidence 'guest-public.tar.gz';if(Test-Path -LiteralPath $destination){throw 'R1 export already exists'};[IO.File]::WriteAllBytes($destination,[Convert]::FromBase64String($export.value));[Console]::WriteLine('R1 guest public evidence captured')
 $null=Invoke-R1 ("stty '$ttyState'") 'TTY_RESTORE';$ttyState=$null
 $script:buffer='';Send-R1 "exit`n";Wait-R1Raw 'login:' 30
}catch{[IO.File]::WriteAllText((Join-Path $evidence 'host-error.json'),(@{utc=[DateTime]::UtcNow.ToString('o');run_id=$run;error=$_.Exception.Message;operations_repeated=$false}|ConvertTo-Json));throw}
finally{
 if($null -ne $pipe){$pipe.Dispose()};$script:buffer=$null;$password=$null
 $info=Info-R1;if($info -notmatch 'VMState="poweroff"'){
  & $vbox controlvm $vm acpipowerbutton;if($LASTEXITCODE -ne 0){throw 'R1 graceful shutdown request'};$off=$false
  foreach($i in 1..120){Start-Sleep -Seconds 1;$info=Info-R1;if($info -match 'VMState="poweroff"'){$off=$true;break};if($i%20 -eq 0){[Console]::WriteLine('R1 graceful shutdown wait '+$i+'s')}};if(-not$off){throw 'R1 VM not orderly off; no forced poweroff'}
 }
 & $vbox modifyvm $vm --uart1 off --uart-mode1 disconnected;if($LASTEXITCODE -ne 0){throw 'R1 UART closure'};$final=Info-R1
 if($final -notmatch 'VMState="poweroff"' -or $final -notmatch 'uart1="off"'){throw 'R1 unsafe final state'}
 $afterOthers=@(& $vbox list vms|Where-Object {$_ -notmatch [regex]::Escape($vm)});if(Compare-Object ($others|Sort-Object) ($afterOthers|Sort-Object)){throw 'Other VM registrations changed'}
 [IO.File]::WriteAllText((Join-Path $evidence 'vm-after.txt'),$final);[Console]::WriteLine('R1 VM off, no NIC/ISO/published ports; UART disconnected; previous VM registrations preserved')
}
