"""R4 offline tests, preservation and final evidence. No VM or SQL access."""
import hashlib,json,pathlib,subprocess,re,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r4';T=R/'tests/LabWindows'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
php='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
for test,out,expected in [('w15-p2-r3-candidate-test.php','r3-candidate-recheck.json',31),('w15-p2-r4-collector-test.php','collector-selftest.json',76)]:
 args=[php,'-n','-d','disable_functions=ctype_digit'+(',posix_geteuid'if expected==76 else''),str(T/test)]
 run=subprocess.run(args,capture_output=True,text=True);assert run.returncode==0,(run.stdout,run.stderr)
 v=json.loads(run.stdout);assert v['passed']and v['assertions']==expected;v['argv']=args;save(out,v)
lint=subprocess.run([php,'-n','-l',str(T/'w15-p2-r4-collector.php')],capture_output=True,text=True);assert lint.returncode==0
s=(T/'w15-p2-r4-collector.php').read_text(encoding='utf-8')
assert not re.search(r'\b(?:file_put_contents|fwrite|unlink|rename|mkdir|chmod|chown)\s*\(',s)
assert 'new PDO'not in s and 'ctype_digit('not in s and 'shell_exec('not in s
assert 'stream_get_contents($pipes[1],4096)'in s and "ini_set('memory_limit','32M')"in s
assert 'WORKER_STILL_RUNNING'in s and 'hard completion deadline not guaranteed'in s
for name in ['w15-p2-r4-host.ps1','w15-p2-r4-channel.ps1']:
 script=(T/name).read_text(encoding='utf-8')
 assert not re.search(r'\b(?:startvm|modifyvm|controlvm|guestcontrol|Stop-Process|taskkill)\b',script,re.I),name
base=read(D/'preservation-before.json');changed=[p for p,h in base.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
for p,h in read(R/'docs/lab-w15-p2-r3/delivery-files.json')['files'].items():assert sha(R/p)==h,p
host=read(D/'host-result.json');channel=read(D/'existing-channel.json');process=read(D/'processes.json');resources=read(D/'host-resources.json')
info=(D/'vm-after-host.txt').read_text(encoding='utf-8-sig')
assert host['state']=='running'and host['no_VM_action']and host['no_guest_or_SQL_action']
assert all('nic'+str(i)+'="none"'in info for i in range(1,9))
assert channel['client_closed']and not channel['backend_rebuilt']and channel['guest_commands_sent']==0 and not channel['credentials_read']
summary={'run_id':read(D/'authorization.json')['run_id'],'verdict':'NO_GO','VM_last_accredited_state':host['state'],'VM_state_changed_by_R4':False,'VM_bound_PIDs':[p['pid']for p in process['VM_bound_processes']],'host_CPU_load_snapshot_percent':resources['CPU'][0]['LoadPercentage'],'host_free_memory_KiB':resources['free_memory_KiB'],'channel':channel['status'],'guest_safe_operational_state_accredited':False,'MySQL_health_accredited':False,'new_kernel_or_MySQL_log_observation':False,'SQL_connections':0,'DDL':0,'DML':0,'GRANT_REVOKE':0,'ALTER_USER':0,'shutdown_reset_start_force_requests':0,'previous_files_preserved':len(base),'changed_files':changed,'R3_candidate_recheck_assertions':31,'R4_collector_offline_assertions':76,'collector_executed_in_guest':False,'guest_exact_PHP_command_validation':'PENDING_SAFE_GUEST_ACCESS','hard_time_bound_for_uninterruptible_kernel_IO':'NOT_GUARANTEED_NO_OPERATIONAL_ACCREDITATION','NIC_slots_disabled':8,'UART_existing_not_changed':True,'no_automatic_next_phase':True,'utc':datetime.datetime.now(datetime.timezone.utc).isoformat()}
save('verification.json',summary)
save('harness-incidents.json',{'first_host_launcher_invocation':'PowerShell ParserError MissingEndCurlyBrace; no statement executed and no host-observation marker created','correction':'closed foreach/try block, validated PowerShell AST offline, then ran observation once','VM_mutation_or_SQL_result_from_parser_failure':False,'source_hash_before_fix':'not retained; not invented','current_host_script_sha256':sha(T/'w15-p2-r4-host.ps1')})
print(json.dumps(summary,ensure_ascii=False))
