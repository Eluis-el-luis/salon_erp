param([ValidatePattern('^attempt-[0-9]{2}$')][string]$Attempt='attempt-02')
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path (Join-Path $repo 'docs\lab-w15-p2-r2') $Attempt;$run='P2R2-0123456789ABCDEF';$count=0
function Assert-R2([bool]$ok){if(-not$ok){throw "R2 offline assertion $script:count"};$script:count++}
function Reject-R2([scriptblock]$f){$rejected=$false;try{&$f>$null}catch{$rejected=$true};Assert-R2 $rejected}
foreach($tag in @('INITIAL','TTY_ACK','TTY_DATA','LF','CRLF','ERROR','DIRECTORIES_DATA','SQL_DATA')){
 foreach($end in @("`n","`r`n")){$m=Read-W15R1Marker ("W15R1|$run|$tag|0"+$end) $run $tag;Assert-R2 ($m.value -eq '0' -and $m.ending -eq $end)}
 Assert-R2 ((Read-W15R1Marker "echo> W15R1|$run|$tag|0`n" $run $tag) -eq $null)
 Assert-R2 ((Read-W15R1Marker "W15R1|WRONG-0123456789|$tag|0`n" $run $tag) -eq $null)
 Assert-R2 ((Read-W15R1Marker "W15R1|$run|$tag|0" $run $tag) -eq $null)
 Reject-R2 {Read-W15R1Marker "W15R1|$run|$tag|0`nW15R1|$run|$tag|0`n" $run $tag}
}
$state='500:5:bf:8a3b:3:1c:7f:15:4:0:1:0:11:13:1a:0:12:f:17:16:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0:0'
$encoded=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($state))
foreach($end in @("`n","`r`n")){
 $frame="W15R1|$run|TTY_DATA|$encoded"+$end;Assert-R2 ((Read-W15R1TtyState $frame $run 'TTY_DATA') -eq $state)
 Assert-R2 ((Read-W15R1TtyState (([char]27)+"[?2004l`r"+$end+$frame) $run 'TTY_DATA') -eq $state)
 Reject-R2 {Read-W15R1TtyState ('echo> '+$frame) $run 'TTY_DATA'}
}
foreach($bad in @('A===','YQ==',[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes("$state`n")),[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes('500:5:bf:8a3b:3:1c:7f:15; echo bad')))){
 Reject-R2 {Read-W15R1TtyState "W15R1|$run|TTY_DATA|$bad`n" $run 'TTY_DATA'}
}
Reject-R2 {Get-W15R1Pattern "$run`n" 'TAG'};Reject-R2 {Get-W15R1Pattern $run "TAG`n"}
$command=Get-W15R1TtyCaptureCommand $run 'TTY_DATA';Assert-R2 ($command.Contains('stty -g') -and $command.Contains('base64 -w 0') -and $command.Contains($run))
$errors=$null;$tokens=$null;$ast=[System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'w15-p2-r2-run.ps1'),[ref]$tokens,[ref]$errors);Assert-R2 ($errors.Count -eq 0)
# Exercise actual diagnostic functions without executing any top-level launcher statements.
foreach($name in @('Hash-R2','Diag-R2')){$node=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true);if(-not$node){throw 'Diagnostic function missing'};. ([scriptblock]::Create($node.Extent.Text))}
$script:authenticated=$false;$script:buffer='FAKE_AUTHENTICATION_NOT_TO_BE_RETAINED';$d=Diag-R2;Assert-R2 (-not$d.recorded -and -not$d.ContainsKey('raw_sha256'))
$script:authenticated=$true;$script:buffer="password=FAKE_PW token=FAKE_TOKEN PIN=0000`n"+([char]27)+'[?2004l '+('A'*180);$d=Diag-R2
foreach($value in @('FAKE_PW','FAKE_TOKEN','0000',('A'*180))){Assert-R2 (-not$d.sanitized_tail.Contains($value))}
Assert-R2 ($d.sanitized_tail.Contains('<0x1B>') -and $d.raw_sha256.Length -eq 64)
$script:buffer='X'*10000;$d=Diag-R2;Assert-R2 ($d.raw_character_count -eq 10000 -and $d.sanitized_tail.Length -lt 4000)
$script:buffer=$null;$script:authenticated=$false
$invoke=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Invoke-R2'},$true).Extent.Text
Assert-R2 ($invoke.Contains('[bool]$PersistShellMemory=$false') -and $invoke.Contains('if($PersistShellMemory)'))
$reader=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'RootRead-R2'},$true).Extent.Text
Assert-R2 ($reader.Contains("_MEMORY_INIT') 0 30 "+'$true') -and $reader.Contains("_MEMORY_'+"+'$offset) 0 30 $true'))
$result=@{passed=$true;assertions=$count;VM_started=$false;SQL_executed=0;extractor='Exact corrected W15P2R1Channel.ps1; source hash sealed separately';diagnostics='Real launcher diagnostic functions tested in isolation, fake secrets only'}
[IO.File]::WriteAllText((Join-Path $dir 'offline-selftest.json'),($result|ConvertTo-Json));$result|ConvertTo-Json
