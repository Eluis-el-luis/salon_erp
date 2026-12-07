$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot);$dir=Join-Path $repo 'docs\lab-w15-p2-r6';$evidence=Join-Path $dir 'decoder-unit-fixtures'
if(Test-Path -LiteralPath $evidence){throw 'R6 frame unit fixtures already exist'};New-Item -ItemType Directory -Path $evidence|Out-Null
$tokens=$null;$errors=$null;$ast=[System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'w15-p2-r6-run.ps1'),[ref]$tokens,[ref]$errors)
if($errors.Count){throw 'R6 launcher AST failed'}
$f=$ast.Find({param($n)$n -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Receive-R6Frames'},$true);. ([scriptblock]::Create($f.Extent.Text))
$run='P2R6-0123456789ABCDEF';$script:collectorTag='UNIT';$script:frames=@{};$script:collectorResults=@{};$count=0
function Assert6([bool]$v){if(-not$v){throw ('R6 frame assertion '+$script:count)};$script:count++}
function Reject6([scriptblock]$f){$rejected=$false;try{& $f}catch{$rejected=$true};Assert6 $rejected}
$json='{"sequence":0,"status":"STARTED"}';$b64=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($json));$frame="W15R6|$run|FRAME1|$b64`n"
$script:buffer=$frame.TrimEnd("`n");Receive-R6Frames;Assert6 ($script:frames.Count -eq 0)
$script:buffer="echo> $frame";Receive-R6Frames;Assert6 ($script:frames.Count -eq 0)
$script:buffer=$frame.Replace($run,'P2R6-OTHER0123456789');Receive-R6Frames;Assert6 ($script:frames.Count -eq 0)
$script:buffer=$frame;Receive-R6Frames;Assert6 ($script:frames.Count -eq 1);Assert6 ((Get-Content (Join-Path $evidence 'UNIT-FRAME1.json') -Raw|ConvertFrom-Json).status -eq 'STARTED')
Receive-R6Frames;Assert6 ($script:frames.Count -eq 1)
$script:buffer=$frame+$frame;Reject6 {Receive-R6Frames}
$script:buffer="W15R6|$run|FRAME2|A===`n";Reject6 {Receive-R6Frames}
$bad=[Convert]::ToBase64String([byte[]]@(255,255));$script:buffer="W15R6|$run|FRAME2|$bad`n";Reject6 {Receive-R6Frames}
$bad=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes('not JSON'));$script:buffer="W15R6|$run|FRAME2|$bad`n";Reject6 {Receive-R6Frames}
$end=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes('{"status":"BLOCKED","partial":{}}'));$script:buffer="W15R6|$run|RESULT|$end`n";Receive-R6Frames;Assert6 ($script:collectorResults['UNIT'].status -eq 'BLOCKED');Assert6 (Test-Path -LiteralPath (Join-Path $evidence 'UNIT-FRAME1.json'))
$v=@{passed=$true;assertions=$count;scope='ACTUAL_R6_INCREMENTAL_DECODER_WITH_FAKE_FRAMES_NO_VM_OR_SQL';partial_frame_preserved_after_later_failure=$true;VM_started=$false}
[IO.File]::WriteAllText((Join-Path $dir 'frame-selftest.json'),($v|ConvertTo-Json));$v|ConvertTo-Json
