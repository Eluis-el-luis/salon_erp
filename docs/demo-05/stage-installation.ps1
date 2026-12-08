$ErrorActionPreference='Stop'
$source='E:\laragon\www\salon-erp';$target='E:\laragon\www\salon-demo-202612'
$approved='a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c'
foreach($path in @($source,$target,(Join-Path $target 'docs'))){if(Test-Path -LiteralPath $path){if((Get-Item -LiteralPath $path -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected path'}}}
if(Test-Path -LiteralPath (Join-Path $target '.env.schema')){throw 'Structural environment exists: preserve and inspect'}
if(Test-Path -LiteralPath (Join-Path $target 'storage\app\private\demo-schema-installation.jsonl')){throw 'Prior installation marker exists'}
$plan=Get-Content -LiteralPath (Join-Path $source 'docs\demo-04\schema-plan.json') -Raw|ConvertFrom-Json
if($plan.logical_sha256 -ne $approved){throw 'Reported plan differs'}
if(@(Get-ChildItem -LiteralPath (Join-Path $target 'database\migrations') -File -Filter '*.php').Count -ne 85){throw 'Source set differs'}
foreach($op in $plan.operations){
 foreach($base in @($source,$target)){if((Get-FileHash -LiteralPath (Join-Path $base ('database\migrations\'+$op.source)) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $op.source_sha256){throw 'Source changed'}}
 if($op.execute -and (Get-FileHash -LiteralPath (Join-Path $source ('docs\demo-04\prepared\'+$op.source)) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $op.prepared_sha256){throw 'Prepared step changed'}
}
$bundle=Join-Path $target 'docs\demo-04';$helpers=Join-Path $target 'docs\demo-05'
if((Test-Path -LiteralPath $bundle) -or (Test-Path -LiteralPath $helpers)){throw 'Bundle exists: no overwrite'}
New-Item -ItemType Directory -Path (Join-Path $bundle 'prepared'),$helpers -Force|Out-Null
$files=@('schema-plan.json','SchemaInstallGuard.php','install-prepared.php')
foreach($name in $files){[IO.File]::Copy((Join-Path $source ('docs\demo-04\'+$name)),(Join-Path $bundle $name),$false)}
$sealedHelpers=Get-Content -LiteralPath (Join-Path $source 'docs\demo-05\preflight-offline.json') -Raw|ConvertFrom-Json
foreach($name in @('SchemaInstallGuard.php','install-prepared.php')){
 if((Get-FileHash -LiteralPath (Join-Path $bundle $name) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $sealedHelpers.installer_hashes.$name){throw 'Installer/guard changed; no credential preparation'}
}
foreach($op in $plan.operations){if($op.execute){[IO.File]::Copy((Join-Path $source ('docs\demo-04\prepared\'+$op.source)),(Join-Path $bundle ('prepared\'+$op.source)),$false)}}
foreach($name in @('Set-SchemaSecret.ps1','check-secret.php','ready.php')){[IO.File]::Copy((Join-Path $source ('docs\demo-05\'+$name)),(Join-Path $helpers $name),$false)}
$rng=[Security.Cryptography.RandomNumberGenerator]::Create();$key=New-Object byte[] 32;$rng.GetBytes($key);$rng.Dispose()
$envLines=@('APP_NAME="Salon ERP Demo Structural"','APP_ENV=demo','APP_DEBUG=false',('APP_KEY=base64:'+ [Convert]::ToBase64String($key)),
 'APP_URL=http://127.0.0.1:8092','DB_CONNECTION=mysql','DB_HOST=127.0.0.1','DB_PORT=3306','DB_DATABASE=salon_demo_202612','DB_USERNAME=salon_demo_schema','DB_PASSWORD=',
 'DB_URL=','DB_SOCKET=','DB_CHARSET=utf8mb4','DB_COLLATION=utf8mb4_unicode_ci','SESSION_DRIVER=file','SESSION_COOKIE=salon_demo_schema_session',
 'CACHE_STORE=file','CACHE_PREFIX=salon_demo_schema','QUEUE_CONNECTION=database','MAIL_MAILER=array','BROADCAST_CONNECTION=log','LOG_CHANNEL=single','LOG_LEVEL=warning')
$private=Join-Path $target '.env.schema';[IO.File]::WriteAllText($private,($envLines -join "`n")+"`n")
$acl=New-Object Security.AccessControl.FileSecurity;$acl.SetAccessRuleProtection($true,$false)
foreach($sid in @([Security.Principal.WindowsIdentity]::GetCurrent().User,(New-Object Security.Principal.SecurityIdentifier('S-1-5-18')),(New-Object Security.Principal.SecurityIdentifier('S-1-5-32-544')))){
 $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($sid,'FullControl','Allow')))
}
Set-Acl -LiteralPath $private -AclObject $acl;$key=$null;$envLines=$null
$profile=@{approved=$true;database='salon_demo_202612';host='127.0.0.1';port=3306;version='8.4.3';server_uuid='3204181f-8af1-11f1-91c3-0250ee2ea75b';datadir='E:\laragon\data\mysql-8.4\';schema_plan_sha256=$approved;authority='DEMO-05 explicit developer authorization';identity_source='Fresh HeidiSQL observations reported by developer; installer revalidates over its own PDO'}
[IO.File]::WriteAllText((Join-Path $bundle 'installation-approval.json'),($profile|ConvertTo-Json -Depth 5))
$record=@{utc=[DateTime]::UtcNow.ToString('o');target=$target;bundle_prepared=$true;private_env_created=$true;password_pending_local_input=$true;server_uuid=$profile.server_uuid;datadir=$profile.datadir;schema_plan_sha256=$approved;SQL_connections=0;DDL_executed=0;account_unlock_executed=$false}
[IO.File]::WriteAllText((Join-Path $source 'docs\demo-05\stage-ready.json'),($record|ConvertTo-Json -Depth 5))
$record|ConvertTo-Json -Depth 5
