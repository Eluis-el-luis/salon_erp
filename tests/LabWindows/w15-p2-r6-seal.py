"""R6 offline final preflight/seal. Never start VM, copy VDI/config, or connect SQL."""
import pathlib,json,hashlib,re,subprocess
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r6';T=R/'tests/LabWindows'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(n,v):
 p=D/n;assert not p.exists(),n;p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
for p,h in read(D/'preservation-before.json').items():assert sha(R/p)==h,p
assert read(D/'host-preflight.json')['passed']and read(D/'offline-selftest.json')['passed']and read(D/'frame-selftest.json')['passed']
php='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
test=json.loads(subprocess.check_output([php,'-n','-d','disable_functions=ctype_digit,posix_geteuid',str(T/'w15-p2-r6-collector-test.php')],text=True));assert test['passed']and test['assertions']==94;save('collector-selftest.json',test)
for name in ['w15-p2-r6-health.php','w15-p2-r6-observe.php']:
 subprocess.check_output([php,'-n','-l',str(T/name)],text=True)
 s=(T/name).read_text(encoding='utf-8');assert not re.search(r'\b(?:file_put_contents|fwrite|unlink|rename|mkdir|chmod|chown)\s*\(',s),name
 assert not re.search(r'->\s*(?:exec|beginTransaction|commit|rollBack)\s*\(',s),name
assert "'/^(SELECT|SHOW)\\s/i'"in(T/'w15-p2-r6-observe.php').read_text(encoding='utf-8')
s=(T/'w15-p2-r6-run.ps1').read_text(encoding='utf-8');assert 'modifyvm'not in s and 'acpipowerbutton'not in s and 'controlvm'not in s and s.count('startvm $vm')==1 and s.count("'sudo -n /bin/systemctl poweroff --no-block'")==1
assert 'shutdown-stage-gate.json'in s and 'Receive-R6Frames'in s and 'if(-not$script:commandInFlight'in s
profile=T/'f1c-segregated-target.w15-p0.observed.json';assert sha(profile)=='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
m=read(R/'docs/lab-w15-p1/ddl-manifest.json');logical=m.pop('logical_sha256');assert hashlib.sha256(json.dumps(m,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()==logical=='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3'
files=[p.relative_to(R).as_posix()for p in T.glob('w15-p2-r6-*')]+['tests/LabWindows/W15P2R1Channel.ps1','tests/LabWindows/f1c-segregated-target.w15-p0.observed.json','docs/lab-w15-p1/ddl-manifest.json','docs/lab-w15-p2-r6/authorization.json','docs/lab-w15-p2-r6/host-preflight.json']
save('launch-contract.json',{'run_id':read(D/'authorization.json')['run_id'],'files':{p:sha(R/p)for p in files},'guest_health_PHP_command':'/usr/bin/php8.3 -n -d extension=posix.so -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so','scope':'READ_ONLY_HEALTH_THEN_CONDITIONAL_SELECT_SHOW_NO_ERP_INSTALLER','cold_copy_omitted_no_specific_authorization':True,'profile_sha256':sha(profile),'manifest_logical_sha256':logical})
print(json.dumps({'sealed':True,'files':len(files),'channel_assertions':71,'collector_assertions':94,'incremental_decoder_assertions':12,'cold_copy':False,'VM_started':False}))
