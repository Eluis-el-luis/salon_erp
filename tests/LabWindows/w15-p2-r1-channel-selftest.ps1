$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'W15P2R1Channel.ps1')
$run='P2R1-0123456789ABCDEF';$count=0
function Check-R1([bool]$v){if(-not$v){throw "R1 channel assertion $script:count"};$script:count++}
foreach($tag in @('DIRECTORY','CHUNK0','PAYLOAD','COMMAND_DONE','RECOVER_STATE')){
 foreach($end in @("`n","`r`n")){$r=Read-W15R1Marker ("W15R1|$run|$tag|0"+$end) $run $tag;Check-R1 ($r.value -eq '0' -and $r.ending -eq $end)}
 Check-R1 ((Read-W15R1Marker "echo> W15R1|$run|$tag|0`n" $run $tag) -eq $null)
 Check-R1 ((Read-W15R1Marker "W15R1|OTHER-0123456789|$tag|0`n" $run $tag) -eq $null)
 Check-R1 ((Read-W15R1Marker "W15R1|$run|WRONG|0`n" $run $tag) -eq $null)
 Check-R1 ((Read-W15R1Marker "W15R1|$run|$tag|0" $run $tag) -eq $null)
 Check-R1 ((Read-W15R1Marker "W15R1|$run|$tag|1`n" $run $tag).value -eq '1')
 $rejected=$false;try{Read-W15R1Marker "W15R1|$run|$tag|0`nW15R1|$run|$tag|0`n" $run $tag >$null}catch{$rejected=$true};Check-R1 $rejected
}
Check-R1 ((Read-W15R1Marker "W15R1|$run|EXPORT|YWJjZA==`r`n" $run 'EXPORT' $true).value -eq 'YWJjZA==')
$pattern=Get-W15R1Pattern $run 'DIRECTORY';Check-R1 (-not$pattern.Contains('`n'))
$result=@{passed=$true;assertions=$count;SQL_executed=0;VM_started=$false;live_channel_test=$false}
$out=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w15-p2-r1\channel-offline-selftest.json'
[IO.File]::WriteAllText($out,($result|ConvertTo-Json));$result|ConvertTo-Json
