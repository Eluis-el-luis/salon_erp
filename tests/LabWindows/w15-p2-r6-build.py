"""Build NEW read-only R6 diagnostic harness from preserved, reviewed predecessors. No VM/SQL action."""
import pathlib
R=pathlib.Path(__file__).resolve().parents[2];T=R/'tests/LabWindows'
def put(name,s):
 p=T/name;assert not p.exists(),name;p.write_text(s,encoding='utf-8')
c=(T/'w15-p2-r4-collector.php').read_text(encoding='utf-8-sig').replace('W15R4','W15R6').replace('W15_R4_TEST','W15_R6_TEST')
c=c.replace("'implicit_ctype_dependency'=>false", "'loaded_extensions'=>get_loaded_extensions(),'PDO_available'=>class_exists('PDO'),'PDO_mysql_available'=>extension_loaded('pdo_mysql'),'implicit_ctype_dependency'=>false")
c=c.replace("'RUNTIME_LOG'=>", """'PACKAGES'=>['/usr/bin/dpkg-query','--show','--showformat=${Package} ${Version}\\n','mysql-community-server-core','mysql-community-server','php8.3-cli'],
        'SYSTEMSTATE'=>['/usr/bin/systemctl','is-system-running'],
        'JOBS'=>['/usr/bin/systemctl','list-jobs','--no-pager','--plain'],
        'KERNEL_WARNINGS'=>['/usr/bin/journalctl','-b','0','-k','-p','warning','--no-pager','-n','60','-o','short-monotonic'],
        'RUNTIME_LOG'=>""")
c=c.replace('function commandSpec(string $name):array {', '''function commandSpec(string $name,?int $pid=null):array {
    if(in_array($name,['LISTENER','NAMESPACE'],true)){
        if($pid===null||$pid<2||$pid>999999999)throw new \\RuntimeException('Invalid endpoint PID');
        $tail=$name==='LISTENER'?['/usr/bin/ss','-H','-ltnp','sport = :3317']:['/usr/sbin/ip','-brief','address'];
        return array_merge(['/usr/bin/timeout','--signal=TERM','3s','/usr/bin/nsenter','--target',(string)$pid,'--net'],$tail);
    }''')
c=c.replace('function nativeCommand(string $name,callable $checkpoint):array {\n    $argv=commandSpec($name);','function nativeCommand(string $name,callable $checkpoint,?int $pid=null):array {\n    $argv=commandSpec($name,$pid);')
c=c.replace('function nativeProbe(string $name,array $state,callable $checkpoint):array {', '''function processIdentity(array $state):bool {
    $p=$state['PROCESS']??[];$s=properties($state['SERVICE']['stdout']??'');$pid=systemdPid($s);
    $args=$p['cmdline']['value']??null;$net=$p['namespace']??null;$base=$p['base_namespace']??null;
    return $pid!==null&&($p['pid']??null)===$pid&&($state['SERVICE']['exit']??-1)===0
      &&($s['ActiveState']??'')==='active'&&($s['SubState']??'')==='running'&&($s['User']??'')==='mysql-w15'&&($s['PrivateNetwork']??'')==='yes'
      &&($p['exe']??null)==='/usr/sbin/mysqld'&&is_string($args)&&explode("\\0",rtrim($args,"\\0"))===['/usr/sbin/mysqld','--defaults-file=/etc/w15/mysql.cnf']
      &&is_string($net)&&is_string($base)&&preg_match('/^net:\\[[0-9]+\\]$/D',$net)&&preg_match('/^net:\\[[0-9]+\\]$/D',$base)&&$net!==$base
      &&($p['binary_sha256']??'')==='a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2'
      &&($p['config_sha256']??'')==='f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc';
}
function nativeProbe(string $name,array $state,callable $checkpoint):array {
    if(in_array($name,['LISTENER','NAMESPACE'],true)){
        if(!processIdentity($state))return ['status'=>'PROCESS_NOT_ACCREDITED','SQL_authorized'=>false];
        return nativeCommand($name,$checkpoint,$state['PROCESS']['pid']);
    }''')
