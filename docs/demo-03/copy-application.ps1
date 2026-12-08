$ErrorActionPreference='Stop'
$source='E:\laragon\www\salon-erp';$target='E:\laragon\www\salon-demo-202612'
$evidence=Join-Path $source 'docs\demo-03'
if(Test-Path -LiteralPath $target){throw 'Destination exists: no overwrite or cleanup authorized'}
if([IO.Path]::GetFullPath($target) -ne 'E:\laragon\www\salon-demo-202612'){throw 'Wrong destination'}
foreach($p in @('E:\laragon','E:\laragon\www',$source)){if((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected source/parent'}}
$pre=Get-Content -LiteralPath (Join-Path $evidence 'host-preflight.json') -Raw|ConvertFrom-Json
if(-not$pre.destination_absent){throw 'Preflight required'}
$dirs=@('app','bootstrap','config','database\migrations','database\seeders','database\factories','resources','routes','public','vendor','node_modules')
$rootFiles=@('artisan','composer.json','composer.lock','package.json','package-lock.json','vite.config.js','tailwind.config.js','postcss.config.js','.editorconfig','.gitattributes','.gitignore','AGENTS.md')
$plan=New-Object Collections.Generic.List[object];$skipped=New-Object Collections.Generic.List[string]
function Add-Tree([string]$relative){
 $path=Join-Path $source $relative
 if(-not(Test-Path -LiteralPath $path)){return}
 foreach($item in Get-ChildItem -LiteralPath $path -Force){
  $rel=$relative+'\'+$item.Name
  if($rel -like 'bootstrap\cache*' -or $rel -like 'public\storage*' -or $item.Name -in @('.cache','.vite','coverage','auth.json','hot') -or $item.Name -like '.env*' -or $item.Name -match '\.(log|sql|sqlite|sqlite3|db|bak|p12|key)$'){$skipped.Add($rel);continue}
  if($item.Attributes -band [IO.FileAttributes]::ReparsePoint){throw ('Unexpected link in copy: '+$rel)}
  if($item.PSIsContainer){Add-Tree $rel}else{$plan.Add(@{relative=$rel;source=$item.FullName;bytes=$item.Length})}
 }
}
foreach($dir in $dirs){Add-Tree $dir}
foreach($name in $rootFiles){$path=Join-Path $source $name;if(Test-Path -LiteralPath $path){$item=Get-Item -LiteralPath $path -Force;if($item.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected root file'};$plan.Add(@{relative=$name;source=$item.FullName;bytes=$item.Length})}}
$bytes=[long]0;foreach($plannedFile in $plan){$bytes += [long]$plannedFile.bytes}
if((Get-PSDrive E).Free -lt ($bytes+1GB)){throw 'Insufficient space with safety margin'}
# Original caches, storage, uploads, database files, .env files, docs/test lab material and secrets are never traversed.
New-Item -ItemType Directory -Path $target|Out-Null
$copied=@{};$unchanged=$true
foreach($file in $plan){
 $out=Join-Path $target $file.relative;$parent=Split-Path $out
 if(-not(Test-Path -LiteralPath $parent)){New-Item -ItemType Directory -Path $parent -Force|Out-Null}
 [IO.File]::Copy($file.source,$out,$false)
 $original=(Get-FileHash -LiteralPath $file.source -Algorithm SHA256).Hash.ToLowerInvariant();$clone=(Get-FileHash -LiteralPath $out -Algorithm SHA256).Hash.ToLowerInvariant()
 if($original -ne $clone){throw ('Copy hash mismatch: '+$file.relative)}
 $copied[$file.relative]=$original
 if(($copied.Count % 2000) -eq 0){Write-Output ('Verified copied files: '+$copied.Count)}
}
foreach($name in @('bootstrap\cache','storage\app\private','storage\app\public','storage\framework\cache\data','storage\framework\sessions','storage\framework\views','storage\logs')){New-Item -ItemType Directory -Path (Join-Path $target $name) -Force|Out-Null}
$rng=[Security.Cryptography.RandomNumberGenerator]::Create();$key=New-Object byte[] 32;$pass=New-Object byte[] 36;$rng.GetBytes($key);$rng.GetBytes($pass);$rng.Dispose()
$environment=@(
 'APP_NAME="Salon ERP Demo 202612"','APP_ENV=demo','APP_DEBUG=false',('APP_KEY=base64:'+ [Convert]::ToBase64String($key)),
 'APP_URL=http://127.0.0.1:8092','APP_LOCALE=es','LOG_CHANNEL=single','LOG_LEVEL=warning',
 'DB_CONNECTION=mysql','DB_HOST=127.0.0.1','DB_PORT=1','DB_DATABASE=salon_demo_202612','DB_USERNAME=salon_demo_runtime',('DB_PASSWORD="'+[Convert]::ToBase64String($pass)+'"'),'DB_URL=','DB_SOCKET=',
 'SESSION_DRIVER=file','SESSION_COOKIE=salon_demo_202612_session','SESSION_DOMAIN=','CACHE_STORE=file','CACHE_PREFIX=salon_demo_202612',
 'QUEUE_CONNECTION=database','MAIL_MAILER=array','BROADCAST_CONNECTION=log','FILESYSTEM_DISK=local',
 'AWS_ACCESS_KEY_ID=','AWS_SECRET_ACCESS_KEY=','AWS_DEFAULT_REGION=','AWS_BUCKET=','AWS_ENDPOINT=',
 '# Port 1 is a deliberately unconfigured sentinel, NOT an accredited MySQL endpoint.',
 '# Do not launch HTTP/artisan before the independent SQL preflight and schema installation.'
) -join "`n"
$envPath=Join-Path $target '.env';[IO.File]::WriteAllText($envPath,$environment+[Environment]::NewLine)
$acl=New-Object Security.AccessControl.FileSecurity;$acl.SetAccessRuleProtection($true,$false)
foreach($sid in @([Security.Principal.WindowsIdentity]::GetCurrent().User,(New-Object Security.Principal.SecurityIdentifier('S-1-5-18')),(New-Object Security.Principal.SecurityIdentifier('S-1-5-32-544')))){
 $rule=New-Object Security.AccessControl.FileSystemAccessRule($sid,'FullControl','Allow');$acl.AddAccessRule($rule)
}
Set-Acl -LiteralPath $envPath -AclObject $acl
$environment=$null;$key=$null;$pass=$null
$pending=@{state='PENDING_SQL_PREFLIGHT_AND_FULL_SCHEMA';database='salon_demo_202612';runtime_user='salon_demo_runtime';effective_host=$null;effective_port=$null;server_uuid=$null;SQL_resources_created=$false;HTTP_started=$false;all_modules_preserved=$true}
[IO.File]::WriteAllText((Join-Path $target 'DEMO_PENDING.json'),($pending|ConvertTo-Json))
[IO.File]::WriteAllText((Join-Path $target 'START_DEMO.ps1'),"throw 'Demo SQL target and full schema are not accredited. No Laravel process started. See DEMO_PENDING.json.'`n")
$result=@{utc=[DateTime]::UtcNow.ToString('o');source=$source;target=$target;copied_files=$copied.Count;copied_bytes=$bytes;source_and_target_hashes_match=$true;files=$copied;excluded=$skipped;excluded_roots=@('.env*','.git','.opencode','storage','database\database.sqlite','docs','tests');fresh_APP_KEY=$true;fresh_DB_password_generated_but_SQL_account_not_created=$true;env_contents_not_logged=$true;SQL_connections=0;all_modules_source_copied=$true;Laravel_booted=$false}
[IO.File]::WriteAllText((Join-Path $evidence 'copy-manifest.json'),($result|ConvertTo-Json -Depth 7))
@{target=$target;files=$copied.Count;bytes=$bytes;hashes_match=$true;new_private_environment=$true;SQL_resources_created=$false;Laravel_booted=$false}|ConvertTo-Json
