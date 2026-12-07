$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r5'
$a=Get-Content -LiteralPath (Join-Path $dir 'authorization.json') -Raw|ConvertFrom-Json
$vm='54302c6b-b278-4411-aa44-07b6283e9a90';$vbox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$marker=Join-Path $dir 'console-started.json';if(Test-Path -LiteralPath $marker){throw 'R5 no repeated keyboard probe'}
function Read-VM5 {
 $s=(& $vbox showvminfo $vm --machinereadable)-join "`n"
 if($LASTEXITCODE -ne 0 -or $s -notmatch 'UUID="54302c6b-b278-4411-aa44-07b6283e9a90"' -or $s -notmatch '"W15-SATA-ImageUUID-0-0"="a0b32a29-412d-4054-ab7f-725b0b3de13b"'){throw 'R5 wrong VM/VDI'}
 if(([regex]::Matches($s,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $s -match 'SharedFolderName|Forwarding\('){throw 'R5 isolation mismatch'}
 return $s
}
function Save5([string]$name,$v){[IO.File]::WriteAllText((Join-Path $dir $name),($v|ConvertTo-Json -Depth 12))}
$s=Read-VM5
if($s -notmatch 'VMState="running"'){Save5 'console-result.json' @{run_id=$a.run_id;status='OMITTED_VM_NOT_RUNNING';keyboard_input_sent=$false};exit 0}
# Fresh UUID-bound process evidence is mandatory; no PID reused as proof.
$p=@(Get-CimInstance Win32_Process -Filter "Name='VBoxHeadless.exe'"|Where-Object {$_.CommandLine -and $_.CommandLine.Contains($vm)})
if($p.Count -eq 0){throw 'No fresh VM-bound process'}
Save5 'console-started.json' @{run_id=$a.run_id;utc=[DateTime]::UtcNow.ToString('o');VM_UUID=$vm;bound_PIDs=@($p|ForEach-Object {$_.ProcessId});keyboard_plan='one LEFT SHIFT press/release; no text, Enter or commands'}
& $vbox controlvm $vm screenshotpng (Join-Path $dir 'console-before.png');if($LASTEXITCODE -ne 0){throw 'R5 initial screen read failed'}
Save5 'keyboard-intent.json' @{utc=[DateTime]::UtcNow.ToString('o');run_id=$a.run_id;scancodes=@('2a','aa');meaning='LEFT SHIFT make/break only; selected after observing blank screen, safer than submitting unseen input';original_offline_Enter_plan_not_executed=$true;power_action=$false;repeat_permitted=$false;no_credentials=$true}
$watch=[Diagnostics.Stopwatch]::StartNew()
& $vbox controlvm $vm keyboardputscancode 2a aa
$rc=$LASTEXITCODE;Save5 'keyboard-result.json' @{utc=[DateTime]::UtcNow.ToString('o');exit_code=$rc;scancodes=@('2a','aa');guest_delivery_or_processing_not_proven_by_exit_zero=$true}
if($rc -ne 0){throw 'R5 keyboard result rejected; not repeated'}
Start-Sleep -Seconds 3
& $vbox controlvm $vm screenshotpng (Join-Path $dir 'console-after-3s.png');if($LASTEXITCODE -ne 0){throw 'R5 screenshot at 3s failed'}
Start-Sleep -Seconds 12
& $vbox controlvm $vm screenshotpng (Join-Path $dir 'console-after-15s.png');if($LASTEXITCODE -ne 0){throw 'R5 screenshot at 15s failed'}
$s=Read-VM5;[IO.File]::WriteAllText((Join-Path $dir 'vm-after-console.txt'),$s)
$hashes=@{};foreach($n in @('console-before.png','console-after-3s.png','console-after-15s.png')){$hashes[$n]=(Get-FileHash -LiteralPath (Join-Path $dir $n) -Algorithm SHA256).Hash.ToLowerInvariant()}
Save5 'console-result.json' @{run_id=$a.run_id;utc=[DateTime]::UtcNow.ToString('o');status='KEYBOARD_PROBE_OBSERVED_PENDING_VISUAL_REVIEW';elapsed_seconds=$watch.Elapsed.TotalSeconds;image_hashes=$hashes;PNG_bytes_identical=($hashes['console-before.png'] -eq $hashes['console-after-3s.png'] -and $hashes['console-before.png'] -eq $hashes['console-after-15s.png']);keyboard_events=1;authentication_attempts=0;credentials_read=$false;guest_shell_commands=0;power_actions=0;VM_state=([regex]::Match($s,'(?m)^VMState="([^"]+)"')).Groups[1].Value}
Get-Content -LiteralPath (Join-Path $dir 'console-result.json')
