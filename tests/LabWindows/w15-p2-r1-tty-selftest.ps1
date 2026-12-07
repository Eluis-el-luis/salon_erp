$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$run='P2R1-0123456789ABCDEF';$state='500:5:bf:8a3b:3:1c:7f:15:4:0:1:0:11:13:1a:0:12:f:17:16:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0';$count=0
function Check-Tty([bool]$ok){if(-not$ok){throw "TTY assertion $script:count"};$script:count++}
function Reject-Tty([string]$buffer){$rejected=$false;try{Read-W15R1TtyState $buffer $run 'TTY_DATA'> $null}catch{$rejected=$true};Check-Tty $rejected}
$encoded=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($state))
foreach($end in @("`n","`r`n")){
 $frame="W15R1|$run|TTY_DATA|$encoded"+$end;Check-Tty ((Read-W15R1TtyState $frame $run 'TTY_DATA') -eq $state)
 Check-Tty ((Read-W15R1TtyState (([char]27)+"[?2004l`r"+$end+$frame) $run 'TTY_DATA') -eq $state)
 Reject-Tty ('echo> '+$frame);Reject-Tty ($frame.Replace($run,'P2R1-OTHER000000000000'))
}
foreach($bad in @('500:5','500:5:bf:8a3b:3:1c:7f:15; echo bad',"$state`n",'500:5:bf:8a3b:3:1c:7f:xyz')){
 $v=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($bad));Reject-Tty "W15R1|$run|TTY_DATA|$v`n"
}
$oldPattern='(?m)^[a-f0-9]+(?::[a-f0-9]+)+\r?$';$synthetic=([char]27)+"[?2004l`r$state`r`n";Check-Tty (-not[regex]::IsMatch($synthetic,$oldPattern))
$command=Get-W15R1TtyCaptureCommand $run 'TTY_DATA';Check-Tty ($command.Contains('stty -g') -and $command.Contains('base64 -w 0') -and $command.Contains($run))
$errors=$null;$tokens=$null;[System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'w15-p2-r1-run.ps1'),[ref]$tokens,[ref]$errors)>$null;Check-Tty ($errors.Count -eq 0)
$out=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w15-p2-r1\tty-offline-selftest.json'
$result=@{passed=$true;assertions=$count;fixtures='Synthetic TTY/control-sequence fixtures; actual failed stty response not retained';VM_started=$false;SQL_executed=0;corrected_launcher_executed=$false}
[IO.File]::WriteAllText($out,($result|ConvertTo-Json));$result|ConvertTo-Json
