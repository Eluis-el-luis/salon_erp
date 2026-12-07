$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r7';$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$dest=Join-Path $dir 'final-host.json';if(Test-Path -LiteralPath $dest){throw 'R7 final observation already recorded'}
$s=(& $vbox showvminfo $vm --machinereadable)-join "`n"
if($LASTEXITCODE -ne 0 -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R7 final identity mismatch'}
[IO.File]::WriteAllText((Join-Path $dir 'vm-final.txt'),$s)
$procs=@(Get-CimInstance Win32_Process -Filter "Name='VBoxHeadless.exe' OR Name='VirtualBoxVM.exe'"|Where-Object {$_.CommandLine -and $_.CommandLine.Contains($vm)}|ForEach-Object {@{pid=$_.ProcessId;ppid=$_.ParentProcessId;exe=$_.ExecutablePath;UUID_bound=$true}})
$path='E:\salon-lab-w15\vm\salon-demo-w15-p0\Logs\VBox.log'
$lines=@(Get-Content -LiteralPath $path -Tail 2000)
$selected=@($lines|Where-Object {$_ -match 'Power|power|Changing the VM state|Guest requests|ACPI|VMMDev: Guest Log|VERR_|ERROR|Error|Assert|Guru|Terminat'}|Select-Object -Last 100)
[IO.File]::WriteAllText((Join-Path $dir 'VBox.log.final-bounded.txt'),($selected -join "`n"))
$state=([regex]::Match($s,'(?m)^VMState="([^"]+)"')).Groups[1].Value
$changed=([regex]::Match($s,'(?m)^VMStateChangeTime="([^"]+)"')).Groups[1].Value
$v=@{utc=[DateTime]::UtcNow.ToString('o');VM_UUID=$vm;state=$state;state_changed=$changed;remaining_UUID_bound_processes=$procs;NIC_none_count=([regex]::Matches($s,'(?m)^nic[1-8]="none"\r?$')).Count;UART_unchanged_not_removed=$true;power_actions_R7=0;keyboard_input_sent=$false;SQL_connections=0;no_restart=$true}
[IO.File]::WriteAllText($dest,($v|ConvertTo-Json -Depth 8));$v|ConvertTo-Json -Depth 8
