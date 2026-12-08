$ErrorActionPreference='Stop'
$target='E:\laragon\www\salon-demo-202612';$path=Join-Path $target '.env.schema'
if((Get-Item -LiteralPath $path -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected environment'}
if(Test-Path -LiteralPath (Join-Path $target 'storage\app\private\demo-schema-installation.jsonl')){throw 'Installation already attempted; preserve state'}
$secret=Read-Host 'Contrasena de salon_demo_schema (entrada oculta; no se muestra ni se envia al chat)' -AsSecureString
$ptr=[IntPtr]::Zero;$plain=$null
try{
 $ptr=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret);$plain=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
 if([string]::IsNullOrEmpty($plain) -or $plain -match '[\x00-\x1f\x7f]'){throw 'Empty/control characters in credential'}
 $encoded=$plain.Replace('\','\\').Replace('"','\"').Replace('$','\$')
 $content=[IO.File]::ReadAllText($path)
 if([regex]::Matches($content,'(?m)^DB_PASSWORD=.*$').Count -ne 1){throw 'Unexpected environment format'}
 $replacement='DB_PASSWORD="'+$encoded+'"'
 $content=[regex]::Replace($content,'(?m)^DB_PASSWORD=.*$', [Text.RegularExpressions.MatchEvaluator]{param($m) $replacement})
 [IO.File]::WriteAllText($path,$content)
 $start=New-Object Diagnostics.ProcessStartInfo
 $start.FileName='E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
 $start.Arguments='-d auto_prepend_file= -d auto_append_file= -d zend.exception_ignore_args=1 "'+(Join-Path $target 'docs\demo-05\check-secret.php')+'"'
 $start.UseShellExecute=$false;$start.CreateNoWindow=$true;$start.RedirectStandardInput=$true;$start.RedirectStandardOutput=$true;$start.RedirectStandardError=$true
 $child=New-Object Diagnostics.Process;$child.StartInfo=$start;[void]$child.Start()
 $child.StandardInput.Write($plain);$child.StandardInput.Close();$result=$child.StandardOutput.ReadToEnd();$errorText=$child.StandardError.ReadToEnd();$child.WaitForExit()
 if($child.ExitCode -ne 0 -or $result.Trim() -ne 'SECRET_VERIFIED'){throw 'Private credential encoding verification failed; do not unlock account'}
 Write-Output 'SECRET_VERIFIED'
}finally{if($ptr -ne [IntPtr]::Zero){[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)};$secret=$null;$plain=$null;$encoded=$null;$replacement=$null;$content=$null}
& 'E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe' -d auto_prepend_file= -d auto_append_file= -d zend.exception_ignore_args=1 (Join-Path $target 'docs\demo-05\ready.php')
if($LASTEXITCODE -ne 0){throw 'Readiness failed: keep structural account locked'}
Write-Output 'READY_FOR_ACCOUNT_UNLOCK. No SQL executed. Wait for the instructed HeidiSQL installation window.'
