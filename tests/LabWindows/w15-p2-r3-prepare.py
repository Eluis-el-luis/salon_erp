"""R3 offline preflight/seal; no VM/SQL operations."""
import hashlib,json,pathlib,re,subprocess,uuid
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r3';T=R/'tests/LabWindows'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
assert read(D/'offline-selftest.json')['passed']
for p,h in read(R/'docs/lab-w15-p2-r2/delivery-files.json')['files'].items():assert sha(R/p)==h,p
profile=T/'f1c-segregated-target.w15-p0.observed.json';assert sha(profile)=='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
m=read(R/'docs/lab-w15-p1/ddl-manifest.json');logical=m.pop('logical_sha256');assert hashlib.sha256(json.dumps(m,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()==logical=='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3'
php='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
test=json.loads(subprocess.check_output([php,'-n',str(T/'w15-p2-r3-reader-test.php')],text=True));assert test['passed'];save('reader-selftest.json',test)
for name in ['w15-p2-r3-health.php','w15-p2-r3-observe.php']:
 s=(T/name).read_text(encoding='utf-8')
 assert not re.search(r'\b(?:file_put_contents|fwrite|unlink|rename|mkdir|chmod|chown|copy)\s*\(',s),name
 assert not re.search(r'->\s*(?:exec|beginTransaction|commit|rollBack)\s*\(',s),name
 subprocess.check_output([php,'-n','-l',str(T/name)],text=True)
observer=(T/'w15-p2-r3-observe.php').read_text(encoding='utf-8');assert "'/^(SELECT|SHOW)\\s/i'"in observer and "str_contains($sql,';')"in observer
launcher=(T/'w15-p2-r3-run.ps1').read_text(encoding='utf-8');assert 'acpipowerbutton'not in launcher and 'controlvm'not in launcher and 'startvm $vm --type headless'in launcher
assert 'w15-p2-run.ps1'not in launcher and 'provision.ps1'not in launcher
assert launcher.count("$shutdownIssued=$true;")==2 and '-not$shutdownIssued'in launcher # mutually exclusive normal/error paths
assert '$script:approvedMainPid+'in launcher and 'nsenter --target'in launcher
baseline={}
for base in ['docs','app','config','database','tests/LabWindows']:
 for p in (R/base).rglob('*'):
  if p.is_file() and 'lab-w15-p2-r3'not in p.parts and not p.name.startswith('w15-p2-r3-'):
   baseline[p.relative_to(R).as_posix()]=sha(p)
save('preservation-before.json',baseline)
run='P2R3-'+uuid.uuid4().hex.upper();save('authorization.json',{'run_id':run,'scope':'READ_ONLY_HEALTH_OS_AND_CONDITIONAL_SELECT_SHOW','VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','DDL':False,'DML':False,'GRANT_REVOKE':False,'ALTER_USER':False,'manual_MySQL_start_restart_repair':False,'one_orderly_shutdown_only':True})
files=['tests/LabWindows/'+n for n in ['w15-p2-r3-run.ps1','w15-p2-r3-health.php','w15-p2-r3-observe.php','w15-p2-r3-reader-test.php','w15-p2-r3-selftest.ps1','w15-p2-r3-build.py','w15-p2-r3-prepare.py','W15P2R1Channel.ps1','w15-p2-r2-run.ps1','w15-p2-r2-observe.php','f1c-segregated-target.w15-p0.observed.json']]+['docs/lab-w15-p1/ddl-manifest.json']
save('launch-contract.json',{'run_id':run,'files':{f:sha(R/f)for f in files},'commercial_authority':False})
save('host-preflight.json',{'passed':True,'run_id':run,'profile_sha256':sha(profile),'manifest_logical_sha256':logical,'prior_files_preserved':len(baseline),'channel_offline_assertions':read(D/'offline-selftest.json')['assertions'],'PID_reader_assertions':test['assertions'],'guest_source_review':'fixed OS read command arrays; SELECT/SHOW only; no installer; no SQL mutations; no business bootstrap','VM_started':False})
print(json.dumps(read(D/'host-preflight.json')))
