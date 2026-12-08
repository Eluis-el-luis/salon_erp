$ErrorActionPreference='Stop'
$target='E:\laragon\www\salon-demo-202612'
$ready=Get-Content -LiteralPath (Join-Path $target 'storage\app\private\demo06-activation.json') -Raw|ConvertFrom-Json
if($ready.status -ne 'PASS' -or $ready.identity.db -ne 'salon_demo_202612' -or $ready.identity.account -ne 'salon_demo_runtime@127.0.0.1' -or $ready.identity.uuid -ne '3204181f-8af1-11f1-91c3-0250ee2ea75b'){throw 'Demo runtime not accredited'}
$listeners=@(Get-NetTCPConnection -State Listen -LocalPort 8092 -ErrorAction SilentlyContinue)
if($listeners.Count -ne 0){throw 'Port 8092 already occupied; do not affect another server'}
foreach($name in @('APP_KEY','APP_ENV','APP_DEBUG','APP_URL','APP_BASE_PATH','DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_URL','DB_SOCKET','SESSION_DRIVER','SESSION_COOKIE','SESSION_DOMAIN','CACHE_STORE','CACHE_PREFIX','QUEUE_CONNECTION','MAIL_MAILER')){[Environment]::SetEnvironmentVariable($name,$null,'Process')}
$out=Join-Path $target 'storage\logs\demo06-http.out.log';$err=Join-Path $target 'storage\logs\demo06-http.err.log'
$server=Start-Process -FilePath 'E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe' -ArgumentList @('-d','auto_prepend_file=','-d','auto_append_file=','-d','zend.exception_ignore_args=1','artisan','serve','--host=127.0.0.1','--port=8092','--no-reload') -WorkingDirectory $target -WindowStyle Hidden -RedirectStandardOutput $out -RedirectStandardError $err -PassThru
$state=@{pid=$server.Id;url='http://127.0.0.1:8092';application=$target;started_utc=[DateTime]::UtcNow.ToString('o');runtime_account='salon_demo_runtime';workers_started=$false}
$state|ConvertTo-Json|Set-Content -LiteralPath (Join-Path $target 'storage\app\private\demo06-server.json') -Encoding UTF8
$state|ConvertTo-Json
