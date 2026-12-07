$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$repo=Split-Path (Split-Path $PSScriptRoot);$evidence=Join-Path $repo 'docs\lab-w15-p2-r3'
$approval=Get-Content -LiteralPath (Join-Path $evidence 'authorization.json') -Raw|ConvertFrom-Json;$run=$approval.run_id
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$root='E:\salon-lab-w15';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$pipeName='salon-w15-54302c6b-maint'
if($run -notmatch '^P2R3-[A-F0-9]{32}\z' -or $approval.DDL -or $approval.DML -or $approval.GRANT_REVOKE -or $approval.ALTER_USER){throw 'R3 observation-only authorization mismatch'}
$seal=Get-Content -LiteralPath (Join-Path $evidence 'launch-contract.json') -Raw|ConvertFrom-Json
foreach($file in $seal.files.PSObject.Properties){if((Get-FileHash -LiteralPath (Join-Path $repo $file.Name) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $file.Value){throw 'R3 source/contract drift'}}
if((Get-FileHash -LiteralPath $vbox -Algorithm SHA256).Hash.ToLowerInvariant() -ne '8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456'){throw 'R3 VBox binary drift'}
foreach($p in @($root,"$root\vm","$root\vm\salon-demo-w15-p0")){if((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'R3 redirected VM path'}}
function VM-R3 {
 $info=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($LASTEXITCODE -ne 0){throw 'R3 VM query failed'}
 if($info -notmatch 'name="salon-demo-w15-p0"' -or $info -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $info -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R3 VM/VDI identity mismatch'}
 if(([regex]::Matches($info,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $info -match 'SharedFolderName|Forwarding\(' -or $info -notmatch '"W15-SATA-1-0"="none"' -or $info -notmatch '"W15-SATA-2-0"="none"'){throw 'R3 VM isolation mismatch'}
 return $info
}
$before=VM-R3;if($before -notmatch 'VMState="poweroff"' -or $before -notmatch 'uart1="off"'){throw 'R3 VM not off/UART closed'}
$others=@(& $vbox list vms|Where-Object {$_ -notmatch [regex]::Escape($vm)});if($LASTEXITCODE -ne 0){throw 'R3 VM registrations query'}
$marker=Join-Path $evidence 'execution-started.json';if(Test-Path -LiteralPath $marker){throw 'R3 run already attempted; no replay'}
[IO.File]::WriteAllText($marker,(@{utc=[DateTime]::UtcNow.ToString('o');run_id=$run;VM_UUID=$vm;scope='CHANNEL_AND_READ_ONLY_OBSERVATION';previous_VM_registrations=$others}|ConvertTo-Json))
[IO.File]::WriteAllText((Join-Path $evidence 'vm-before.txt'),$before)
$pipe=$null;$script:buffer='';$script:pending=$null;$script:bytes=New-Object byte[] 16384;$script:seq=0;$script:authenticated=$false;$script:ttyOriginal=$null;$script:ttyChanged=$false;$script:approvedMainPid=0;$proof=@();$channelAccepted=$false;$directoryAccepted=$false;$sqlStatus='NOT_ATTEMPTED';$shutdownIssued=$false
function Hash-R3([string]$s){$h=[Security.Cryptography.SHA256]::Create();try{return ([BitConverter]::ToString($h.ComputeHash([Text.Encoding]::UTF8.GetBytes($s)))).Replace('-','').ToLowerInvariant()}finally{$h.Dispose()}}
function Diag-R3 {
 if(-not$script:authenticated){return @{recorded=$false;reason='Authentication buffer never retained'}}
 $s=$script:buffer;if($s.Length -gt 3072){$s=$s.Substring($s.Length-3072)}
 $s=[regex]::Replace($s,'(?i)((?:password|passwd|pin|secret|token|authorization)\s*[:=]\s*)[^\s]+','$1<REDACTED>')
 $s=[regex]::Replace($s,'[A-Za-z0-9+/=]{100,}','<LONG_TOKEN_OR_BASE64_REDACTED>')
 $s=[regex]::Replace($s,'[\x00-\x1f\x7f]',{param($m) '<0x'+([int][char]$m.Value[0]).ToString('X2')+'>'})
 return @{recorded=$true;scope='bounded sanitized post-authentication only';raw_character_count=$script:buffer.Length;raw_sha256=(Hash-R3 $script:buffer);sanitized_tail=$s;redaction='Sensitive labelled values and long tokens/base64 redacted; control bytes shown as hex'}
}
function Record-R3([string]$Tag,[string]$Kind,[hashtable]$Data){
 $script:seq++;$row=@{sequence=$script:seq;utc=[DateTime]::UtcNow.ToString('o');run_id=$run;tag=$Tag;kind=$Kind;data=$Data}
 [IO.File]::AppendAllText((Join-Path $evidence 'commands.jsonl'),(($row|ConvertTo-Json -Depth 12 -Compress)+"`n"))
}
function Send-R3([string]$s){$data=[Text.Encoding]::UTF8.GetBytes($s);for($i=0;$i -lt $data.Length;$i+=32){$count=[Math]::Min(32,$data.Length-$i);$pipe.Write($data,$i,$count);$pipe.Flush();[Threading.Thread]::Sleep(5)}}
function Pump-R3 {
 if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($script:bytes,0,$script:bytes.Length)}
 if($script:pending.Wait(250)){$count=$script:pending.Result;$script:pending=$null;if($count -eq 0){throw 'R3 private serial EOF'};$script:buffer+=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count)}
}
function WaitRaw-R3([string]$Pattern,[int]$Seconds){$w=[Diagnostics.Stopwatch]::StartNew();$last=0;while($w.Elapsed.TotalSeconds -lt $Seconds){if($script:buffer -match $Pattern){return};Pump-R3;if($w.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('R3 bounded authentication/closure wait '+[int]$w.Elapsed.TotalSeconds+'s');$last=$w.Elapsed.TotalSeconds}};throw 'R3 private authentication/closure timeout'}
function Wait-R3([string]$Tag,[int]$Seconds=30,[bool]$Data=$false,[bool]$AllowTimeout=$false){
 $w=[Diagnostics.Stopwatch]::StartNew();while($w.Elapsed.TotalSeconds -lt $Seconds){$m=Read-W15R1Marker $script:buffer $run $Tag $Data;if($null -ne $m){return $m};Pump-R3}
 if($AllowTimeout){return $null};throw ('R3 missing/incomplete acknowledgement '+$Tag)
}
function Invoke-R3([string]$Command,[string]$Tag,[int]$Expected=0,[int]$Seconds=30,[bool]$PersistShellMemory=$false){
 $null=Get-W15R1Pattern $run $Tag;Record-R3 $Tag 'intent' @{command_sha256=(Hash-R3 $Command);command_characters=$Command.Length;effects='read/printf/memory or reversible terminal setting only'}
 $body=if($PersistShellMemory){'set -o pipefail; '+$Command}else{'(set -o pipefail; '+$Command+')'}
 $line=$body+'; w15_r3_rc=$?; printf ''\nW15R1|'+$run+'|'+$Tag+'|%s\n'' "$w15_r3_rc"'
 if($line.Length -gt 3500){throw 'R3 canonical terminal line bound'}
 $script:buffer='';Send-R3 ($line+"`n")
 try{$ack=Wait-R3 $Tag $Seconds;Record-R3 $Tag 'acknowledged' @{exit_code=[int]$ack.value;ending=$(if($ack.ending -eq "`r`n"){'CRLF'}else{'LF'});unique=$true;diagnostic=(Diag-R3)};if($Expected -ge 0 -and [int]$ack.value -ne $Expected){throw ('R3 exit '+$ack.value+' for '+$Tag)};return @{value=[int]$ack.value;text=$script:buffer;ending=$ack.ending}}
 catch{Record-R3 $Tag 'error' @{message=$_.Exception.Message;type=$_.Exception.GetType().FullName;diagnostic=(Diag-R3);operation_repeated=$false};throw}
}
function RootRead-R3([string]$File,[string]$Tag,[bool]$Sql=$false){
 if($File -notin @('w15-p2-r3-health.php','w15-p2-r3-observe.php') -or ($Sql -and $File -ne 'w15-p2-r3-observe.php')){throw 'R3 root-read source outside allowlist'}
 $path=Join-Path $PSScriptRoot $File;$relative='tests/LabWindows/'+$File
 if((Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ne $seal.files.PSObject.Properties[$relative].Value){throw 'R3 read source changed after preflight'}
 $source=[IO.File]::ReadAllText($path).Replace('__RUN__',$run).Replace('__DATA_TAG__',$Tag+'_DATA').Replace('__EXPECTED_PID__',[string]$script:approvedMainPid);$expectedHash=Hash-R3 $source;$b64=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($source))
 $null=Invoke-R3 "w15_r3_php64=''" ($Tag+'_MEMORY_INIT') 0 30 $true
 for($offset=0;$offset -lt $b64.Length;$offset+=1536){$part=$b64.Substring($offset,[Math]::Min(1536,$b64.Length-$offset));$null=Invoke-R3 ('w15_r3_php64=$w15_r3_php64'+"'$part'") ($Tag+'_MEMORY_'+$offset) 0 30 $true}
 $hashCommand='w15_r3_h=$(printf ''%s'' "$w15_r3_php64" | base64 -d | sha256sum) && w15_r3_h=${w15_r3_h%% *} && printf ''\nW15R1|'+$run+'|'+$Tag+'_HASH_DATA|%s\n'' "$(printf ''%s'' "$w15_r3_h" | base64 -w 0)"'
 $hashAck=Invoke-R3 $hashCommand ($Tag+'_HASH_ACK');$frame=Read-W15R1Marker $hashAck.text $run ($Tag+'_HASH_DATA') $true;if($null -eq $frame){throw 'R3 read-only source hash missing'};$decoded=[Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($frame.value));if($decoded -ne $expectedHash){throw 'R3 read-only source integrity mismatch'}
 $php='/usr/bin/php8.3 -n -d extension=posix.so';if($Sql){$php+=' -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so'}
 $cmd='printf ''%s'' "$w15_r3_php64" | base64 -d | sudo -n '+$php
 if($Sql){$cmd='w15_r3_pid=$(systemctl show w15-mysql.service -p MainPID --value) && test "$w15_r3_pid" = '+$script:approvedMainPid+' && printf ''%s'' "$w15_r3_php64" | base64 -d | sudo -n nsenter --target "$w15_r3_pid" --net '+$php}
 $ack=Invoke-R3 $cmd ($Tag+'_ACK') -1 90;$frame=Read-W15R1Marker $ack.text $run ($Tag+'_DATA') $true
 if($null -eq $frame){if($Sql -and $ack.value -ne 0){return @{code=$ack.value;data=@{status='OMITTED_ACCESS_OR_INFRASTRUCTURE';writes_executed=0;source_sha256=$expectedHash}}};throw 'R3 typed read response absent'}
 $bytes=[Convert]::FromBase64String($frame.value);$utf8=New-Object Text.UTF8Encoding($false,$true);$json=$utf8.GetString($bytes);if([Convert]::ToBase64String($utf8.GetBytes($json)) -ne $frame.value){throw 'R3 noncanonical Base64 observation'}
 $value=$json|ConvertFrom-Json;Record-R3 $Tag 'observation_decoded' @{source_file=$File;source_sha256=$expectedHash;data_sha256=(Hash-R3 $json);exit_code=$ack.value;guest_files_created=0}
 return @{code=$ack.value;data=$value}
}
try{
 & $vbox modifyvm $vm --uart1 0x3f8 4 --uart-mode1 server "\\.\pipe\$pipeName";if($LASTEXITCODE -ne 0){throw 'R3 maintenance UART enable'}
 & $vbox startvm $vm --type headless;if($LASTEXITCODE -ne 0){throw 'R3 own VM start'}
 $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', $pipeName,[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous);$pipe.Connect(30000)
 Add-Type @'
using System;using System.Runtime.InteropServices;public static class W15R3PipeIdentity{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
 [uint32]$serverId=0;if(-not[W15R3PipeIdentity]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$serverId)){throw 'R3 pipe server PID unavailable'}
 $valid=$false;$next=$serverId;$chain=@();foreach($i in 1..5){$p=Get-CimInstance Win32_Process -Filter "ProcessId=$next";if(-not$p -or $p.ExecutablePath -notlike 'C:\Program Files\Oracle\VirtualBox\*'){break};$chain+=@{pid=$p.ProcessId;ppid=$p.ParentProcessId;executable=$p.ExecutablePath};if($p.CommandLine -like "*$vm*"){$valid=$true};$next=$p.ParentProcessId};if(-not$valid){throw 'R3 pipe belongs to another VM/process'}
 [IO.File]::WriteAllText((Join-Path $evidence 'maintenance-channel.json'),(@{run_id=$run;VM_UUID=$vm;server_pid=$serverId;process_chain=$chain;authentication_transcript_retained=$false}|ConvertTo-Json -Depth 7))
 Send-R3 (([char]3)+"`n");WaitRaw-R3 'login:' 240;$script:buffer='';Send-R3 "w15prov`n";WaitRaw-R3 '[Pp]assword:' 30
 $script:buffer='';$password=[IO.File]::ReadAllText("$root\private\w15prov.pass");Send-R3 ($password+"`n");$password=$null;WaitRaw-R3 'w15prov@salon-w15[^\r\n]*\$' 60;$script:authenticated=$true;$script:buffer=''
 [Console]::WriteLine('R3 authenticated; structured post-auth diagnostics active; SQL writes disabled')
 $null=Invoke-R3 'true' 'INITIAL';$proof+=@{test='true';passed=$true;exit_code=0}
 $tty=Invoke-R3 (Get-W15R1TtyCaptureCommand $run 'TTY_DATA') 'TTY_ACK';$script:ttyOriginal=Read-W15R1TtyState $tty.text $run 'TTY_DATA'
 [IO.File]::WriteAllText((Join-Path $evidence 'tty-capture.json'),(@{run_id=$run;method='R1 corrected Base64 typed capture';valid=$true;state=$script:ttyOriginal;state_sha256=(Hash-R3 $script:ttyOriginal);fields=$script:ttyOriginal.Split(':').Length;source_hash=$seal.files.'tests/LabWindows/W15P2R1Channel.ps1'}|ConvertTo-Json))
 $proof+=@{test='real_tty_base64_strict';passed=$true;state_sha256=(Hash-R3 $script:ttyOriginal)};[Console]::WriteLine('R3 real stty -g captured and validated with typed Base64')
 $null=Invoke-R3 'stty -echo -onlcr' 'TTY_TEMP';$script:ttyChanged=$true
 foreach($kind in @('LF','CRLF')){$term=if($kind -eq 'LF'){'\n'}else{'\r\n'};$command="printf '$term"+"W15R1|$run|$kind|0$term'";$ack=Invoke-R3 $command ($kind+'_DONE');$frame=Read-W15R1Marker $ack.text $run $kind;$ending=if($kind -eq 'LF'){"`n"}else{"`r`n"};if($null -eq $frame -or $frame.ending -ne $ending){throw ('R3 real terminator mismatch '+$kind)};$proof+=@{test=$kind;passed=$true;ending=$kind};Record-R3 $kind 'validated' @{terminator=$kind;unique=$true;exit_code=[int]$frame.value}}
 $null=Invoke-R3 'false' 'KNOWN_ERROR' 1;$proof+=@{test='effective_exit_one';passed=$true;exit_code=1}
 $ack=Invoke-R3 ("printf 'echo> W15R1|$run|ECHO|0\n'") 'ECHO_DONE';if($null -ne (Read-W15R1Marker $ack.text $run 'ECHO')){throw 'R3 echo accepted as result'};$proof+=@{test='echo_rejected';passed=$true}
 $ack=Invoke-R3 "printf '\nW15R1|OTHER-0000000000000000|WRONG_RUN|0\n'" 'WRONG_RUN_DONE';if($null -ne (Read-W15R1Marker $ack.text $run 'WRONG_RUN')){throw 'R3 wrong run accepted'};$proof+=@{test='other_run_rejected';passed=$true}
 $ack=Invoke-R3 ("printf '\nW15R1|$run|DUP|0\nW15R1|$run|DUP|0\n'") 'DUP_DONE';$rejected=$false;try{$null=Read-W15R1Marker $ack.text $run 'DUP'}catch{if($_.Exception.Message -like 'Duplicate channel acknowledgement*'){$rejected=$true}else{throw}};if(-not$rejected){throw 'R3 duplicate accepted'};$proof+=@{test='duplicate_rejected_after_barrier';passed=$true}
 $ack=Invoke-R3 ("printf '\nW15R1|$run|TTY_BAD64|A===\n'") 'BAD64_DONE';$rejected=$false;try{$null=Read-W15R1TtyState $ack.text $run 'TTY_BAD64'}catch{$rejected=$true};if(-not$rejected){throw 'R3 invalid Base64 accepted'};$proof+=@{test='invalid_base64_rejected';passed=$true}
 foreach($test in @('INCOMPLETE','TIMEOUT')){
  $command=if($test -eq 'INCOMPLETE'){"printf '\nW15R1|$run|INCOMPLETE|0'"}else{"printf '\nR3 no acknowledgement for this deliberate timeout\n'"}
  Record-R3 $test 'intent' @{command_sha256=(Hash-R3 $command);expected='bounded timeout, no operation with side effects'};$script:buffer='';Send-R3 ($command+"`n");$watch=[Diagnostics.Stopwatch]::StartNew();$answer=Wait-R3 $test 2 $false $true;if($null -ne $answer){throw ('R3 '+$test+' unexpectedly accepted')};Record-R3 $test 'expected_rejection' @{elapsed_ms=$watch.ElapsedMilliseconds;diagnostic=(Diag-R3);operation_repeated=$false};$proof+=@{test=$test.ToLowerInvariant()+'_rejected_bounded';passed=$true};$null=Invoke-R3 'true' ('AFTER_'+$test)
 }
 [IO.File]::WriteAllText((Join-Path $evidence 'transport-live-proof.json'),(@{run_id=$run;accepted=$true;tests=$proof;SQL_executed=0}|ConvertTo-Json -Depth 10))
 $channelAccepted=$true
 [IO.File]::WriteAllText((Join-Path $evidence 'channel-live-proof.json'),(@{run_id=$run;accepted=$true;tests=$proof;SQL_writes=0}|ConvertTo-Json -Depth 10))
 [Console]::WriteLine('R3 channel valid; reading service, process, namespace, logs and resources')
 $health=RootRead-R3 'w15-p2-r3-health.php' 'HEALTH'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-start.json'),($health.data|ConvertTo-Json -Depth 22))
 if($health.code -ne 0 -or $health.data.status -ne 'OBSERVED'){throw 'R3 OS diagnostic blocked'}
 if($health.data.ready_for_SQL){
  $script:approvedMainPid=[int]$health.data.process.main_pid
  [Console]::WriteLine('R3 process/socket/listener accredited; fixed SELECT/SHOW catalogue only')
  $sql=RootRead-R3 'w15-p2-r3-observe.php' 'SQL' $true;$sqlStatus=$sql.data.status
  [IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),($sql.data|ConvertTo-Json -Depth 22))
 }else{
  $sqlStatus='OMITTED_SERVICE_PROCESS_OR_LISTENER_UNACCREDITED'
  [IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),(@{status=$sqlStatus;PDO_constructed=$false;SQL_writes=0}|ConvertTo-Json))
 }
 [Console]::WriteLine('R3 capturing final pre-shutdown service health; no MySQL start/restart/repair requested')
 $healthFinal=RootRead-R3 'w15-p2-r3-health.php' 'HEALTH_FINAL'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-before-shutdown.json'),($healthFinal.data|ConvertTo-Json -Depth 22))
 $null=Invoke-R3 ("stty '$script:ttyOriginal'") 'TTY_RESTORE';$script:ttyChanged=$false
 $finalTty=Invoke-R3 (Get-W15R1TtyCaptureCommand $run 'TTY_FINAL_DATA') 'TTY_FINAL_ACK';$restored=Read-W15R1TtyState $finalTty.text $run 'TTY_FINAL_DATA';if($restored -ne $script:ttyOriginal){throw 'R3 terminal original state not restored'};Record-R3 'TTY_FINAL_DATA' 'validated' @{exact_original_restored=$true;state_sha256=(Hash-R3 $restored)}
 # Request shutdown while this authenticated UART is still attached. Do not rely on ACPI alone.
 $shutdownIssued=$true;$shutdown=Invoke-R3 'sudo -n /bin/systemctl poweroff --no-block' 'GUEST_POWEROFF' -1 15
 if($shutdown.value -ne 0){throw 'R3 guest orderly shutdown was rejected'}
 [IO.File]::WriteAllText((Join-Path $evidence 'result.json'),(@{status='READ_ONLY_DIAGNOSTICS_RECORDED';run_id=$run;channel_accepted=$true;directories_accepted=$false;sql_observation=$sqlStatus;TTY_restored=$true;DDL=0;DML=0;GRANT_REVOKE=0;ALTER_USER=0;installer_transferred=$false;future_DDL_requires_separate_authorization=$true}|ConvertTo-Json))
}catch{
 [IO.File]::WriteAllText((Join-Path $evidence 'host-error.json'),(@{utc=[DateTime]::UtcNow.ToString('o');run_id=$run;error=$_.Exception.Message;type=$_.Exception.GetType().FullName;channel_accepted=$channelAccepted;directories_accepted=$directoryAccepted;diagnostic=(Diag-R3);operations_repeated=$false}|ConvertTo-Json -Depth 10));throw
}finally{
 if($script:ttyChanged -and $null -ne $pipe -and $script:ttyOriginal){try{$null=Invoke-R3 ("stty '$script:ttyOriginal'") 'CLEANUP_TTY' 0 10;$script:ttyChanged=$false}catch{[IO.File]::WriteAllText((Join-Path $evidence 'tty-cleanup-error.json'),(@{error=$_.Exception.Message;fallback='Orderly VM shutdown resets private terminal; no persistent terminal configuration changed'}|ConvertTo-Json))}}
 if($script:authenticated -and $null -ne $pipe -and -not$shutdownIssued){$shutdownIssued=$true;try{$null=Invoke-R3 'sudo -n /bin/systemctl poweroff --no-block' 'CLEANUP_POWEROFF' -1 15}catch{Record-R3 'CLEANUP_POWEROFF' 'uncertain' @{message=$_.Exception.Message;repeat=$false}}}
 $clock=[Diagnostics.Stopwatch]::StartNew();$off=$false;$last=0;$serialFailure=$null
 while($clock.Elapsed.TotalSeconds -lt 600){
  $info=VM-R3;if($info -match 'VMState="poweroff"'){$off=$true;break}
  if($null -ne $pipe -and $null -eq $serialFailure){try{Pump-R3}catch{$serialFailure=$_.Exception.Message}}
  else{Start-Sleep -Milliseconds 500}
  if($clock.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('R3 observing single orderly shutdown '+[int]$clock.Elapsed.TotalSeconds+'s');$last=$clock.Elapsed.TotalSeconds}
  if($script:buffer.Length -gt 100000){$script:buffer=$script:buffer.Substring($script:buffer.Length-100000)}
 }
 $shutdownDiag=Diag-R3
 # Retain bounded technical shutdown output ONLY after authentication; never password/login transcript.
 $technical='';if($script:authenticated){$technical=$script:buffer;if($technical.Length -gt 48000){$technical=$technical.Substring($technical.Length-48000)};$technical=[regex]::Replace($technical,'(?i)((?:password|passwd|pin|secret|token|authorization)\s*[:=]\s*)[^\s]+','$1<REDACTED>');$technical=[regex]::Replace($technical,'[A-Za-z0-9+/=]{100,}','<LONG_TOKEN_OR_BASE64_REDACTED>')}
 [IO.File]::WriteAllText((Join-Path $evidence 'shutdown-observation.json'),(@{run_id=$run;single_request_issued=$shutdownIssued;poweroff=$off;wait_seconds=$clock.Elapsed.TotalSeconds;serial_error=$serialFailure;diagnostic=$shutdownDiag;technical_post_authentication=$technical;force_used=$false;repeat_request=$false}|ConvertTo-Json -Depth 12))
 if($null -ne $pipe){$pipe.Dispose()};$script:buffer=$null;$password=$null;$script:authenticated=$false
 if(-not$off){[IO.File]::WriteAllText((Join-Path $evidence 'vm-still-running.txt'),$info);throw 'R3 orderly shutdown unconfirmed; stopped without repeat, reset or force; further intervention requires authorization'}
 & $vbox modifyvm $vm --uart1 off --uart-mode1 disconnected;if($LASTEXITCODE -ne 0){throw 'R3 UART closure failed'};$final=VM-R3
 if($final -notmatch 'VMState="poweroff"' -or $final -notmatch 'uart1="off"'){throw 'R3 unsafe final state'}
 $afterOthers=@(& $vbox list vms|Where-Object {$_ -notmatch [regex]::Escape($vm)});if(Compare-Object ($others|Sort-Object) ($afterOthers|Sort-Object)){throw 'R3 other VM registrations changed'}
 [IO.File]::WriteAllText((Join-Path $evidence 'vm-after.txt'),$final);[Console]::WriteLine('R3 VM off, 8 NICs none, ISO absent, UART disconnected; other VM registrations unchanged')
}
