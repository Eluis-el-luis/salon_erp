"""R5 offline evidence verification/seal. Never starts VM, writes SQL or controls power."""
import pathlib,json,hashlib,re,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r5'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
base=read(D/'preservation-before.json');changed=[p for p,h in base.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
for p,h in read(R/'docs/lab-w15-p2-r4/delivery-files.json')['files'].items():assert sha(R/p)==h,p
run=read(D/'authorization.json')['run_id'];console=read(D/'console-result.json');final=read(D/'final-host.json')
assert console['status']=='OMITTED_VM_NOT_RUNNING'and not console['keyboard_input_sent']
assert final['state']=='poweroff'and final['NIC_none_count']==8 and final['remaining_UUID_bound_processes']==[]
assert final['power_actions_R5']==0 and final['SQL_connections']==0 and final['no_restart']and not final['keyboard_input_sent']
assert all(not(D/n).exists()for n in ['console-started.json','keyboard-intent.json','keyboard-result.json'])
before=(D/'vm-before.txt').read_text(encoding='utf-8-sig');after=(D/'vm-final.txt').read_text(encoding='utf-8-sig')
keys=['name','UUID','cpus','memory','uart1','uartmode1','clipboard','draganddrop','usb','ehci','xhci','vrde']+['nic'+str(i)for i in range(1,9)]+['"W15-SATA-ImageUUID-0-0"','"W15-SATA-1-0"','"W15-SATA-2-0"']
for k in keys:
 a=re.search(r'(?m)^'+re.escape(k)+r'=(.*)$',before);b=re.search(r'(?m)^'+re.escape(k)+r'=(.*)$',after);assert a and b and a.group(1)==b.group(1),k
assert 'SharedFolderName'not in after and 'Forwarding('not in after
log=(D/'VBox.log.final-bounded.txt').read_text(encoding='utf-8-sig')
assert 'ACPI: Entering S5 power state (power down)'in log and "Machine state changed to 'PoweredOff'"in log
records=[json.loads(l)for l in(R/'docs/lab-w15-p2-r3/commands.jsonl').read_text(encoding='utf-8-sig').splitlines()]
previous=[r for r in records if r['kind']=='intent'and r['tag']in['GUEST_POWEROFF','CLEANUP_POWEROFF']];assert len(previous)==1
old=datetime.datetime.fromisoformat(previous[0]['utc'].replace('Z','+00:00'));end=datetime.datetime.fromisoformat(final['state_changed']).replace(tzinfo=datetime.timezone.utc)
elapsed=(end-old).total_seconds()
for name in ['w15-p2-r5-host.ps1','w15-p2-r5-console.ps1','w15-p2-r5-final-host.ps1']:
 s=(R/'tests/LabWindows'/name).read_text(encoding='utf-8')
 assert not re.search(r'\b(?:startvm|modifyvm|guestcontrol|Stop-Process|taskkill)\b',s,re.I),name
 assert not re.search(r'controlvm[^\r\n]*(?:poweroff|reset|acpipowerbutton)',s,re.I),name
save('screen-review.json',{'run_id':run,'file':'screen-for-review.png','SHA256':sha(D/'screen-for-review.png'),'observation':'Black screen with cursor, no live prompt accredited','no_interactive_recovery_claim':True,'planned_Shift_probe_not_sent':'Guard detected VM no longer running before keyboard branch','authentication_attempts':0,'credentials_read':False})
summary={'run_id':run,'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'final_VM_state':'poweroff','final_state_observation_utc':final['utc'],'poweroff_transition_UTC':end.isoformat(),'ACPI_S5_logged':True,'InnoDB_clean_shutdown_not_accredited':True,'remaining_UUID_bound_executors':0,'time_since_R3_request_seconds':elapsed,'time_since_R3_request_is_not_root_cause_proof':True,'keyboard_input':0,'authentication_attempts':0,'guest_shell_commands':0,'new_SQL_connections':0,'DDL_DML_GRANT_REVOKE_ALTER_USER':0,'power_start_stop_reset_force_actions_R5':0,'previous_files_preserved':len(base),'changed_files':changed,'safety_configuration_unchanged':keys,'UART_previous_configuration_preserved':True,'exceptional_power_cut_verdict':'NO_GO_NOT_NEEDED_VM_ALREADY_OFF','future_health_boot':'REQUIRES_NEW_AUTHORIZATION_PLAN_ONLY','DDL_or_business_verdict':'NO_GO','next_phase_started':False}
save('verification.json',summary)
files=[p for p in D.rglob('*')if p.is_file()and p.name!='delivery-files.json']+list((R/'tests/LabWindows').glob('w15-p2-r5-*'))+[R/'docs/LAB_W15_P2_R5_RESPUESTA_Y_DECISION_RECUPERACION.md']
save('delivery-files.json',{'run_id':run,'files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}})
print(json.dumps(summary,ensure_ascii=False))
