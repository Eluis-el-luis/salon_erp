$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r2';$run=(Get-Content -LiteralPath (Join-Path $dir 'authorization.json') -Raw|ConvertFrom-Json).run_id
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe';$pipe=$null;$buffer='';$pending=$null;$bytes=New-Object byte[] 8192
function Send-Close([string]$s){$b=[Text.Encoding]::UTF8.GetBytes($s);for($i=0;$i -lt $b.Length;$i+=32){$n=[Math]::Min(32,$b.Length-$i);$pipe.Write($b,$i,$n);$pipe.Flush();[Threading.Thread]::Sleep(5)}}
function Wait-Close([string]$pattern,[int]$seconds){$watch=[Diagnostics.Stopwatch]::StartNew();while($watch.Elapsed.TotalSeconds -lt $seconds){if($script:buffer -match $pattern){return};if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($bytes,0,$bytes.Length)};if($script:pending.Wait(500)){$n=$script:pending.Result;$script:pending=$null;if($n -eq 0){return};$script:buffer+=[Text.Encoding]::UTF8.GetString($bytes,0,$n)}};throw 'R2 close response timeout; no raw authentication retained'}
$info=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($info -notmatch 'name="salon-demo-w15-p0"' -or $info -notmatch 'VMState="running"' -or ([regex]::Matches($info,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8){throw 'R2 close target state'}
# Reattach only the previously accredited UART backend after a disconnected client.
& $vbox controlvm $vm changeuartmode1 disconnected;if($LASTEXITCODE -ne 0){throw 'Own UART backend disconnect'}
& $vbox controlvm $vm changeuartmode1 server '\\.\pipe\salon-w15-54302c6b-maint';if($LASTEXITCODE -ne 0){throw 'Own UART backend restore'}
try{
 $pipe=New-Object IO.Pipes.NamedPipeClientStream('.', 'salon-w15-54302c6b-maint',[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous);$pipe.Connect(30000)
 Add-Type @'
using System;using System.Runtime.InteropServices;public static class W15R2ClosePID{[DllImport("kernel32.dll",SetLastError=true)]public static extern bool GetNamedPipeServerProcessId(IntPtr h,out uint p);}
'@
 [uint32]$id=0;if(-not[W15R2ClosePID]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$id)){throw 'R2 close pipe PID'};$p=Get-CimInstance Win32_Process -Filter "ProcessId=$id";if($p.ExecutablePath -notlike 'C:\Program Files\Oracle\VirtualBox\*' -or $p.CommandLine -notlike "*$vm*"){throw 'R2 close pipe wrong VM'}
 Send-Close (([char]3)+"`n");Wait-Close 'login:|w15prov@salon-w15[^\r\n]*\$' 30
 if($script:buffer -match 'login:'){$script:buffer='';Send-Close "w15prov`n";Wait-Close '[Pp]assword:' 30;$script:buffer='';$password=[IO.File]::ReadAllText('E:\salon-lab-w15\private\w15prov.pass');Send-Close ($password+"`n");$password=$null;Wait-Close 'w15prov@salon-w15[^\r\n]*\$' 30}
 $script:buffer='';Send-Close ('sudo -n /bin/systemctl poweroff --no-block; w15_r2_close_rc=$?; printf ''\nW15R1|'+$run+'|GUEST_POWEROFF|%s\n'' "$w15_r2_close_rc"'+"`n")
 Wait-Close ('(?m)^W15R1\|'+[regex]::Escape($run)+'\|GUEST_POWEROFF\|[0-9]+\r?\n') 30
 $match=[regex]::Match($script:buffer,('(?m)^W15R1\|'+[regex]::Escape($run)+'\|GUEST_POWEROFF\|([0-9]+)\r?\n'));$code=if($match.Success){$match.Groups[1].Value}else{'EOF_DURING_ORDERLY_SHUTDOWN'}
 [IO.File]::WriteAllText((Join-Path $dir 'orderly-close-recovery.json'),(@{run_id=$run;reason='ACPI acknowledgement did not produce poweroff within 120 seconds';method='Authenticated sudo systemctl poweroff --no-block; no force';exit_code=$code;server_pid=$id;SQL_executed=0}|ConvertTo-Json));[Console]::WriteLine('R2 direct guest orderly poweroff requested; no force, no SQL')
}finally{if($null -ne $pipe){$pipe.Dispose()};$script:buffer=$null;$password=$null}
$off=$false
foreach($i in 1..120){Start-Sleep -Seconds 1;$info=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($info -match 'VMState="poweroff"'){$off=$true;break};if($i%20 -eq 0){[Console]::WriteLine('R2 guest shutdown wait '+$i+'s')}}
if(-not$off){throw 'R2 guest orderly shutdown incomplete; no forced poweroff'}
& $vbox modifyvm $vm --uart1 off --uart-mode1 disconnected;if($LASTEXITCODE -ne 0){throw 'R2 close UART'}
$info=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($info -notmatch 'VMState="poweroff"' -or $info -notmatch 'uart1="off"'){throw 'R2 close final state'}
[IO.File]::WriteAllText((Join-Path $dir 'vm-after-recovered.txt'),$info);[Console]::WriteLine('R2 first attempt now orderly off and UART disconnected')
