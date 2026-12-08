$ErrorActionPreference='Stop'
$source='E:\laragon\www\salon-erp';$target='E:\laragon\www\salon-demo-202612';$dir=Join-Path $source 'docs\demo-06'
$text=[IO.File]::ReadAllText((Join-Path $source 'docs\demo-05\Set-SchemaSecret.ps1'))
$cut=$text.IndexOf("`n& 'E:")
if($cut -lt 0){throw 'Unexpected secret-entry template'}
$text=$text.Substring(0,$cut).Replace('.env.schema','.env').Replace('salon_demo_schema','salon_demo_runtime').Replace('check-secret.php','check-runtime-secret.php').Replace('docs\demo-05\check-runtime-secret.php','docs\demo-06\check-runtime-secret.php').Replace('demo-schema-installation.jsonl','demo06-activation.json')
$text+="`nWrite-Output 'READY_RUNTIME_SECRET. No SQL executed. Runtime port awaits verified activation.'`n"
$psPath=Join-Path $dir 'Set-RuntimeSecret.ps1';if(Test-Path -LiteralPath $psPath){throw 'Runtime helper already prepared'}
[IO.File]::WriteAllText($psPath,$text)
$php=[IO.File]::ReadAllText((Join-Path $source 'docs\demo-05\check-secret.php')).Replace('.env.schema','.env')
$phpPath=Join-Path $dir 'check-runtime-secret.php';[IO.File]::WriteAllText($phpPath,$php)
$errorsFound=$null;$tokensFound=$null;[System.Management.Automation.Language.Parser]::ParseFile($psPath,[ref]$tokensFound,[ref]$errorsFound)>$null
if($errorsFound){throw 'Runtime entry script syntax error'}
foreach($name in @('Set-RuntimeSecret.ps1','check-runtime-secret.php')){[IO.File]::Copy((Join-Path $dir $name),(Join-Path $target ('docs\demo-06\'+$name)),$false)}
'Runtime secret helper prepared; no credentials read or SQL executed.'
