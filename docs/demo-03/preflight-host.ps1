$ErrorActionPreference='Stop'
$dest='E:\laragon\www\salon-demo-202612'
if(Test-Path -LiteralPath $dest){throw 'DEMO-03 destination already exists; creation stopped'}
foreach($p in @('E:\laragon','E:\laragon\www')){if((Get-Item -LiteralPath $p -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected demo parent'}}
$mysql=@(Get-CimInstance Win32_Process -Filter "Name='mysqld.exe'"|Where-Object {$_.ExecutablePath -like 'E:\laragon\bin\mysql\*'}|ForEach-Object {@{pid=$_.ProcessId;executable=$_.ExecutablePath}})
$listeners=@(Get-NetTCPConnection -State Listen|Where-Object {$_.LocalPort -eq 3306}|ForEach-Object {@{address=$_.LocalAddress;port=$_.LocalPort;pid=$_.OwningProcess}})
$v=@{utc=[DateTime]::UtcNow.ToString('o');destination_absent=$true;parent_not_redirected=$true;host_E_free_bytes=(Get-PSDrive E).Free;Laragon_MySQL_processes=$mysql;port3306_listeners=$listeners;SQL_connections=0;SQL_identity_and_UUID='NOT_ACREDITED_NO_ADMINISTRATIVE_CHANNEL_PROVIDED';no_credentials_read=$true;no_DB_or_account_created=$true}
$path='E:\laragon\www\salon-erp\docs\demo-03\host-preflight.json';if(Test-Path -LiteralPath $path){throw 'Preflight evidence exists'}
[IO.File]::WriteAllText($path,($v|ConvertTo-Json -Depth 8));$v|ConvertTo-Json -Depth 8
