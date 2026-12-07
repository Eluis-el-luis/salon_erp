$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r7';$vm='54302c6b-b278-4411-aa44-07b6283e9a90'
$a=Get-Content -LiteralPath (Join-Path $dir 'authorization.json') -Raw|ConvertFrom-Json;$run=$a.run_id
$dest=Join-Path $dir 'channel-result.json';if(Test-Path -LiteralPath $dest){throw 'R7 channel already inspected'}
$s=(& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo $vm --machinereadable)-join "`n"
if($LASTEXITCODE -ne 0 -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R7 target mismatch'}
$out=@{run_id=$run;utc=[DateTime]::UtcNow.ToString('o');credentials_read=$false;backend_changed=$false;SQL_connections=0;guest_commands_sent=0;blank_probe_bytes=0;status='NOT_ATTEMPTED';R6_PHP='UNKNOWN'}
$pipe=$null;$script:buffer='';$script:pending=$null;$script:bytes=New-Object byte[] 8192;$script:seq=0
function Save7([string]$name,$v){[IO.File]::WriteAllText((Join-Path $dir $name),($v|ConvertTo-Json -Depth 15))}
function Pump7 {
 if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($script:bytes,0,$script:bytes.Length)}
 if($script:pending.Wait(100)){$n=$script:pending.Result;$script:pending=$null;if($n -eq 0){throw 'R7 serial EOF'};$script:buffer+=[Text.Encoding]::UTF8.GetString($script:bytes,0,$n);if($script:buffer.Length -gt 65536){throw 'R7 bounded response exceeded'}}
}
function Wait7([int]$seconds){$clock=[Diagnostics.Stopwatch]::StartNew();while($clock.Elapsed.TotalSeconds -lt $seconds){Pump7}}
function Read7([string]$tag,[string]$fixedCommand){
 $script:seq++;$out.guest_commands_sent++
 Save7 ('guest-'+$script:seq+'-before.json') @{run_id=$run;tag=$tag;utc=[DateTime]::UtcNow.ToString('o');command=$fixedCommand;scope='FIXED_BRIEF_READ_NO_R6_PROCESS_REPLAY'}
 $body='(set -o pipefail; r7_out=$('+ $fixedCommand+' 2>&1); r7_rc=$?; r7_b64=$(printf ''%s'' "$r7_out" | base64 -w0); printf ''\nW15R1|'+$run+'|'+$tag+'_DATA|%s\nW15R1|'+$run+'|'+$tag+'_ACK|%s\n'' "$r7_b64" "$r7_rc")'
 $script:buffer='';$bytes=[Text.Encoding]::UTF8.GetBytes($body+"`n");$pipe.Write($bytes,0,$bytes.Length);$pipe.Flush()
 $clock=[Diagnostics.Stopwatch]::StartNew();$ack=$null
 while($clock.Elapsed.TotalSeconds -lt 8){$ack=Read-W15R1Marker $script:buffer $run ($tag+'_ACK');if($ack){break};Pump7}
 if(-not$ack){Save7 ('guest-'+$script:seq+'-after.json') @{run_id=$run;tag=$tag;status='NO_ACK_UNCERTAIN';operation_repeated=$false};throw 'R7 read command without response; stopping guest interaction'}
 $frame=Read-W15R1Marker $script:buffer $run ($tag+'_DATA') $true
 if(-not$frame){throw 'R7 data frame absent'}
 $bytes=[Convert]::FromBase64String($frame.value);if([Convert]::ToBase64String($bytes) -ne $frame.value){throw 'R7 noncanonical data'}
 $utf=New-Object Text.UTF8Encoding($false,$true);$value=$utf.GetString($bytes);if($value.Length -gt 16000){throw 'R7 data size exceeded'}
 $result=@{run_id=$run;tag=$tag;status='OBSERVED';exit_code=[int]$ack.value;value=$value;elapsed_seconds=$clock.Elapsed.TotalSeconds}
 Save7 ('guest-'+$script:seq+'-after.json') $result;return $result
}
try{
 if($s -notmatch 'VMState="running"'){$out.status='OMITTED_VM_NOT_RUNNING'}
 elseif(-not$s.Contains('uartmode1="server,\\.\pipe\salon-w15-54302c6b-maint"')){$out.status='OMITTED_UNEXPECTED_BACKEND'}
 else{
  $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', 'salon-w15-54302c6b-maint',[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous);$pipe.Connect(1500)
  Add-Type @'
using System;using System.Runtime.InteropServices;public static class W15R7Pipe{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
  [uint32]$pid7=0;if(-not[W15R7Pipe]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$pid7)){throw 'R7 pipe server unknown'}
  $proc=Get-CimInstance Win32_Process -Filter "ProcessId=$pid7"
  if(-not$proc -or $proc.ExecutablePath -ne 'C:\Program Files\Oracle\VirtualBox\VBoxHeadless.exe' -or -not$proc.CommandLine.Contains($vm)){throw 'R7 pipe process identity mismatch'}
  $out.server_pid=$pid7;$out.endpoint_accredited=$true
  Wait7 3;$out.passive_characters=$script:buffer.Length
  # Never interrupt a potentially pending diagnostic. One empty line is not a collector replay.
  $pipe.WriteByte(10);$pipe.Flush();$out.blank_probe_bytes=1;Wait7 5
  $out.observed_characters=$script:buffer.Length
  $out.fresh_shell_prompt=$script:buffer -match 'w15prov@salon-w15[^\r\n]*\$'
  $out.login_prompt=$script:buffer -match 'salon-w15 login:'
  if(-not$out.fresh_shell_prompt){$out.status='NO_RELIABLE_EXISTING_SHELL_GUEST_READS_OMITTED'}
  else{
   $alive=Read7 'ALIVE' '/usr/bin/timeout 3s /usr/bin/hostname'
   if($alive.exit_code -ne 0 -or $alive.value.Trim() -ne 'salon-w15'){throw 'R7 guest identity not confirmed'}
   $out.status='BRIEF_READS_OBSERVED'
   $boot=Read7 'BOOT' '/usr/bin/timeout 3s /usr/bin/head -c 80 /proc/sys/kernel/random/boot_id'
   $out.boot_id=$boot.value.Trim()
   $null=Read7 'UPTIME' '/usr/bin/timeout 3s /usr/bin/head -c 100 /proc/uptime'
   $null=Read7 'SYSTEMD' '/usr/bin/timeout 3s /usr/bin/systemctl is-system-running'
   $service=Read7 'MYSQL_SERVICE' '/usr/bin/timeout 3s /usr/bin/systemctl show w15-mysql.service -p MainPID -p ActiveState -p SubState -p Result'
   $null=Read7 'JOBS' '/usr/bin/timeout 3s /usr/bin/systemctl list-jobs --no-pager --plain'
   $null=Read7 'PROCESS_CENSUS' 'sudo -n /usr/bin/timeout 3s /usr/bin/ps -eo pid=,ppid=,sid=,tty=,lstart=,stat=,comm='
   $out.R6_PHP='CENSUS_REQUIRES_REVIEW_NO_R6_PID_OR_START_TOKEN_WAS_SAVED'
   $null=Read7 'KERNEL' 'sudo -n /usr/bin/timeout 3s /usr/bin/journalctl -b 0 -k -p warning --no-pager -n 25'
  }
  # Do not retain raw console/authentication transcripts or R6 source buffers.
  $out.buffer_diagnostics_only=@{characters=$script:buffer.Length;raw_retained=$false}
 }
}catch{$out.status='BLOCKED_GUEST_INTERACTIONS_STOPPED';$out.error=$_.Exception.Message;$out.operations_repeated=$false}
finally{if($pipe){$pipe.Dispose()};$script:buffer=$null;$out.client_closed=$true;Save7 'channel-result.json' $out}
$out|ConvertTo-Json -Depth 12
