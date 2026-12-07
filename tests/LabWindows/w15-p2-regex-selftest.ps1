$ErrorActionPreference='Stop'
$repo=Split-Path (Split-Path $PSScriptRoot)
$launcher=[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'w15-p2-run.ps1'))
$failed=[IO.File]::ReadAllText((Join-Path $repo 'docs\lab-w15-p2\failed-launcher.ps1'))
$count=0
function Assert-P2([bool]$condition){if(-not$condition){throw ('P2 regex regression '+$script:count)};$script:count++}
$old='(?m)^P2\|DIRECTORY\|([0-9]+)\r?`n'
Assert-P2 (-not[regex]::IsMatch("P2|DIRECTORY|0`r`n",$old))
Assert-P2 ($failed.Contains('\r?`n'))
Assert-P2 (-not$launcher.Contains('\r?`n'))
foreach($tag in @('DIRECTORY','CHUNK0','CHUNK1536','PAYLOAD','COMMAND_DONE')){
 $pattern='(?m)^P2\|'+[regex]::Escape($tag)+'\|([0-9]+)\r?\n'
 foreach($line in @("P2|$tag|0`n","P2|$tag|0`r`n")){Assert-P2 ([regex]::Match($line,$pattern).Groups[1].Value -eq '0')}
 Assert-P2 ([regex]::Match("P2|$tag|1`r`n",$pattern).Groups[1].Value -eq '1')
 Assert-P2 (-not[regex]::IsMatch("command echo P2|$tag|0`n",$pattern))
 Assert-P2 (-not[regex]::IsMatch("P2|$tag|0",$pattern))
 Assert-P2 (-not[regex]::IsMatch("P2|ALIEN|0`n",$pattern))
}
Assert-P2 ([regex]::IsMatch("P2|EXPORT_DONE`r`n",'(?m)^P2\|EXPORT_DONE\r?\n'))
Assert-P2 ([regex]::Match("P2|EXPORT|YWJjZA==`r`n",'(?m)^P2\|EXPORT\|([A-Za-z0-9+/=]+)\r?\n').Groups[1].Value -eq 'YWJjZA==')
$errors=$null;$tokens=$null
[System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'w15-p2-run.ps1'),[ref]$tokens,[ref]$errors)>$null
Assert-P2 ($errors.Count -eq 0)
$result=@{passed=$true;assertions=$count;reproduces_original_failure=$true;VM_started=$false;SQL_executed=0;launcher_executed=$false}
[IO.File]::WriteAllText((Join-Path $repo 'docs\lab-w15-p2\regex-selftest.json'),($result|ConvertTo-Json))
$result|ConvertTo-Json
