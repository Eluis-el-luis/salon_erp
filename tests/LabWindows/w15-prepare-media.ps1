$ErrorActionPreference='Stop'
$w15Root='E:\salon-lab-w15'
if(-not(Test-Path -LiteralPath "$w15Root\evidence\probe-result.json")){throw 'Own probe evidence required'}
if(Test-Path -LiteralPath "$w15Root\private"){throw 'Never overwrite private provisioning material'}
[void](New-Item -ItemType Directory -Path "$w15Root\private")
$bytes=New-Object byte[] 48
$rng=[Security.Cryptography.RandomNumberGenerator]::Create();$rng.GetBytes($bytes);$rng.Dispose()
$password=[Convert]::ToBase64String($bytes)
[IO.File]::WriteAllText("$w15Root\private\w15prov.pass",$password,[Text.Encoding]::ASCII)
$si=New-Object Diagnostics.ProcessStartInfo
$si.FileName='E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
$si.Arguments='-n "'+(Join-Path $PSScriptRoot 'w15-private-password-hash.php')+'"'
$si.UseShellExecute=$false;$si.CreateNoWindow=$true;$si.RedirectStandardInput=$true;$si.RedirectStandardOutput=$true;$si.RedirectStandardError=$true
$p=New-Object Diagnostics.Process;$p.StartInfo=$si;[void]$p.Start();$p.StandardInput.Write($password);$p.StandardInput.Close()
$hash=$p.StandardOutput.ReadToEnd();$privateError=$p.StandardError.ReadToEnd();$p.WaitForExit()
if($p.ExitCode -ne 0 -or -not$hash.StartsWith('$6$')){throw 'Private password hash failed; no secret output'}
[IO.File]::WriteAllText("$w15Root\private\w15prov.hash",$hash,[Text.Encoding]::ASCII)
$password=$null;$hash=$null;$privateError=$null
& 'C:\Python314\python.exe' (Join-Path $PSScriptRoot 'w15-build-media.py')
if($LASTEXITCODE -ne 0){throw 'Media build stopped'}
