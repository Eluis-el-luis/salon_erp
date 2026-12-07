"""Freeze authorized artifacts and new installer; no VM/SQL action."""
import hashlib,io,json,pathlib,runpy,tarfile
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8'))
def digest(x):return hashlib.sha256(json.dumps(x,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()
profile=R/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json';path=R/'docs/lab-w15-p1/ddl-manifest.json'
assert sha(profile)=='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
m=read(path);logical=m.pop('logical_sha256');assert logical==digest(m)=='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3'
for p,h in read(R/'docs/lab-w15-p1/delivery-files.json')['files'].items():assert sha(R/p)==h,p
for p,h in m['compiler_sources'].items():assert sha(R/p)==h
inventory=read(R/'docs/lab-w15-p1/migration-inventory.json')
for p,h in (inventory['sources']|inventory['additional_source']).items():assert sha(R/p)==h,p
functions=runpy.run_path(str(R/'tests/LabWindows/w15-p1-build.py'));state={}
for s in m['statements']:
 assert functions['digest'](state)==s['prefix_before_sha256']
 before=state.get(s['table']);assert before==s['expected_target_before']
 functions['apply'](state,s['sql']);assert state[s['table']]==s['expected_target_after']
 assert functions['digest'](state)==s['prefix_after_sha256']
 functions['validate'](state)
assert state==read(R/'docs/lab-w15-p1/expected-schema.json')
matrix=read(R/'docs/lab-w15-p1/privilege-matrix.json');assert len(matrix['ddl'])==178
for a,b in zip(matrix['ddl'],m['statements']):assert a['sql']==b['sql'] and a['target_required']==b['privileges_on_target'] and a['sha256']==b['sql_sha256']
for table,spec in state.items():
 for key,check in spec['checks'].items():assert check['enforced']
assert state['appointments']['foreign_keys']['appointments_service_id_services_foreign']['parent']=='services'
approval={'scope':'LAB-W15-P2-STRUCTURAL-ONLY','source':'Explicit user authorization in this conversation following mandatory P2 stop; not external accounting/business approval','profile_sha256':sha(profile),'manifest_logical_sha256':logical,'VM':'salon-demo-w15-p0','VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','mysql_uuid':'cc899a60-f0a3-11f1-9888-73d7ddcd6aad','mysql_version':'8.4.13','schema':'salon_demo_f1c','DDL_count':178,'temporary_grants':'Exact P1 matrix, restore original grants and ACCOUNT LOCK','commercial_operations':False,'negative_DML_tests_authorized':False}
approval_path=D/'authorization.json'
approval_text=json.dumps(approval,indent=2)+'\n'
if approval_path.exists():assert approval_path.read_text(encoding='utf-8')==approval_text
else:approval_path.write_text(approval_text,encoding='utf-8')
files={n:R/'tests/LabWindows'/n for n in ['W15P2StructuralTarget.php','W15P2Expression.php','W15P2Inspector.php','w15-p2-install.php','w15-p2-environment.php','w15-p2-guest.sh','w15-p2-cleanup.php']}
files|={'observed-profile.json':profile,'ddl-manifest.json':path}
payload={'authorization':approval,'manifest_file_sha256':sha(path),'files':{n:sha(p)for n,p in files.items()},'business_authorized':False}
revision=1
while (D/('installation-payload-v'+str(revision)+'.tar.gz')).exists():revision+=1
payload_path=D/('payload-v'+str(revision)+'.json')
payload_path.write_text(json.dumps(payload,indent=2)+'\n',encoding='utf-8');files['payload.json']=payload_path
archive=D/('installation-payload-v'+str(revision)+'.tar.gz')
with tarfile.open(archive,'w:gz')as t:
 for name,p in files.items():t.add(p,arcname=name,recursive=False)
(D/('host-review-v'+str(revision)+'.json')).write_text(json.dumps({'approved_profile_matches':True,'approved_logical_manifest_matches':True,'P1_delivery_hashes_preserved':True,'source_hashes_preserved':True,'all_prefixes_replayed_offline':178,'H13_parent':'services','DDL_executed':0,'archive_sha256':sha(archive),'archive_bytes':archive.stat().st_size,'payload_files':payload['files']},indent=2)+'\n',encoding='utf-8')
print(json.dumps({'closed_statements':178,'new_tables':len(state),'archive_bytes':archive.stat().st_size,'archive_sha256':sha(archive),'SQL_executed':0}))
