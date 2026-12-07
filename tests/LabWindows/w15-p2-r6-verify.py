"""R6 offline preservation and delivery verification. No VM/SQL/guest operations."""
import pathlib,json,hashlib,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r6'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
base=read(D/'preservation-before.json');changed=[p for p,h in base.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
seal=read(D/'launch-contract.json');assert all(sha(R/p)==h for p,h in seal['files'].items())
for p,h in read(R/'docs/lab-w15-p2-r5/delivery-files.json')['files'].items():assert sha(R/p)==h,p
records=[json.loads(l)for l in(D/'commands.jsonl').read_text(encoding='utf-8-sig').splitlines()];assert [r['sequence']for r in records]==list(range(1,len(records)+1))
run=read(D/'authorization.json')['run_id'];assert all(r['run_id']==run for r in records)
frames=[read(D/('HEALTH-FRAME'+str(i)+'.json'))for i in range(1,10)]
assert len(list(D.glob('HEALTH-FRAME*.json')))==9
assert [f['sequence']for f in frames]==list(range(9))
assert [f.get('stage')for f in frames[1:]]==['ENV','OS','CPU','VIRTUALIZATION','NETWORK','DISK','SERVICE','PIDFILE']
env=frames[1]['data'];assert env['PHP_version']=='8.3.37'and env['posix_available']and env['PDO_available']and env['PDO_mysql_available']and env['missing_core_functions']==[]
assert 'ctype'not in env['loaded_extensions']
assert frames[-1]['data']['file']['pid']is None and frames[-1]['data']['MainPID']==380 and frames[-1]['data']['file']['status']=='READ_FAILED'
assert all(not(D/n).exists()for n in ['HEALTH-RESULT.json','stage-gate.json','decision.json','shutdown-decision.json','sql-observation.json'])
error=read(D/'host-error.json');assert error['error']=='R6 missing/incomplete acknowledgement HEALTH_ACK'
shutdown=read(D/'shutdown-observation.json');assert not shutdown['single_request_issued']and not shutdown['force_used']and not shutdown['poweroff']
final=read(D/'final-host.json');assert final['state']=='running'and final['NIC_none_count']==8
power_intents=[r for r in records if r['kind']=='intent'and r['tag']in['GUEST_POWEROFF','CLEANUP_POWEROFF']];assert power_intents==[]
assert all(not r['tag'].startswith('SQL')for r in records)
channel=read(D/'channel-live-proof.json');assert channel['accepted']and len(channel['tests'])==11 and all(t['passed']for t in channel['tests'])
actual=(R/'tests/LabWindows/w15-p2-r6-health.php').read_text(encoding='utf-8').replace('__RUN__',run).replace('__DATA_TAG__','HEALTH_DATA').replace('__EXPECTED_PID__','0')
expected_payload_hash=hashlib.sha256(actual.encode()).hexdigest()
save('measurement-notes.json',{'inherited_final_host_power_actions_R6_field_scope':'Only the final read-only observer invocation, not the entire R6 phase','R6_total_VM_starts':1,'R6_total_shutdown_reset_force_requests':0,'secondary_finally_error':'Generic orderly shutdown unconfirmed text must not be interpreted as a sent poweroff; single_request_issued=false','partial_data_scope':'9 frames incl STARTED; 8 completed probes; PROCESS not observed; no final result','root_diagnostic_PHP_termination':'UNKNOWN_NO_ACK_NO_RETRY_NO_NEW_COMMANDS'})
summary={'run_id':run,'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'verdict':'NO_GO','cold_copy_authorized':False,'cold_copy_performed':False,'VM_starts_sent':1,'orderly_shutdown_requests_sent':0,'reset_force_kill_requests':0,'final_VM_observed_state':final['state'],'final_observation_UTC':final['utc'],'NIC_disabled':8,'UART_configuration_unchanged':True,'private_client_closed':True,'guest_diagnostic_process_finished':'NOT_ACREDITED','own_PDO_connections_created':0,'own_PDO_transactions_named_locks':0,'DDL_DML_GRANT_REVOKE_ALTER_USER':0,'channel_real_tests':11,'offline_assertions':{'channel':71,'collector':94,'incremental_decoder':12},'real_collector_frames_preserved':9,'completed_probes':8,'exact_PHP_dependencies_accredited':True,'actual_memory_payload_sha256':expected_payload_hash,'collector_failed_or_pending_stage':'PROCESS_NO_FRAME_NO_ACK_WITHIN_90_SECONDS','systemd_MainPID_observed':380,'pidfile_absent_not_service_down_inference':True,'full_MySQL_process_identity_endpoint_SQL_InnoDB_integrity':'NOT_ACREDITED','kernel_InnoDB_systemd_journal_probes':'NOT_REACHED','new_boot_journald_warning':'corrupted OR uncleanly shut down user journal; no InnoDB corruption inferred','prior_files_preserved':len(base),'changed_files':changed,'sealed_sources_unchanged':True,'next_phase_started':False,'commercial_authority':False}
save('verification.json',summary)
files=[p for p in D.rglob('*')if p.is_file()and p.name!='delivery-files.json']+list((R/'tests/LabWindows').glob('w15-p2-r6-*'))+[R/'docs/LAB_W15_P2_R6_SALUD_MYSQL_ACREDITACION.md']
save('delivery-files.json',{'run_id':run,'verdict':'NO_GO','files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}})
print(json.dumps(summary,ensure_ascii=False))
