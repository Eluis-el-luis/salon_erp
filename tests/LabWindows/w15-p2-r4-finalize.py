"""Final R4 evidence seal/preservation. No VM or SQL operations."""
import hashlib,json,pathlib,re,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r4'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
base=read(D/'preservation-before.json');changed=[p for p,h in base.items()if not(R/p).is_file()or sha(R/p)!=h];assert not changed,changed
for p,h in read(R/'docs/lab-w15-p2-r3/delivery-files.json')['files'].items():assert sha(R/p)==h,p
v=read(D/'verification.json');last=read(D/'final-host-observation.json');assert last['state']=='running'and last['NIC_none_count']==8
before=(D/'vm-before.txt').read_text(encoding='utf-8-sig');after=(D/'vm-final-observed.txt').read_text(encoding='utf-8-sig')
keys=['name','UUID','memory','cpus','VMState','VMStateChangeTime','uart1','uartmode1','clipboard','draganddrop','vrde','usb','ehci','xhci']+['nic'+str(i)for i in range(1,9)]+['"W15-SATA-ImageUUID-0-0"','"W15-SATA-1-0"','"W15-SATA-2-0"']
for k in keys:
 pattern=r'(?m)^'+re.escape(k)+r'=(.*)$';a=re.search(pattern,before);b=re.search(pattern,after);assert a and b and a.group(1)==b.group(1),k
assert all(x not in after for x in ['SharedFolderName','Forwarding('])
frame=D/'current-framebuffer.png';assert frame.is_file()
save('framebuffer-observation.json',{'run_id':v['run_id'],'source':'Manual inspection of read-only VirtualBox screenshotpng capture using view_image; no guest input or Guest Control','file':frame.name,'sha256':sha(frame),'visible_OS':'Debian GNU/Linux 12 salon-w15 tty1','visible_message_path_abbreviated':'File .../user-1000.journal corrupted or uncleanly shut down, renaming and replacing.','visible_boot_timestamp_approx_seconds':35.74,'corruption_or_unclean_shutdown_alternative_not_resolved':True,'does_not_prove_InnoDB_corruption':True,'does_not_prove_live_prompt':True,'R4_repair_performed':False})
save('references.json',{'purpose':'Interpretation only; not local-instance verification or authority for recovery','consulted_UTC_date':'2026-12-06','sources':['https://www.kernel.org/doc/html/v6.1/RCU/stallwarn.html','https://dev.mysql.com/doc/refman/8.4/en/innodb-recovery.html']})
save('final-verification.json',{'run_id':v['run_id'],'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'verdict':'NO_GO','VM_final_observed_state':last['state'],'VM_observation_utc':last['utc'],'safety_configuration_keys_unchanged':keys,'prior_files_preserved':len(base),'changed_files':changed,'new_risk':'Visible journald warning: corrupted OR uncleanly shut down user journal; MySQL integrity unknown','R3_candidate_offline_assertions':31,'R4_collector_offline_assertions':76,'guest_commands_executed':0,'empty_terminal_probe_bytes_sent':1,'framebuffer_capture_read_only':True,'new_PDO_SQL_connections':0,'DDL_DML_GRANT_REVOKE_ALTER_USER':0,'power_start_stop_reset_force_actions':0,'UART_reconfiguration':0,'existing_pipe_client_closed':True,'no_further_phase_started':True,'VM_not_declared_healthy':True})
files=[p for p in D.rglob('*')if p.is_file()and p.name!='delivery-files.json']+list((R/'tests/LabWindows').glob('w15-p2-r4-*'))+[R/'docs/LAB_W15_P2_R4_ESTADO_VM_DIAGNOSTICO.md']
save('delivery-files.json',{'run_id':v['run_id'],'verdict':'NO_GO','files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}})
print(json.dumps({'report':'docs/LAB_W15_P2_R4_ESTADO_VM_DIAGNOSTICO.md','verdict':'NO_GO','last_VM_state':last['state'],'prior_files_preserved':len(base),'delivery_files':len(files),'guest_commands':0,'power_actions':0,'SQL_connections':0}))
