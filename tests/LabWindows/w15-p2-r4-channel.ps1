$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$evidence=Join-Path $repo 'docs\lab-w15-p2-r4';$vm='54302c6b-b278-4411-aa44-07b6283e9a90'
$auth=Get-Content -LiteralPath (Join-Path $evidence 'authorization.json') -Raw|ConvertFrom-Json
$dest=Join-Path $evidence 'existing-channel.json';if(Test-Path -LiteralPath $dest){throw 'R4 existing channel probe already attempted'}
$info=(& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo $vm --machinereadable)-join "`n"
if($LASTEXITCODE -ne 0 -or $info -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $info -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R4 channel target mismatch'}
$out=@{run_id=$auth.run_id;utc=[DateTime]::UtcNow.ToString('o');VM_action=$false;SQL=$false;credentials_read=$false;backend_rebuilt=$false;guest_commands_sent=0;bytes_sent=0;status='NOT_ATTEMPTED'}
$pipe=$null;$buffer='';$pending=$null;$bytes=New-Object byte[] 4096
try{
 if($info -notmatch 'VMState="running"'){$out.status='OMITTED_VM_NOT_RUNNING'}
 elseif($info -notmatch 'uartmode1="server,\\\\.\\pipe\\salon-w15-54302c6b-maint"'){$out.status='OMITTED_EXISTING_BACKEND_NOT_ACCREDITED'}
 else{
  $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', 'salon-w15-54302c6b-maint',[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous)
  $pipe.Connect(1500)
  Add-Type @'
using System;using System.Runtime.InteropServices;public static class W15R4PipeIdentity{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
  [uint32]$server=0;if(-not[W15R4PipeIdentity]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$server)){throw 'Cannot identify existing pipe server'}
  $process=Get-CimInstance Win32_Process -Filter "ProcessId=$server"
  if(-not$process -or $process.ExecutablePath -ne 'C:\Program Files\Oracle\VirtualBox\VBoxHeadless.exe' -or -not$process.CommandLine.Contains($vm)){throw 'Pipe not owned by accredited VM process'}
  $out.server_pid=$server;$out.endpoint_accredited=$true
  # One empty line solicits an existing terminal prompt. No Ctrl-C, login, password or shell command.
  $pipe.WriteByte(10);$pipe.Flush();$out.bytes_sent=1
  $watch=[Diagnostics.Stopwatch]::StartNew()
  while($watch.Elapsed.TotalSeconds -lt 5){
   if($null -eq $pending){$pending=$pipe.ReadAsync($bytes,0,$bytes.Length)}
   if($pending.Wait(100)){$n=$pending.Result;$pending=$null;if($n -eq 0){$out.EOF=$true;break};$buffer+=[Text.Encoding]::UTF8.GetString($bytes,0,$n);if($buffer.Length -gt 8192){$buffer=$buffer.Substring($buffer.Length-8192)}}
  }
  $out.elapsed_seconds=$watch.Elapsed.TotalSeconds;$out.received_characters=$buffer.Length
  $out.fresh_prompt_observed=$buffer -match 'w15prov@salon-w15[^\r\n]*\$|salon-w15 login:'
  $out.status=if($out.fresh_prompt_observed){'PROMPT_OBSERVED_NO_AUTHENTICATION_OR_COMMAND_EXECUTED'}else{'NO_RELIABLE_FRESH_PROMPT_GUEST_READS_OMITTED'}
  $out.sanitized_tail=[regex]::Replace([regex]::Replace($buffer,'(?i)((?:password|passwd|secret|token|pin)\s*[:=]\s*)\S+','$1<REDACTED>'),'[\x00-\x1f\x7f]',{param($m) '<0x'+([int][char]$m.Value[0]).ToString('X2')+'>'})
 }
}catch{$out.status='UNAVAILABLE_OR_UNACCREDITED';$out.error=$_.Exception.Message}
finally{if($null -ne $pipe){$pipe.Dispose()};$out.client_closed=$true;[IO.File]::WriteAllText($dest,($out|ConvertTo-Json -Depth 10))}
$out|ConvertTo-Json -Depth 10
