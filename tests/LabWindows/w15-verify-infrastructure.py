"""Verify retained real P0 evidence only; never opens SQL or boots the ERP."""
import hashlib,json,pathlib,re
repo=pathlib.Path(__file__).resolve().parents[2];base=repo/'docs/lab-w15-p0';guest=base/'guest-final'
read=lambda p:json.loads(p.read_text(encoding='utf-8-sig'))
j=read(guest/'final-identity.json');host=read(base/'host-final.json');i=j['identity'];vm=(base/'final-vm.txt').read_text(encoding='utf-8-sig')
checks={}
def check(name,value):checks[name]=bool(value)
uuid='cc899a60-f0a3-11f1-9888-73d7ddcd6aad'
check('new_SQL_UUID',i['uuid']==uuid and uuid!='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b')
check('actual_MySQL_8_4_13',i['version']=='8.4.13')
check('new_datadir',i['datadir']=='/var/lib/w15-mysql/')
check('private_endpoint',i['port']==3317 and i['bind_address']=='127.0.0.1')
check('administrative_socket',i['socket']=='/run/w15-mysql/mysql.sock' and i['account']=='root@localhost')
check('InnoDB',i['engine']=='InnoDB')
expected_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'
check('exact_SQL_mode',set(i['sql_mode'].split(','))==set(expected_mode.split(',')))
check('PHP_8_3_37',j['PHP']=='8.3.37')
check('technical_schema_only',j['schema_objects']==[{'TABLE_NAME':'w15_technical_probe','ENGINE':'InnoDB'}])
check('no_commercial_authorization',not j['F1c_enabled'] and not j['commercial_ready'] and not host['business_authorized'])
check('no_ERP_or_durable_schema',not host['ERP_schema_installed'] and not host['durable_schema_installed'])
check('new_accounts_only',{(a['User'],a['Host'])for a in j['accounts']}=={('root','localhost'),('mysql.infoschema','localhost'),('mysql.session','localhost'),('mysql.sys','localhost'),('w15_writer','127.0.0.1'),('w15_observer','127.0.0.1'),('w15_structural','127.0.0.1')})
check('provision_account_locked',next(a['account_locked']for a in j['accounts']if a['User']=='w15_structural')=='Y')
def grants(lines,role,expected):
 actual={}
 for line in lines:
  match=re.fullmatch(r'GRANT (.+) ON (.+) TO `'+re.escape('w15_'+role)+r'`@`127\.0\.0\.1`',line)
  if not match:return False
  actual[match[2]]=set(match[1].split(', '))
 return actual==expected
for role,rights in [('writer',{'SELECT','INSERT','UPDATE'}),('observer',{'SELECT'})]:
 p=j['probes'][role]
 expected={'*.*':{'USAGE'},'`salon_demo_f1c`.`w15_technical_probe`':rights}
 check(role+'_exact_grants',grants(j['grants'][role],role,expected) and grants(p['grants'],role,expected))
 check(role+'_identity',p['identity']['uuid']==uuid and p['identity']['db']=='salon_demo_f1c' and p['identity']['account']=='w15_'+role+'@127.0.0.1' and p['identity']['port']==3317)
 check(role+'_no_roles',p['identity']['roles']=='NONE')
 check(role+'_real_probe_passed',p['passed'])
 check(role+'_no_admin_or_provision_secret',not p['admin_secret_readable'] and not p['structural_secret_readable'])
 check(role+'_no_transaction_or_residue',not p['open_transaction'] and p['technical_rows']==1)
 for label in ['DDL','GRANT_OPTION']+(['DML']if role=='observer'else[]):
  check(role+'_denied_'+label,p['denied'][label]=={'SQLSTATE':'42000','mysql_code':1142})
