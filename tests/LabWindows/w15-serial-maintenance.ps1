param([ValidateSet('offline','diagnose','recover')][string]$Mode='offline')
$ErrorActionPreference='Stop'
$stamp=[DateTime]::UtcNow.ToString('yyyyMMddTHHmmssfff')
$root='E:\salon-lab-w15';$pipeName='salon-w15-54302c6b-maint';$vm='54302c6b-b278-4411-aa44-07b6283e9a90'
$pipe=New-Object IO.Pipes.NamedPipeClientStream('.', $pipeName,[IO.Pipes.PipeDirection]::InOut,[IO.Pipes.PipeOptions]::Asynchronous)
$pipe.Connect(30000)
Add-Type @'
using System; using System.Runtime.InteropServices;
public static class W15PipeIdentity { [DllImport("kernel32.dll", SetLastError=true)] public static extern bool GetNamedPipeServerProcessId(IntPtr pipe,out uint process); }
'@
[uint32]$serverId=0
if(-not[W15PipeIdentity]::GetNamedPipeServerProcessId($pipe.SafePipeHandle.DangerousGetHandle(),[ref]$serverId)){throw 'Pipe server identity unavailable'}
$found=$false;$next=$serverId;$chain=@()
foreach($n in 1..5){
 $p=Get-CimInstance Win32_Process -Filter "ProcessId=$next"
 if(-not$p -or $p.ExecutablePath -notlike 'C:\Program Files\Oracle\VirtualBox\*'){break}
 $chain+=@{pid=$p.ProcessId;ppid=$p.ParentProcessId;executable=$p.ExecutablePath}
 if($p.CommandLine -like "*$vm*"){$found=$true}
 $next=$p.ParentProcessId
}
if(-not$found){$pipe.Dispose();throw 'Pipe not owned by the new W15 VM process chain'}
@{vm_uuid=$vm;pipe_server_id=$serverId;chain=$chain;credential_transport='anonymous private pipe; never argv, output or transcript'}|ConvertTo-Json -Depth 5|Set-Content -LiteralPath "$root\evidence\serial-maintenance-channel-$Mode-$stamp.json"
$script:buffer='';$script:all='';$script:pending=$null;$script:bytes=New-Object byte[] 8192
function Wait-W15([string]$Pattern,[int]$Seconds){
 $timer=[Diagnostics.Stopwatch]::StartNew();$last=0
 while($timer.Elapsed.TotalSeconds -lt $Seconds){
  if($script:buffer -match $Pattern){return}
  if($null -eq $script:pending){$script:pending=$pipe.ReadAsync($script:bytes,0,$script:bytes.Length)}
  if($script:pending.Wait(1000)){
   $count=$script:pending.Result;$script:pending=$null
   if($count -eq 0){throw 'Own serial channel closed'}
   $chunk=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count);$script:buffer+=$chunk;$script:all+=$chunk
  }
  if($timer.Elapsed.TotalSeconds -gt $last+30){[Console]::WriteLine('W15 private serial wait: '+[int]$timer.Elapsed.TotalSeconds+'s');$last=$timer.Elapsed.TotalSeconds}
 }
 throw ('Bounded own serial timeout for closed marker '+$Pattern+'; private buffer not published')
}
function Send-W15([string]$Text){
 $data=[Text.Encoding]::UTF8.GetBytes($Text)
 for($start=0;$start -lt $data.Length;$start+=32){$len=[Math]::Min(32,$data.Length-$start);$pipe.Write($data,$start,$len);$pipe.Flush();[Threading.Thread]::Sleep(5)}
}
function Install-W15OfflineSource([string]$Name){
 if($Name -notin @('w15-outside-probe.php','w15-offline-maintenance.sh')){throw 'Closed offline source allowlist'}
 $target=if($Name -eq 'w15-offline-maintenance.sh'){'/opt/w15/bootstrap/w15-offline-verification.sh'}else{'/opt/w15/bootstrap/'+$Name}
 $data=[Text.Encoding]::UTF8.GetBytes([IO.File]::ReadAllText((Join-Path $PSScriptRoot $Name)).Replace("`r`n","`n"))
 $sha=[Security.Cryptography.SHA256]::Create();$hash=([BitConverter]::ToString($sha.ComputeHash($data))).Replace('-','').ToLowerInvariant();$sha.Dispose()
 $script:buffer='';Send-W15 ("if sudo -n test -e '$target'; then if printf '%s\n' '$hash  $target' | sudo -n sha256sum --check --status; then printf '\nW15|SOURCE_EXISTS|$Name\n'; else printf '\nW15|SOURCE_CONFLICT|$Name\n'; fi; else sudo -n install -m 0600 /dev/null '$target' && printf '\nW15|SOURCE_START|$Name\n'; fi`n")
 Wait-W15 ("(?m)^W15\|SOURCE_(START|EXISTS|CONFLICT)\|"+[regex]::Escape($Name)+"\r?`n") 30
 if($script:buffer -match ("(?m)^W15\|SOURCE_CONFLICT\|"+[regex]::Escape($Name)+"\r?`n")){throw 'Existing own source differs; no overwrite'}
 if($script:buffer -match ("(?m)^W15\|SOURCE_EXISTS\|"+[regex]::Escape($Name)+"\r?`n")){[Console]::WriteLine('W15 existing fixed source SHA256 verified: '+$Name);return}
 for($offset=0;$offset -lt $data.Length;$offset+=512){
  $count=[Math]::Min(512,$data.Length-$offset);$chunk=[Convert]::ToBase64String($data,$offset,$count)
  $script:buffer='';Send-W15 ("printf '%s' '$chunk' | base64 -d | sudo -n tee -a '$target' >/dev/null && printf '\nW15|SOURCE_CHUNK|$offset\n'`n")
  Wait-W15 ("(?m)^W15\|SOURCE_CHUNK\|"+$offset+"\r?`n") 30
 }
 $sha=[Security.Cryptography.SHA256]::Create();$hash=([BitConverter]::ToString($sha.ComputeHash($data))).Replace('-','').ToLowerInvariant();$sha.Dispose()
 $script:buffer='';Send-W15 ("printf '%s\n' '$hash  $target' | sudo -n sha256sum --check --status && printf '\nW15|SOURCE_HASH|$Name\n'`n")
 Wait-W15 ("(?m)^W15\|SOURCE_HASH\|"+[regex]::Escape($Name)+"\r?`n") 30
 [Console]::WriteLine('W15 fixed offline source SHA256 verified: '+$Name)
}
try{
 # Cancel only the private console's unfinished input from our prior transfer, never a DB service.
 Send-W15 (([char]3)+"`n")
 Wait-W15 'login:|w15prov@salon-w15[^\r\n]*\$' 900
 if($script:buffer -match 'w15prov@salon-w15[^\r\n]*\$'){
  $script:buffer='';Send-W15 "exit`n";Wait-W15 'login:' 30
 }
 $script:buffer='';Send-W15 "w15prov`n"
 Wait-W15 '[Pp]assword:' 30
 $script:buffer=''
 # Secret stays in process memory and authenticated private console input only.
 $password=[IO.File]::ReadAllText("$root\private\w15prov.pass")
 Send-W15 ($password+"`n");$password=$null
 Wait-W15 'w15prov@salon-w15[^\r\n]*\$' 60
 [Console]::WriteLine('W15 private OS maintenance authentication succeeded')
 if($Mode -eq 'recover'){
  $index=0
  foreach($name in @('w15-guest-admin-r2.php','w15-finish-after-accounts.sh')){
   $target='/opt/w15/bootstrap/'+$name
   $data=[Text.Encoding]::UTF8.GetBytes([IO.File]::ReadAllText((Join-Path $PSScriptRoot $name)).Replace("`r`n","`n"))
   $script:buffer='';Send-W15 ("sudo -n test ! -e '$target' && sudo -n install -m 0600 /dev/null '$target' && printf '\nW15|TRANSFER_START|$index\n'`n")
   Wait-W15 ("(?m)^W15\|TRANSFER_START\|"+$index+"\r?`n") 30
   for($offset=0;$offset -lt $data.Length;$offset+=512){
    $count=[Math]::Min(512,$data.Length-$offset);$chunk=[Convert]::ToBase64String($data,$offset,$count);$index++
    $script:buffer='';Send-W15 ("printf '%s' '$chunk' | base64 -d | sudo -n tee -a '$target' >/dev/null && printf '\nW15|TRANSFER|$index\n'`n")
    Wait-W15 ("(?m)^W15\|TRANSFER\|"+$index+"\r?`n") 30
   }
   $sha=[Security.Cryptography.SHA256]::Create();$hash=([BitConverter]::ToString($sha.ComputeHash($data))).Replace('-','').ToLowerInvariant();$sha.Dispose()
   $script:buffer='';Send-W15 ("printf '%s\n' '$hash  $target' | sudo -n sha256sum --check --status && printf '\nW15|TRANSFER_HASH|$index\n'`n")
   Wait-W15 ("(?m)^W15\|TRANSFER_HASH\|"+$index+"\r?`n") 30
   [Console]::WriteLine('W15 fixed source transferred and SHA256 verified: '+$name)
  }
  $script:buffer='';Send-W15 "sudo -n /bin/bash /opt/w15/bootstrap/w15-finish-after-accounts.sh`n"
  Wait-W15 'W15\|RECOVERY_COMPLETE\|' 300
  foreach($m in [regex]::Matches($script:all,'W15\|PUBLIC_EVIDENCE\|(provisioned)\|([A-Za-z0-9+/=]+)')){
   $dest="$root\evidence\provisioned-public-evidence.tar.gz";if(Test-Path -LiteralPath $dest){throw 'No attestation overwrite'}
   [IO.File]::WriteAllBytes($dest,[Convert]::FromBase64String($m.Groups[2].Value))
  }
  [regex]::Matches($script:all,'W15\|(?:PHP_CAPABILITY|SQL_IDENTITY|RECOVERY_COMPLETE)\|[^\r\n]*')|ForEach-Object {[Console]::WriteLine($_.Value)}
  $script:buffer='';Send-W15 "exit`n";Wait-W15 'login:' 30;$pipe.Dispose()
  & 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' controlvm $vm changeuartmode1 file "$root\private\serial-post-recovery.log"
  if($LASTEXITCODE -ne 0){throw 'Own recovery console closure'}
  return
 }
 if($Mode -eq 'offline'){
  Install-W15OfflineSource 'w15-outside-probe.php'
  Install-W15OfflineSource 'w15-offline-maintenance.sh'
  $script:buffer='';Send-W15 "sudo -n /bin/bash /opt/w15/bootstrap/w15-offline-verification.sh`n"
 }else{
  $payload=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes([IO.File]::ReadAllText((Join-Path $PSScriptRoot 'w15-diagnose-guest.sh')).Replace("`r`n","`n")))
  if($payload.Length -gt 3800){throw 'Fixed console payload exceeds canonical TTY line bound'}
  $script:buffer='';Send-W15 ("printf '%s' '"+$payload+"' | base64 -d | sudo -n /bin/bash`n")
 }
 if($Mode -eq 'diagnose'){
  Wait-W15 'W15\|DIAGNOSTIC_COMPLETE\|' 120
  $public=@([regex]::Matches($script:all,'W15\|(?:PROCESS_DIAG|THREAD_DIAG|IO_DIAG|IO_DIAG_AFTER|LOG_METADATA|MYSQL_EVENT_DIAG|SERVICE_DIAG|SOURCE_METADATA|SOURCE_HASH_DIAG|DIAGNOSTIC_COMPLETE)\|[^\r\n]*')|ForEach-Object {$_.Value})
  $public|ForEach-Object {[Console]::WriteLine($_)}
  $public|ConvertTo-Json|Set-Content -LiteralPath "$root\evidence\guest-initialization-diagnostic-$stamp.json"
  $script:buffer='';Send-W15 "exit`n";Wait-W15 'login:' 30
  $pipe.Dispose()
  & 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' controlvm $vm changeuartmode1 file "$root\private\serial-post-diagnostic-$stamp.log"
  if($LASTEXITCODE -ne 0){throw 'Own serial file backend restore failed'}
  return
 }
 Wait-W15 'W15\|MAINTENANCE_CHECKS_COMPLETE\|' 900
 $matches=[regex]::Matches($script:all,'W15\|PUBLIC_EVIDENCE\|(offline|final)\|([A-Za-z0-9+/=]+)')
 foreach($m in $matches){
  $name=$m.Groups[1].Value;$dest="$root\evidence\$name-public-evidence.tar.gz"
  if(-not(Test-Path -LiteralPath $dest)){[IO.File]::WriteAllBytes($dest,[Convert]::FromBase64String($m.Groups[2].Value))}
 }
 [Console]::WriteLine('W15 offline public evidence captured; no raw console transcript retained')
 $script:buffer='';Send-W15 "exit`n";Wait-W15 'login:' 30;$pipe.Dispose()
 & 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' controlvm $vm acpipowerbutton
 if($LASTEXITCODE -ne 0){throw 'Own final graceful shutdown request failed'}
}finally{$script:buffer=$null;$script:all=$null;$pipe.Dispose()}
