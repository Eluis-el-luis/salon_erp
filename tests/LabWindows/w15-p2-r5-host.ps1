$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$evidence=Join-Path $repo 'docs\lab-w15-p2-r5'
$auth=Get-Content -LiteralPath (Join-Path $evidence 'authorization.json') -Raw|ConvertFrom-Json
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
if($auth.VM_UUID -ne $vm -or $auth.run_id -notmatch '^P2R5-[A-F0-9]{32}$'){throw 'R5 identity contract'}
$marker=Join-Path $evidence 'host-observation-started.json';if(Test-Path -LiteralPath $marker){throw 'R5 no automatic repeat'}
function Save-R5([string]$name,$value){[IO.File]::WriteAllText((Join-Path $evidence $name),($value|ConvertTo-Json -Depth 18))}
function Info-R5 {
 $s=(& $vbox showvminfo $vm --machinereadable)-join "`n";if($LASTEXITCODE -ne 0){throw 'VM metadata query failed'}
 if($s -notmatch 'name="salon-demo-w15-p0"' -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R5 wrong VM or VDI'}
 if(([regex]::Matches($s,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $s -match 'SharedFolderName|Forwarding\(' -or $s -notmatch '"W15-SATA-1-0"="none"' -or $s -notmatch '"W15-SATA-2-0"="none"'){throw 'R5 isolation discrepancy'}
 return $s
}
$before=Info-R5
if((Get-FileHash -LiteralPath $vbox -Algorithm SHA256).Hash.ToLowerInvariant() -ne '8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456'){throw 'VBox binary drift'}
Save-R5 'host-observation-started.json' @{run_id=$auth.run_id;utc=[DateTime]::UtcNow.ToString('o');no_VM_action=$true}
[IO.File]::WriteAllText((Join-Path $evidence 'vm-before.txt'),$before)
$os=Get-CimInstance Win32_OperatingSystem;$cpu=Get-CimInstance Win32_Processor
Save-R5 'host-resources.json' @{utc=[DateTime]::UtcNow.ToString('o');total_memory_KiB=$os.TotalVisibleMemorySize;free_memory_KiB=$os.FreePhysicalMemory;last_host_boot=$os.LastBootUpTime.ToUniversalTime().ToString('o');CPU=@($cpu|Select-Object Name,NumberOfCores,NumberOfLogicalProcessors,LoadPercentage,VirtualizationFirmwareEnabled,VMMonitorModeExtensions);hypervisor_present=(Get-CimInstance Win32_ComputerSystem).HypervisorPresent}
# Command lines examined only to select this UUID; no unrelated command lines are retained.
$all=@(Get-CimInstance Win32_Process -Filter "Name='VBoxHeadless.exe' OR Name='VirtualBoxVM.exe' OR Name='VBoxSVC.exe' OR Name='VirtualBox.exe'")
$owned=@($all|Where-Object {$_.CommandLine -and $_.CommandLine.Contains($vm)})
$rows=@();foreach($p in $owned){$owner=Invoke-CimMethod -InputObject $p -MethodName GetOwner -ErrorAction SilentlyContinue;$rows+=@{pid=$p.ProcessId;ppid=$p.ParentProcessId;exe=$p.ExecutablePath;creation=$p.CreationDate.ToUniversalTime().ToString('o');binding='VM UUID present in process command line';owner_return=$owner.ReturnValue;owner_domain=$owner.Domain;owner_user=$owner.User;command_line_not_retained=$true}}
$ancestors=@();$seen=@{};foreach($p in $owned){$next=$p.ParentProcessId;foreach($i in 1..5){if($seen.ContainsKey([string]$next)){break};$a=@($all|Where-Object {$_.ProcessId -eq $next})|Select-Object -First 1;if(-not$a){break};$seen[[string]$next]=$true;$ancestors+=@{pid=$a.ProcessId;ppid=$a.ParentProcessId;exe=$a.ExecutablePath;relation='ancestor; may be shared host control service, not exclusive ownership'};$next=$a.ParentProcessId}}
$first=@{};foreach($r in $rows){$p=Get-Process -Id $r.pid -ErrorAction SilentlyContinue;if($p){$first[[string]$r.pid]=@{cpu_s=$p.TotalProcessorTime.TotalSeconds;utc=[DateTime]::UtcNow;working_set=$p.WorkingSet64;private_memory=$p.PrivateMemorySize64;threads=$p.Threads.Count;responding=$p.Responding}}}
Start-Sleep -Seconds 3
$samples=@();foreach($r in $rows){$p=Get-Process -Id $r.pid -ErrorAction SilentlyContinue;$b=$first[[string]$r.pid];if($p -and $b){$seconds=([DateTime]::UtcNow-$b.utc).TotalSeconds;$delta=$p.TotalProcessorTime.TotalSeconds-$b.cpu_s;$samples+=@{pid=$r.pid;elapsed_seconds=$seconds;cpu_delta_seconds=$delta;CPU_percent_one_logical_CPU=100*$delta/$seconds;working_set_bytes=$p.WorkingSet64;private_memory_bytes=$p.PrivateMemorySize64;thread_count=$p.Threads.Count;Responding_property=$p.Responding;Responding_is_not_guest_liveness=$true}}}
Save-R5 'processes.json' @{utc=[DateTime]::UtcNow.ToString('o');VM_bound_processes=$rows;ancestors=$ancestors;samples=$samples;absence_of_process_does_not_prove_clean_MySQL_shutdown=$true}
$logdir='E:\salon-lab-w15\vm\salon-demo-w15-p0\Logs';$logs=@()
foreach($name in @('VBox.log','VBox.log.1','VBox.log.2','VBox.log.3')){
 $path=Join-Path $logdir $name;if(-not(Test-Path -LiteralPath $path)){continue};$item=Get-Item -LiteralPath $path -Force;if($item.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected log path'}
 $stream=[IO.File]::Open($path,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::ReadWrite);try{$cap=2097152;$buf=New-Object byte[] ([int][Math]::Min($cap,$stream.Length));$n=$stream.Read($buf,0,$buf.Length);$txt=[Text.Encoding]::UTF8.GetString($buf,0,$n)}finally{$stream.Dispose()}
 $selected=@($txt -split "`n"|Where-Object {$_ -match 'NEM:|HM:|Hyper-V|WHv|VERR_|ERROR|Error|WARNING|Guest Log|Changing the VM state|VM state|ACPI|Assert|Guru|Log opened|VirtualBox VM'}|Select-Object -Last 180|ForEach-Object {if($_.Length -gt 900){$_.Substring(0,900)+'<TRUNCATED>'}else{$_}})
 [IO.File]::WriteAllText((Join-Path $evidence ($name+'.bounded.txt')),($selected -join "`n"))
 $logs+=@{name=$name;last_write_utc=$item.LastWriteTimeUtc.ToString('o');length_at_open=$item.Length;bytes_read=$n;truncated=$item.Length -gt $cap;selected_lines=$selected.Count;source='Only this VM log; live log may continue appending'}
}
Save-R5 'log-inventory.json' $logs
# Host virtualization events only; unrelated event contents are not retained.
$eventResult=@();$eventError=$null
try{
 $start=[DateTime]::Parse('2026-12-06T08:00:00Z').ToLocalTime()
 $events=Get-WinEvent -FilterHashtable @{LogName='System';StartTime=$start} -MaxEvents 1000 -ErrorAction Stop
 foreach($e in $events){
  if($e.ProviderName -match 'Hyper-V|VirtualBox|VBox'){
   $message=$e.Message;if($message.Length -gt 1800){$message=$message.Substring(0,1800)}
   $eventResult+=@{utc=$e.TimeCreated.ToUniversalTime().ToString('o');provider=$e.ProviderName;id=$e.Id;level=$e.LevelDisplayName;message=$message}
  }
 }
 $eventResult=@($eventResult|Select-Object -First 30)
}catch{$eventError=$_.Exception.Message}
Save-R5 'host-virtualization-events.json' @{events=$eventResult;error=$eventError;bounded_System_log_only=$true;empty_result_is_not_proof_of_absence=$true}
$after=Info-R5;[IO.File]::WriteAllText((Join-Path $evidence 'vm-after-host.txt'),$after)
Save-R5 'host-result.json' @{run_id=$auth.run_id;utc=[DateTime]::UtcNow.ToString('o');state=([regex]::Match($after,'(?m)^VMState="([^"]+)"')).Groups[1].Value;VM_process_count=$rows.Count;no_VM_action=$true;no_guest_or_SQL_action=$true}
Get-Content -LiteralPath (Join-Path $evidence 'host-result.json')
