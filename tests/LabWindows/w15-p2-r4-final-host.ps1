$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$evidence=Join-Path $repo 'docs\lab-w15-p2-r4';$dest=Join-Path $evidence 'vm-final-observed.txt'
if(Test-Path -LiteralPath $dest){throw 'R4 final observation already recorded'}
$s=(& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo 54302c6b-b278-4411-aa44-07b6283e9a90 --machinereadable)-join "`n"
if($LASTEXITCODE -ne 0 -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R4 final identity mismatch'}
[IO.File]::WriteAllText($dest,$s)
$v=@{utc=[DateTime]::UtcNow.ToString('o');VM_UUID='54302c6b-b278-4411-aa44-07b6283e9a90';state=([regex]::Match($s,'(?m)^VMState="([^"]+)"')).Groups[1].Value;NIC_none_count=([regex]::Matches($s,'(?m)^nic[1-8]="none"\r?$')).Count;only_read_operations=$true;UART_not_reconfigured=$true}
[IO.File]::WriteAllText((Join-Path $evidence 'final-host-observation.json'),($v|ConvertTo-Json));$v|ConvertTo-Json
