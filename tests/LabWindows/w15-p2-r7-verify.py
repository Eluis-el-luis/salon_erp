"""R7 offline tests, evidence verification and delivery seal. No VM or SQL access."""
import pathlib,json,hashlib,subprocess,re,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r7';T=R/'tests/LabWindows'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
base=read(D/'preservation-before.json');changed=[p for p,h in base.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
for p,h in read(R/'docs/lab-w15-p2-r6/delivery-files.json')['files'].items():assert sha(R/p)==h,p
php='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
test=json.loads(subprocess.check_output([php,'-n',str(T/'w15-p2-r7-probes-test.php')],text=True));assert test['passed']and test['assertions']==67
test['source_sha256']=sha(T/'w15-p2-r7-probes.php');test['test_sha256']=sha(T/'w15-p2-r7-probes-test.php');save('probes-selftest.json',test)
program="require 'tests/LabWindows/w15-p2-r7-probes.php'; $r=[]; foreach(W15R7\\Probe::cases() as $p){$s=W15R7\\spec($p,123); if($s['pid']!==null){$s['pid']='FROM_FRESH_MAINPID';$s['path']=str_replace('/proc/123','/proc/{FRESH_MAINPID}',$s['path']);} $r[]=$s;} echo json_encode($r);"
plans=json.loads(subprocess.check_output([php,'-n','-r',program],cwd=str(R),text=True));assert len(plans)==9
save('split-probes-plan.json',{'scope':'OFFLINE_PLAN_ONLY_NOT_EXECUTED_IN_GUEST','source_sha256':sha(T/'w15-p2-r7-probes.php'),'one_probe_per_invocation':True,'hashes_deferred':True,'no_native_runner_armed':True,'plans':plans})
for name in ['w15-p2-r7-host.ps1','w15-p2-r7-channel.ps1','w15-p2-r7-final-host.ps1']:
 s=(T/name).read_text(encoding='utf-8')
 assert not re.search(r'\b(?:startvm|modifyvm|guestcontrol|Stop-Process|taskkill)\b',s,re.I),name
 assert not re.search(r'controlvm[^\n]*(?:poweroff|reset|acpipowerbutton)',s,re.I),name
 if 'channel'in name:
  assert 'w15-p2-r6-health.php'not in s and '/usr/sbin/mysqld'not in s and 'hash_file('not in s
probe=(T/'w15-p2-r7-probes.php').read_text(encoding='utf-8');assert not re.search(r'\b(?:file_get_contents|hash_file|proc_open|shell_exec|exec|file_put_contents|fwrite)\s*\(',probe)
channel=read(D/'channel-result.json');final=read(D/'final-host.json');resources=read(D/'host-resources.json');process=read(D/'processes.json')
assert channel['status']=='NO_RELIABLE_EXISTING_SHELL_GUEST_READS_OMITTED'and channel['observed_characters']==0 and channel['guest_commands_sent']==0 and channel['client_closed']
assert channel['R6_PHP']=='UNKNOWN'and not channel['backend_changed']and not channel['credentials_read']and channel['blank_probe_bytes']==1
assert final['state']=='running'and final['NIC_none_count']==8
before=(D/'vm-before.txt').read_text(encoding='utf-8-sig');after=(D/'vm-final.txt').read_text(encoding='utf-8-sig')
keys=['UUID','name','memory','cpus','VMState','VMStateChangeTime','uart1','uartmode1']+['nic'+str(i)for i in range(1,9)]+['"W15-SATA-ImageUUID-0-0"','"W15-SATA-1-0"','"W15-SATA-2-0"']
for k in keys:
 a=re.search(r'(?m)^'+re.escape(k)+r'=(.*)$',before);b=re.search(r'(?m)^'+re.escape(k)+r'=(.*)$',after);assert a and b and a.group(1)==b.group(1),k
assert 'SharedFolderName'not in after and 'Forwarding('not in after
save('frame-observation.json',{'source':'Manual inspection of read-only screenshotpng capture via view_image; no guest input','sha256':sha(D/'current-frame.png'),'same_PNG_as_R6_boot_observation':sha(D/'current-frame.png')==sha(R/'docs/lab-w15-p2-r6/boot-observation.png'),'visible_message':'user journal corrupted OR uncleanly shut down; login screen text may be stale','does_not_accredit_live_prompt_or_InnoDB_corruption':True})
save('references.json',{'consulted_UTC_date':'2026-12-06','source':'https://docs.oracle.com/en/virtualization/virtualbox/7.2/user/Troubleshooting.html','purpose':'VirtualBox/Hyper-V coexistence hypothesis only; not a diagnosis of this VM or authorization to change host security'})
summary={'run_id':read(D/'authorization.json')['run_id'],'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'SQL_DDL_verdict':'NO_GO','recommendation':'B_PRESERVE_W15_AND_REQUEST_SEPARATE_PLATFORM_CONTROL','alternative_C':'CONDITIONAL_NO_AUTOMATIC_NEW_VM_OR_REBUILD','VM_last_accredited_state':final['state'],'VM_observation_UTC':final['utc'],'VBox_bound_PIDs':[p['pid']for p in process['VM_bound_processes']],'channel_server_PID':channel['server_pid'],'channel_response_characters':0,'guest_commands_sent':0,'blank_UART_probe_bytes':1,'guest_authentication_attempts':0,'R6_PHP_reconciliation':'UNKNOWN_NO_CURRENT_GUEST_RESPONSE_NO_UNIQUE_R6_OS_PID_START_TOKEN','MySQL_MainPID_380':'R6_HISTORY_ONLY_NOT_USED_AS_CURRENT_IDENTITY','own_R7_SQL_connections':0,'power_start_shutdown_reset_force_KILL_requests':0,'UART_reconfiguration':0,'R6_PROCESS_replays_or_reads':0,'split_probes_native_executions':0,'split_probes_offline_assertions':67,'prepared_plans':9,'hard_kernel_timeout_proven':False,'previous_files_preserved':len(base),'changed_files':changed,'VM_configuration_keys_unchanged':keys,'current_guest_kernel_or_MySQL_health_accredited':False,'no_automatic_next_phase':True}
save('verification.json',summary)
files=[p for p in D.rglob('*')if p.is_file()and p.name!='delivery-files.json']+list(T.glob('w15-p2-r7-*'))+[R/'docs/LAB_W15_P2_R7_RECONCILIACION_PROCESO_VM.md']
save('delivery-files.json',{'run_id':summary['run_id'],'verdict':'NO_GO_SQL_CHOOSE_B','files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}})
print(json.dumps(summary,ensure_ascii=False))
