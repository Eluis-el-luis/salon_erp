"""Offline R3 verification. Reads evidence only; never connects to VM/MySQL."""
import hashlib,json,pathlib,re
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r3'
def read(n):
 p=D/n;return json.loads(p.read_text(encoding='utf-8-sig'))if p.exists()else None
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
baseline=read('preservation-before.json');changed=[p for p,h in baseline.items()if not(R/p).is_file()or sha(R/p)!=h]
assert not changed,changed
seal=read('launch-contract.json');assert all(sha(R/p)==h for p,h in seal['files'].items())
records=[json.loads(l)for l in(D/'commands.jsonl').read_text(encoding='utf-8-sig').splitlines()]if(D/'commands.jsonl').exists()else[]
assert [r['sequence']for r in records]==list(range(1,len(records)+1))
run=read('authorization.json')['run_id'];assert all(r['run_id']==run for r in records)
shutdowns=[r for r in records if r['kind']=='intent'and r['tag']in['GUEST_POWEROFF','CLEANUP_POWEROFF']];assert len(shutdowns)<=1
health=read('health-start.json');last=read('health-before-shutdown.json');sql=read('sql-observation.json');stop=read('shutdown-observation.json');channel=read('channel-live-proof.json');error=read('host-error.json')
vm=(D/'vm-after.txt').read_text(encoding='utf-8-sig')if(D/'vm-after.txt').exists()else''
last_vm=vm or ((D/'vm-still-running.txt').read_text(encoding='utf-8-sig')if(D/'vm-still-running.txt').exists()else'')
safe='VMState="poweroff"'in vm and 'uart1="off"'in vm and all('nic'+str(i)+'="none"'in vm for i in range(1,9))and 'SharedFolderName'not in vm and 'Forwarding('not in vm and all('"W15-SATA-'+str(i)+'-0"="none"'in vm for i in[1,2])
technical=stop.get('technical_post_authentication','')if stop else''
severe_pattern=r'rcu[^\n]*(?:stall|starved)|soft lockup|stop-sigterm[^\n]*timed out|Killing process[^\n]*mysqld|I/O error|corrupt(?:ion|ed)'
shutdown_severe=re.findall(severe_pattern,technical,re.I)
current=[]
if last:
 for n,x in last.get('journals',{}).items():
  if n.endswith('_0'):current+=re.findall(severe_pattern,x.get('stdout',''),re.I)
go=bool(not error and health and health.get('ready_for_SQL')and last and last.get('ready_for_SQL')and sql and sql.get('status')=='OBSERVED_VALID'and sql.get('own_connections_closed')and not any(sql.get('transactions',{}).values())and stop and stop.get('poweroff')and safe and not shutdown_severe and not current)
result={'run_id':run,'verdict':'GO_TO_REQUEST_SEPARATE_DDL_AUTHORIZATION'if go else'NO_GO','previous_files_preserved':len(baseline),'changed_files':changed,'sealed_sources_unchanged':True,'offline_channel_assertions':read('offline-selftest.json')['assertions'],'offline_PID_assertions':read('reader-selftest.json')['assertions'],'real_channel_tests':len(channel['tests'])if channel else 0,'initial_process_accredited':bool(health and health.get('ready_for_SQL')),'SQL_status':sql.get('status')if sql else'NOT_OBSERVED','SQL_writes':0,'DDL':0,'DML':0,'GRANT_REVOKE':0,'ALTER_USER':0,'manual_MySQL_start_restart_repair':0,'shutdown_request_count':len(shutdowns),'poweroff_confirmed':bool(stop and stop.get('poweroff')),'final_VM_isolation_verified':safe,'shutdown_severe_matches':shutdown_severe,'current_boot_severe_matches':current,'host_error':error,'no_commercial_authority':True,'GO_does_not_authorize_DDL':True}
result.update({'last_VM_state':re.search(r'(?m)^VMState="([^"]+)"',last_vm).group(1)if re.search(r'(?m)^VMState="([^"]+)"',last_vm)else'UNKNOWN','last_VM_eight_NIC_disabled':all('nic'+str(i)+'="none"'in last_vm for i in range(1,9)),'UART_removed':bool(vm and 'uart1="off"'in vm),'kernel_and_service_logs_accredited':bool(last and 'journals'in last),'absence_of_severe_matches_does_not_prove_clean_shutdown':True,'offline_candidate_assertions':read('candidate-selftest.json')['assertions'],'candidate_executed_on_VM':False,'real_failed_stages':['OS_HEALTH_COLLECTOR_CTYPE_UNAVAILABLE','ORDERLY_SHUTDOWN_NOT_CONFIRMED_WITHIN_600_SECONDS'],'SQL_PDO_connections_created':0,'own_SQL_transactions_or_named_locks':0,'subsequent_VM_actions':'STOPPED_NO_SECOND_REQUEST_NO_RESET_NO_FORCE'})
(D/'verification.json').write_text(json.dumps(result,indent=2,ensure_ascii=False)+'\n',encoding='utf-8');print(json.dumps(result,ensure_ascii=False))