check('independent_writer_observer',j['probes']['writer']['identity']['cid']!=j['probes']['observer']['identity']['cid'] and j['probes']['writer']['OS_uid']!=j['probes']['observer']['OS_uid'])
ns=(guest/'infrastructure/namespaces.txt').read_text().splitlines();outside=read(guest/'infrastructure/outside-writer-probe.json')
check('authorized_private_namespace',len(ns)==2 and ns[0]!=ns[1] and all(j['probes'][r]['net_namespace']==ns[1]for r in ['writer','observer']))
check('same_UID_outside_rejected',outside['passed'] and outside['OS_uid']==j['probes']['writer']['OS_uid'] and outside['net_namespace']==ns[0] and outside['outside_TCP_denied']['mysql_code']==2002 and outside['outside_UNIX_denied']['mysql_code']in[2002,1045])
check('source_read_only_for_writer',outside['source_readable'] and not outside['source_writable'])
check('outside_no_admin_secret',not outside['admin_secret_readable'] and not outside['structural_secret_readable'])
check('namespace_entry_denied',bool(re.search('Permission denied|Operation not permitted',(guest/'infrastructure/namespace-entry-denied.txt').read_text())))
check('guest_loopback_only',[a['ifname']for a in read(guest/'infrastructure/addresses.json')]==['lo'])
check('no_guest_routes',read(guest/'infrastructure/routes.json')==[])
check('no_main_namespace_listeners',len((guest/'infrastructure/main-namespace-listeners.txt').read_text().splitlines())==1)
listeners=(guest/'infrastructure/mysql-namespace-listeners.txt').read_text().splitlines()
check('one_private_MySQL_listener',len(listeners)==2 and '127.0.0.1:3317'in listeners[1])
check('administrative_socket_directory_0700','RuntimeDirectoryMode=0700'in(guest/'infrastructure/units.txt').read_text())
source=read(guest/'infrastructure/source-integrity.json')
check('all_transferred_sources_verified',source=={'files':7238,'verified':True,'manifest_sha256':'7308ad8e01452833aa269cde8629d0cba0b2ba6cbecbd848497deca1d929a309'})
check('failed_guestcontrol_closed',(guest/'infrastructure/guest-control-enabled.txt').read_text().strip()=='disabled' and (guest/'infrastructure/guest-control-active.txt').read_text().strip()=='inactive')
check('VM_poweroff',host['state']=='poweroff' and 'VMState="poweroff"'in vm)
check('eight_NIC_slots_none',len(re.findall(r'^nic[1-8]="none"',vm,re.M))==8 and host['NICs']==0)
check('UART_closed',all('uart'+str(n)+'="off"'in vm for n in range(1,5)) and re.search(r'^uartmode[1-4]=',vm,re.M)is None)
check('no_shares_or_published_ports',host['shared_folders']==0 and host['published_ports']==0 and 'SharedFolderNameMachineMapping'not in vm and 'Forwarding('not in vm)
check('base_disk_independent','Parent UUID:    base'in host['own_disk_metadata'] and 'a0b32a29-412d-4054-ab7f-725b0b3de13b'in host['own_disk_metadata'])
check('new_path_not_redirected',not host['redirected_paths'])
check('protected_host_DACL',host['root_DACL']['protected'] and len(host['root_DACL']['rules'])==3 and all(r['FileSystemRights']==2032127 and not r['IsInherited']for r in host['root_DACL']['rules']))
check('prior_VM_registrations_preserved',host['previous_VM_registrations_preserved'] and host['previous_VM_commands_issued']==0)
check('original_pending_profile_unchanged',hashlib.sha256((repo/'tests/LabWindows/f1c-segregated-target.pending.json').read_bytes()).hexdigest()=='7b76154be815d54e56d87fe434fbf995a1c90d80efeedf46b9f5749365be251b')
preserved=read(base/'preservation-final.json');check('prior_files_unchanged',preserved['passed'] and preserved['changed']==[] and preserved['files']==951)
result={'checks':checks,'passed':sum(checks.values()),'failed':sum(not v for v in checks.values()),'basis':'Actual retained P0 infrastructure evidence; no commercial SQL or unit-suite equivalence','SQL_connections_opened_by_verifier':0}
(base/'verification-final.json').write_text(json.dumps(result,indent=2),encoding='utf-8')
print(json.dumps({'passed':result['passed'],'failed':result['failed'],'failures':[k for k,v in checks.items()if not v]}))
if result['failed']:raise SystemExit(1)
profile={'profile_schema':'LAB-W15-P0-observed-infrastructure/1','state':'PENDING_OWNER_HASH_APPROVAL','durable_protocol':2,'business_authorized':False,'approved_hash':None,
 'vm':{'name':'salon-demo-w15-p0','uuid':host['vm_uuid'],'disk_uuid':'a0b32a29-412d-4054-ab7f-725b0b3de13b','path':r'E:\salon-lab-w15\vm\salon-demo-w15-p0','RAM_MiB':3072,'vCPUs':2,'disk_capacity_MiB':20480,'final_state':'poweroff','NICs':0,'published_ports':0,'shared_folders':0,'UART':'off/disconnected','VBox_sha256':host['vbox_sha256'].lower()},
 'mysql':dict(i,executable='/usr/sbin/mysqld',binary_sha256=j['server_binary_sha256'],config='/etc/w15/mysql.cnf',config_sha256=j['configuration_sha256'],schema='salon_demo_f1c',TCP_scope='private network namespace of w15-mysql.service',ERP_schema_installed=False,durable_schema_installed=False),
 'PHP':{'version':j['PHP'],'OS_runtime_principal':'w15-writer','OS_UID':j['probes']['writer']['OS_uid'],'OS_observer_principal':'w15-observer','OS_observer_UID':j['probes']['observer']['OS_uid'],'commercial_launcher_installed':False},
 'accounts':j['accounts'],'grants':j['grants'],'roles':'NONE','source_manifest_sha256':source['manifest_sha256'],'source_files_verified':source['files'],'process_policy_sha256':hashlib.sha256((guest/'infrastructure/units.txt').read_bytes()).hexdigest(),
 'contract_status':'PENDING_SQL_ACREDITATION','SQL_contract_authorizes_writes':False,'TargetProfile_compatibility':'BLOCKED: existing code requires exactly MySQL 8.4.3; actual 8.4.13 was not disguised or activated',
 'maintenance':'Trusted OS/host administrators excluded from hostile-administrator threat model; maintenance must not overlap a future armed interval',
 'remaining':['Approve this actual manifest by SHA256','Review exact MySQL version/profile compatibility independently','Authorize and verify minimal ERP/F1b/F1c/durable schema separately','Freeze commercial launchers, processes, source contracts and grants','Accredit closed SQL/model contracts and real authorities before any commercial operation'],
 'evidence_sha256':{p.relative_to(base).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()for p in [base/'host-final.json',base/'final-vm.txt',guest/'final-identity.json',guest/'infrastructure/outside-writer-probe.json',guest/'infrastructure/addresses.json',guest/'infrastructure/routes.json',guest/'infrastructure/units.txt',base/'preservation-final.json',base/'verification-final.json']}}
path=repo/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json'
payload=json.dumps(profile,indent=2,ensure_ascii=True).encode('utf-8')
if path.exists():
 if json.loads(path.read_bytes())!=profile:raise RuntimeError('Observed manifest differs; never overwrite')
else:path.write_bytes(payload)
print(json.dumps({'manifest':path.relative_to(repo).as_posix(),'sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'operational_authorization':False}))
