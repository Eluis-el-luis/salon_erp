"""Prepare NEW R3 diagnostic sources only. Never launch VM/SQL or rewrite prior evidence."""
import pathlib,re
R=pathlib.Path(__file__).resolve().parents[2];T=R/'tests/LabWindows'
source=(T/'w15-p2-r2-run.ps1').read_text(encoding='utf-8-sig')
s=source.replace("param([ValidatePattern('^attempt-[0-9]{2}$')][string]$Attempt='attempt-02')\n",'')
s=s.replace("$phaseEvidence=Join-Path $repo 'docs\\lab-w15-p2-r2';$evidence=Join-Path $phaseEvidence $Attempt","$evidence=Join-Path $repo 'docs\\lab-w15-p2-r3'")
s=s.replace('R2','R3').replace('r2','r3')
s=s.replace("'w15-p2-r3-os.php','w15-p2-r3-directories.php','w15-p2-r3-observe.php'","'w15-p2-r3-health.php','w15-p2-r3-observe.php'")
s=s.replace(".Replace('__DATA_TAG__',$Tag+'_DATA')",".Replace('__DATA_TAG__',$Tag+'_DATA').Replace('__EXPECTED_PID__',[string]$script:approvedMainPid)")
s=s.replace("test \"$w15_r3_pid\" -gt 1 && printf", "test \"$w15_r3_pid\" = '+$script:approvedMainPid+' && printf")
s=s.replace("$proof=@();$channelAccepted", "$script:approvedMainPid=0;$proof=@();$channelAccepted")
start=s.index(" $os=RootRead-R3")
end=s.index(" $null=Invoke-R3 (\"stty",start)
s=s[:start]+''' $channelAccepted=$true
 [IO.File]::WriteAllText((Join-Path $evidence 'channel-live-proof.json'),(@{run_id=$run;accepted=$true;tests=$proof;SQL_writes=0}|ConvertTo-Json -Depth 10))
 [Console]::WriteLine('R3 channel valid; reading service, process, namespace, logs and resources')
 $health=RootRead-R3 'w15-p2-r3-health.php' 'HEALTH'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-start.json'),($health.data|ConvertTo-Json -Depth 22))
 if($health.code -ne 0 -or $health.data.status -ne 'OBSERVED'){throw 'R3 OS diagnostic blocked'}
 if($health.data.ready_for_SQL){
  $script:approvedMainPid=[int]$health.data.process.main_pid
  [Console]::WriteLine('R3 process/socket/listener accredited; fixed SELECT/SHOW catalogue only')
  $sql=RootRead-R3 'w15-p2-r3-observe.php' 'SQL' $true;$sqlStatus=$sql.data.status
  [IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),($sql.data|ConvertTo-Json -Depth 22))
 }else{
  $sqlStatus='OMITTED_SERVICE_PROCESS_OR_LISTENER_UNACCREDITED'
  [IO.File]::WriteAllText((Join-Path $evidence 'sql-observation.json'),(@{status=$sqlStatus;PDO_constructed=$false;SQL_writes=0}|ConvertTo-Json))
 }
 [Console]::WriteLine('R3 capturing final pre-shutdown service health; no MySQL start/restart/repair requested')
 $healthFinal=RootRead-R3 'w15-p2-r3-health.php' 'HEALTH_FINAL'
 [IO.File]::WriteAllText((Join-Path $evidence 'health-before-shutdown.json'),($healthFinal.data|ConvertTo-Json -Depth 22))
''' + s[end:]
s=s.replace("status='CHANNEL_AND_DIRECTORIES_ACREDITED'","status='READ_ONLY_DIAGNOSTICS_RECORDED'")
s=s.replace("directories_accepted=$true;","directories_accepted=$false;")
# Replace closure: exactly one shutdown request, no ACPI retry or forced shutdown.
start=s.index(' if($null -ne $pipe){$pipe.Dispose()};',s.index('}finally{\n if($script:ttyChanged'))
s=s[:start]+''' $clock=[Diagnostics.Stopwatch]::StartNew();$off=$false;$last=0;$serialFailure=$null
 while($clock.Elapsed.TotalSeconds -lt 600){
  $info=VM-R3;if($info -match 'VMState="poweroff"'){$off=$true;break}
  if($null -ne $pipe -and $null -eq $serialFailure){try{Pump-R3}catch{$serialFailure=$_.Exception.Message}}
  else{Start-Sleep -Milliseconds 500}
  if($clock.Elapsed.TotalSeconds -gt $last+20){[Console]::WriteLine('R3 observing single orderly shutdown '+[int]$clock.Elapsed.TotalSeconds+'s');$last=$clock.Elapsed.TotalSeconds}
  if($script:buffer.Length -gt 100000){$script:buffer=$script:buffer.Substring($script:buffer.Length-100000)}
 }
 $shutdownDiag=Diag-R3
 # Retain bounded technical shutdown output ONLY after authentication; never password/login transcript.
 $technical='';if($script:authenticated){$technical=$script:buffer;if($technical.Length -gt 48000){$technical=$technical.Substring($technical.Length-48000)};$technical=[regex]::Replace($technical,'(?i)((?:password|passwd|pin|secret|token|authorization)\\s*[:=]\\s*)[^\\s]+','$1<REDACTED>');$technical=[regex]::Replace($technical,'[A-Za-z0-9+/=]{100,}','<LONG_TOKEN_OR_BASE64_REDACTED>')}
 [IO.File]::WriteAllText((Join-Path $evidence 'shutdown-observation.json'),(@{run_id=$run;single_request_issued=$shutdownIssued;poweroff=$off;wait_seconds=$clock.Elapsed.TotalSeconds;serial_error=$serialFailure;diagnostic=$shutdownDiag;technical_post_authentication=$technical;force_used=$false;repeat_request=$false}|ConvertTo-Json -Depth 12))
 if($null -ne $pipe){$pipe.Dispose()};$script:buffer=$null;$password=$null;$script:authenticated=$false
 if(-not$off){[IO.File]::WriteAllText((Join-Path $evidence 'vm-still-running.txt'),$info);throw 'R3 orderly shutdown unconfirmed; stopped without repeat, reset or force; further intervention requires authorization'}
 & $vbox modifyvm $vm --uart1 off --uart-mode1 disconnected;if($LASTEXITCODE -ne 0){throw 'R3 UART closure failed'};$final=VM-R3
 if($final -notmatch 'VMState="poweroff"' -or $final -notmatch 'uart1="off"'){throw 'R3 unsafe final state'}
 $afterOthers=@(& $vbox list vms|Where-Object {$_ -notmatch [regex]::Escape($vm)});if(Compare-Object ($others|Sort-Object) ($afterOthers|Sort-Object)){throw 'R3 other VM registrations changed'}
 [IO.File]::WriteAllText((Join-Path $evidence 'vm-after.txt'),$final);[Console]::WriteLine('R3 VM off, 8 NICs none, ISO absent, UART disconnected; other VM registrations unchanged')
}
'''
# No top-level source reads of P2/R1 or SQL installer.
dest=T/'w15-p2-r3-run.ps1';assert not dest.exists();dest.write_text(s,encoding='utf-8')
o=(T/'w15-p2-r2-observe.php').read_text(encoding='utf-8-sig')
old="$pid=trim(file_get_contents('/run/w15-mysql/mysqld.pid'));if(!preg_match('/^[0-9]+$/D',$pid)||(int)$pid<2||readlink('/proc/'.$pid.'/exe')!=='/usr/sbin/mysqld')throw new RuntimeException('MySQL process identity mismatch');"
new="""$systemd=shell_exec('/usr/bin/systemctl show w15-mysql.service -p MainPID --value');
    if(!is_string($systemd))throw new RuntimeException('systemd MainPID observation failed; PID not fabricated');
    $pid=trim($systemd);if(!preg_match('/^[0-9]+$/D',$pid)||(int)$pid<2||(string)$pid!=='__EXPECTED_PID__'||readlink('/proc/'.$pid.'/exe')!=='/usr/sbin/mysqld')throw new RuntimeException('MySQL process identity mismatch');
    $args=file_get_contents('/proc/'.$pid.'/cmdline');if($args===false||explode(\"\\0\",rtrim($args,\"\\0\"))!==['/usr/sbin/mysqld','--defaults-file=/etc/w15/mysql.cnf'])throw new RuntimeException('MySQL process arguments mismatch');"""
assert old in o;o=o.replace(old,new).replace('R2','R3').replace('r2','r3')
dest=T/'w15-p2-r3-observe.php';assert not dest.exists();dest.write_text(o,encoding='utf-8')
t=(T/'w15-p2-r2-selftest.ps1').read_text(encoding='utf-8-sig')
t=t[t.index("$ErrorActionPreference="):].replace("$dir=Join-Path (Join-Path $repo 'docs\\lab-w15-p2-r2') $Attempt","$dir=Join-Path $repo 'docs\\lab-w15-p2-r3'").replace('R2','R3').replace('r2','r3')
dest=T/'w15-p2-r3-selftest.ps1';assert not dest.exists();dest.write_text(t,encoding='utf-8')
print('Created R3 launcher, observer, offline channel tests; prior sources untouched')
