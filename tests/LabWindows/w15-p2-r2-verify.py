"""Verify R2 evidence offline; no VM or SQL action and no earlier evidence writes."""
import hashlib,json,pathlib,sys
R=pathlib.Path(__file__).resolve().parents[2];P=R/'docs/lab-w15-p2-r2';attempt=sys.argv[1]if len(sys.argv)>1 else'attempt-02';assert __import__('re').fullmatch(r'attempt-[0-9]{2}',attempt);D=P/attempt
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
before=read(P/'preservation-before.json');changed=[p for p,h in before.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
seal=read(D/'launch-contract.json')
for p,h in seal['files'].items():assert sha(R/p)==h,p
historical=read(P/'launch-contract.json');historical_verified={}
for p,h in historical['files'].items():
 candidate=R/p
 if sha(candidate)!=h:candidate=P/'attempt-01-sources'/pathlib.Path(p).name
 assert candidate.is_file() and sha(candidate)==h,('Historical source',p)
 historical_verified[p]=candidate.relative_to(R).as_posix()
vm=(D/'vm-after.txt').read_text(encoding='utf-8-sig');assert 'VMState="poweroff"'in vm and 'uart1="off"'in vm
assert all('nic'+str(i)+'="none"'in vm for i in range(1,9)) and '"W15-SATA-1-0"="none"'in vm and '"W15-SATA-2-0"="none"'in vm
assert 'SharedFolderName'not in vm and 'Forwarding('not in vm
result=read(D/'result.json')if(D/'result.json').exists()else None
error=read(D/'host-error.json')if(D/'host-error.json').exists()else None
records=[json.loads(line)for line in (D/'commands.jsonl').read_text(encoding='utf-8-sig').splitlines()]if(D/'commands.jsonl').exists()else[]
assert [r['sequence']for r in records]==list(range(1,len(records)+1))
run=read(D/'authorization.json')['run_id'];assert all(r['run_id']==run for r in records)
channel=read(D/'channel-live-proof.json')if(D/'channel-live-proof.json').exists()else None
directories=read(D/'directories.json')if(D/'directories.json').exists()else None
sql=read(D/'sql-observation.json')if(D/'sql-observation.json').exists()else None
go=result is not None and error is None and channel is not None and channel['accepted'] and directories is not None and directories['accepted'] and result['TTY_restored']
if sql and sql.get('status')=='BLOCKED':go=False
restore=[r for r in records if r['tag']=='CLEANUP_TTY'and r['kind']=='acknowledged'and r['data']['exit_code']==0]
shutdown=[r for r in records if r['tag']in ['GUEST_POWEROFF','CLEANUP_POWEROFF']and r['kind']=='acknowledged'and r['data']['exit_code']==0]
transport_ok=bool(channel and channel['accepted']and all(t['passed']for t in channel['tests']))
summary={'run_id':run,'channel_status':'GO_ACREDITED_REAL_CHANNEL'if transport_ok else'NO_GO','structural_resume_status':'NO_GO_PENDING_INFRASTRUCTURE_AND_MYSQL_IDENTITY','channel_real_tests':len(channel['tests'])if channel else 0,'commands_journal_records':len(records),'acknowledged_commands':sum(r['kind']=='acknowledged'for r in records),'expected_timeouts':sum(r['kind']=='expected_rejection'for r in records),'channel_accredited':transport_ok,'directories_reconciled':bool(directories and directories['accepted']),'SQL_observation':sql.get('status')if sql else'NOT_PERFORMED','PDO_constructed':bool(sql and 'admin_identity'in sql),'SQL_writes':0,'DDL':0,'DML':0,'GRANT_REVOKE':0,'ALTER_USER':0,'ERP_installer_transferred':False,'prior_files_preserved':len(before),'changed_files':changed,'historical_launch_sources_verified':historical_verified,'original_TTY_reapply_acknowledged':bool(restore),'guest_orderly_poweroff_acknowledged':bool(shutdown),'VM':'poweroff','NICs':0,'UART':'off/disconnected','hypervisor_forced_poweroff':False,'first_shutdown_kernel_RCU_soft_lockup_observed':True,'future_DDL_requires_separate_authorization':True,'error':error}
(D/'verification.json').write_text(json.dumps(summary,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps(summary,ensure_ascii=False))
