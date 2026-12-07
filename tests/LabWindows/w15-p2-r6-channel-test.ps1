$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r6';$run='P2R6-0123456789ABCDEF';$count=0
function Assert-R6([bool]$ok){if(-not$ok){throw "R6 offline assertion $script:count"};$script:count++}
function Reject-R6([scriptblock]$f){$rejected=$false;try{&$f>$null}catch{$rejected=$true};Assert-R6 $rejected}
foreach($tag in @('INITIAL','TTY_ACK','TTY_DATA','LF','CRLF','ERROR','DIRECTORIES_DATA','SQL_DATA')){
 foreach($end in @("`n","`r`n")){$m=Read-W15R1Marker ("W15R1|$run|$tag|0"+$end) $run $tag;Assert-R6 ($m.value -eq '0' -and $m.ending -eq $end)}
 Assert-R6 ((Read-W15R1Marker "echo> W15R1|$run|$tag|0`n" $run $tag) -eq $null)
 Assert-R6 ((Read-W15R1Marker "W15R1|WRONG-0123456789|$tag|0`n" $run $tag) -eq $null)
 Assert-R6 ((Read-W15R1Marker "W15R1|$run|$tag|0" $run $tag) -eq $null)
 Reject-R6 {Read-W15R1Marker "W15R1|$run|$tag|0`nW15R1|$run|$tag|0`n" $run $tag}
}
$state='500:5:bf:8a3b:3:1c:7f:15:4:0:1:0:11:13:1a:0:12:f:17:16:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0'
$encoded=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($state))
foreach($end in @("`n","`r`n")){
 $frame="W15R1|$run|TTY_DATA|$encoded"+$end;Assert-R6 ((Read-W15R1TtyState $frame $run 'TTY_DATA') -eq $state)
 Assert-R6 ((Read-W15R1TtyState (([char]27)+"[?2004l`r"+$end+$frame) $run 'TTY_DATA') -eq $state)
 Reject-R6 {Read-W15R1TtyState ('echo> '+$frame) $run 'TTY_DATA'}
}
foreach($bad in @('A===','YQ==',[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes("$state`n")),[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes('500:5:bf:8a3b:3:1c:7f:15; echo bad')))){
 Reject-R6 {Read-W15R1TtyState "W15R1|$run|TTY_DATA|$bad`n" $run 'TTY_DATA'}
}
Reject-R6 {Get-W15R1Pattern "$run`n" 'TAG'};Reject-R6 {Get-W15R1Pattern $run "TAG`n"}
$command=Get-W15R1TtyCaptureCommand $run 'TTY_DATA';Assert-R6 ($command.Contains('stty -g') -and $command.Contains('base64 -w 0') -and $command.Contains($run))
$errors=$null;$tokens=$null;$ast=[System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'w15-p2-r6-run.ps1'),[ref]$tokens,[ref]$errors);Assert-R6 ($errors.Count -eq 0)
# Exercise actual diagnostic functions without executing any top-level launcher statements.
foreach($name in @('Hash-R6','Diag-R6')){$node=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true);if(-not$node){throw 'Diagnostic function missing'};. ([scriptblock]::Create($node.Extent.Text))}
$script:authenticated=$false;$script:buffer='FAKE_AUTHENTICATION_NOT_TO_BE_RETAINED';$d=Diag-R6;Assert-R6 (-not$d.recorded -and -not$d.ContainsKey('raw_sha256'))
$script:authenticated=$true;$script:buffer="password=FAKE_PW token=FAKE_TOKEN PIN=0000`n"+([char]27)+'[?2004l '+('A'*180);$d=Diag-R6
foreach($value in @('FAKE_PW','FAKE_TOKEN','0000',('A'*180))){Assert-R6 (-not$d.sanitized_tail.Contains($value))}
Assert-R6 ($d.sanitized_tail.Contains('<0x1B>') -and $d.raw_sha256.Length -eq 64)
$script:buffer='X'*10000;$d=Diag-R6;Assert-R6 ($d.raw_character_count -eq 10000 -and $d.sanitized_tail.Length -lt 4000)
$script:buffer=$null;$script:authenticated=$false
$invoke=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Invoke-R6'},$true).Extent.Text
Assert-R6 ($invoke.Contains('[bool]$PersistShellMemory=$false') -and $invoke.Contains('if($PersistShellMemory)'))
$reader=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'RootRead-R6'},$true).Extent.Text
Assert-R6 ($reader.Contains("_MEMORY_INIT') 0 30 "+'$true') -and $reader.Contains("_MEMORY_'+"+'$offset) 0 30 $true'))
$result=@{passed=$true;assertions=$count;VM_started=$false;SQL_executed=0;extractor='Exact corrected W15P2R1Channel.ps1; source hash sealed separately';diagnostics='Real launcher diagnostic functions tested in isolation, fake secrets only'}
[IO.File]::WriteAllText((Join-Path $dir 'offline-selftest.json'),($result|ConvertTo-Json));$result|ConvertTo-Json