c=c.replace("'release'=>boundedRead('/etc/os-release')", "'boot_id'=>boundedRead('/proc/sys/kernel/random/boot_id'),'release'=>boundedRead('/etc/os-release')")
c=c.replace("'KERNEL_CURRENT','KERNEL_PREVIOUS'", "'LISTENER','NAMESPACE','PACKAGES','SYSTEMSTATE','JOBS','KERNEL_CURRENT','KERNEL_WARNINGS','KERNEL_PREVIOUS'")
c=c.replace("$out['status']='OBSERVED_NOT_SQL_AUTHORITY';", "$out['process_identity_verified']=processIdentity($out['partial']);$out['endpoint_observed']=$out['process_identity_verified']&&($out['partial']['SOCKET']['is_socket']??false)&&($out['partial']['LISTENER']['exit']??-1)===0&&str_contains($out['partial']['LISTENER']['stdout']??'','127.0.0.1:3317');$out['status']='OBSERVED_NOT_SQL_AUTHORITY';")
put('w15-p2-r6-health.php',c)
test=(T/'w15-p2-r4-collector-test.php').read_text(encoding='utf-8-sig').replace('W15R4','W15R6').replace('W15_R4_TEST','W15_R6_TEST').replace('w15-p2-r4-collector.php','w15-p2-r6-health.php').replace("===15)","===21)").replace("===17)","===23)")
test=test.replace('R4 assertion','R6 assertion');put('w15-p2-r6-collector-test.php',test)
observer=(T/'w15-p2-r3-observe.php').read_text(encoding='utf-8-sig').replace('R3','R6').replace('r3','r6')
observer=observer.replace("shell_exec('/usr/bin/systemctl", "shell_exec('/usr/bin/timeout 3s /usr/bin/systemctl")
observer=observer.replace("$options=[PDO::ATTR_ERRMODE", "if(!extension_loaded('pdo_mysql')||!function_exists('posix_geteuid'))throw new RuntimeException('Explicit PDO/POSIX dependencies unavailable');\n    $options=[PDO::ATTR_ERRMODE")
put('w15-p2-r6-observe.php',observer)
s=(T/'w15-p2-r3-run.ps1').read_text(encoding='utf-8-sig').replace('R3','R6').replace('r3','r6')
s=s.replace("-or $before -notmatch 'uart1=\"off\"'", "-or $before -notmatch 'uartmode1=\"server,\\\\\\\\.\\\\pipe\\\\salon-w15-54302c6b-maint\"'")
s=s.replace("$before=VM-R6;", "$before=VM-R6;")
# No UART rebuild/reconfiguration: use the already accredited backend, preserve it on closure.
s=s.replace(' & $vbox modifyvm $vm --uart1 0x3f8 4 --uart-mode1 server "\\\\.\\pipe\\$pipeName";if($LASTEXITCODE -ne 0){throw \'R6 maintenance UART enable\'}\n','')
s=s.replace("$script:approvedMainPid=0;", "$script:approvedMainPid=0;$script:collectorTag=$null;$script:collectorResults=@{};$script:frames=@{};$script:commandInFlight=$false;$shutdownApproved=$false;")
s=s.replace("$php='/usr/bin/php8.3 -n -d extension=posix.so';if($Sql){$php+=' -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so'}", "$php='/usr/bin/php8.3 -n -d extension=posix.so -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so'")
s=s.replace("$script:buffer+=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count)", "$script:buffer+=[Text.Encoding]::UTF8.GetString($script:bytes,0,$count);Receive-R6Frames")
s=s.replace(" $script:buffer='';Send-R6 ($line+\"`n\")", " $script:buffer='';$script:commandInFlight=$true;Send-R6 ($line+\"`n\")")
s=s.replace("try{$ack=Wait-R6 $Tag $Seconds;", "try{$ack=Wait-R6 $Tag $Seconds;$script:commandInFlight=$false;")
point=s.index('function RootRead-R6')
s=s[:point]+'''function Receive-R6Frames {
 if(-not$script:collectorTag){return}
 $pattern='(?m)^W15R6\\|'+[regex]::Escape($run)+'\\|(?<label>FRAME[0-9]+|RESULT)\\|(?<data>[A-Za-z0-9+/=]+)\\r?\\n'
 foreach($m in [regex]::Matches($script:buffer,$pattern)){
  $key=$script:collectorTag+'-'+$m.Groups['label'].Value;$encoded=$m.Groups['data'].Value
  if($script:frames.ContainsKey($key)){if($script:frames[$key] -ne $encoded){throw 'R6 conflicting diagnostic frame'};continue}
  $decoded=[Convert]::FromBase64String($encoded);if([Convert]::ToBase64String($decoded) -ne $encoded){throw 'R6 noncanonical frame'}
  $utf8=New-Object Text.UTF8Encoding($false,$true);$data=$utf8.GetString($decoded)|ConvertFrom-Json
  $path=Join-Path $evidence ($key+'.json');if(Test-Path -LiteralPath $path){throw 'R6 frame cannot overwrite prior evidence'}
  [IO.File]::WriteAllText($path,($data|ConvertTo-Json -Depth 28));$script:frames[$key]=$encoded
  if($m.Groups['label'].Value -eq 'RESULT'){$script:collectorResults[$script:collectorTag]=$data}
  [Console]::WriteLine('R6 checkpoint '+$key+' '+$data.status)
 }
}
''' +s[point:]
s=s.replace(" $ack=Invoke-R6 $cmd ($Tag+'_ACK') -1 90;$frame=Read-W15R1Marker", " if(-not$Sql){$script:collectorTag=$Tag}\n $ack=Invoke-R6 $cmd ($Tag+'_ACK') -1 90\n if(-not$Sql){Receive-R6Frames;$script:collectorTag=$null;if(-not$script:collectorResults.ContainsKey($Tag)){throw 'R6 collector final result missing; checkpoints preserved'};return @{code=$ack.value;data=$script:collectorResults[$Tag]}}\n $frame=Read-W15R1Marker")
# Replace commercial-free stage execution after real transport tests.
start=s.index(" $health=RootRead-R6")
end=s.index('}catch{\n [IO.File]::WriteAllText((Join-Path $evidence \'host-error.json\')',start)
s=s[:start]+''' $health=RootRead-R6 'w15-p2-r6-health.php' 'HEALTH'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-start.json'),($health.data|ConvertTo-Json -Depth 28))
 [IO.File]::WriteAllText((Join-Path $evidence 'stage-gate.json'),(@{run_id=$run;utc=[DateTime]::UtcNow.ToString('o');collector_exit=$health.code;collector_status=$health.data.status;process_verified=$health.data.process_identity_verified;endpoint_observed=$health.data.endpoint_observed;action='Review HEALTH checkpoints; write decision.json with same run_id, sql_permitted and orderly_shutdown_permitted'}|ConvertTo-Json))
 [Console]::WriteLine('R6 AWAITING OFFLINE REVIEW: stage-gate.json; no SQL until decision.json')
 $decisionPath=Join-Path $evidence 'decision.json';$gateWatch=[Diagnostics.Stopwatch]::StartNew()
 while(-not(Test-Path -LiteralPath $decisionPath)){if($gateWatch.Elapsed.TotalSeconds -gt 240){throw 'R6 gate timed out; no SQL or power request'};Start-Sleep -Milliseconds 500}
 $decision=Get-Content -LiteralPath $decisionPath -Raw|ConvertFrom-Json;if($decision.run_id -ne $run){throw 'R6 wrong decision run'}
 $shutdownApproved=($decision.orderly_shutdown_permitted -eq $true)
 if($decision.sql_permitted -eq $true){
  if($health.code -ne 0 -or -not$health.data.process_identity_verified -or -not$health.data.endpoint_observed){throw 'R6 process/endpoint cannot authorize SQL'}
  $script:approvedMainPid=[int]$health.data.partial.PROCESS.pid
  $sql=RootRead-R6 'w15-p2-r6-observe.php' 'SQL' $true;$sqlStatus=$sql.data.status
  [IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),($sql.data|ConvertTo-Json -Depth 26))
 }else{$sqlStatus='OMITTED_AFTER_HEALTH_REVIEW';[IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),(@{run_id=$run;status=$sqlStatus;reason=$decision.reason;PDO_created=$false}|ConvertTo-Json))}
 if($script:commandInFlight){throw 'R6 uncertain command; no further guest action'}
 $healthFinal=RootRead-R6 'w15-p2-r6-health.php' 'HEALTH_FINAL'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-before-shutdown.json'),($healthFinal.data|ConvertTo-Json -Depth 28))
 if($healthFinal.code -ne 0){throw 'R6 final collector incomplete; no power request'}
 $null=Invoke-R6 ("stty '$script:ttyOriginal'") 'TTY_RESTORE';$script:ttyChanged=$false
 if(-not$shutdownApproved){throw 'R6 OS health review did not authorize orderly shutdown; no power action'}
 $shutdownIssued=$true;$shutdown=Invoke-R6 'sudo -n /bin/systemctl poweroff --no-block' 'GUEST_POWEROFF' -1 15
 if($shutdown.value -ne 0){throw 'R6 orderly shutdown request rejected; not repeated'}
 [IO.File]::WriteAllText((Join-Path $evidence 'result.json'),(@{run_id=$run;status='READ_ONLY_DIAGNOSTICS_COMPLETED';SQL_status=$sqlStatus;one_orderly_shutdown_requested=$true;DDL=0;DML=0;GRANT_REVOKE=0;ALTER_USER=0;copy_not_authorized_or_performed=$true}|ConvertTo-Json))
''' + s[end:]
# Safe failure cleanup: never enqueue another command after a timeout, never automatically power off.
s=s.replace("if($script:ttyChanged -and $null -ne $pipe -and $script:ttyOriginal)","if(-not$script:commandInFlight -and $script:ttyChanged -and $null -ne $pipe -and $script:ttyOriginal)")
start=s.index(' if($script:authenticated -and $null -ne $pipe -and -not$shutdownIssued)')
end=s.index(' $clock=[Diagnostics.Stopwatch]',start);s=s[:start]+s[end:]
s=s.replace('while($clock.Elapsed.TotalSeconds -lt 600)', 'while($shutdownIssued -and $clock.Elapsed.TotalSeconds -lt 600)')
s=s.replace(" $shutdownDiag=Diag-R6", " if(-not$shutdownIssued){$info=VM-R6;$off=($info -match 'VMState=\"poweroff\"')}\n $shutdownDiag=Diag-R6")
start=s.index(' & $vbox modifyvm $vm --uart1 off')
end=s.index(' $afterOthers=',start)
s=s[:start]+" $final=VM-R6;if($final -notmatch 'VMState=\"poweroff\"'){throw 'R6 final VM not off'}\n"+s[end:]
s=s.replace('R6 VM off, 8 NICs none, ISO absent, UART disconnected;', 'R6 VM off, 8 NICs none, ISO absent, pre-existing UART configuration unchanged;')
put('w15-p2-r6-run.ps1',s)
# Reuse offline channel assertions against the new actual launcher without VM/SQL.
t=(T/'w15-p2-r3-selftest.ps1').read_text(encoding='utf-8-sig').replace('R3','R6').replace('r3','r6');put('w15-p2-r6-channel-test.ps1',t)
print('Created R6 sources only; no VM/SQL action')
