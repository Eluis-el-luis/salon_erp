"""R1 offline accreditation and fresh package; preserves every P2 artifact."""
import hashlib,json,pathlib,runpy,tarfile,uuid
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r1'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def digest(x):return hashlib.sha256(json.dumps(x,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()
assert not (D/'payload.tar.gz').exists(),'No R1 package overwrite'
for name in ['lab-w15-p1','lab-w15-p2']:
 for p,h in read(R/'docs'/name/'delivery-files.json')['files'].items():assert sha(R/p)==h,p
profile=R/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json';plan=R/'docs/lab-w15-p1/ddl-manifest.json'
assert sha(profile)=='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
m=read(plan);saved=m.pop('logical_sha256');assert saved==digest(m)=='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3'
for p,h in m['compiler_sources'].items():assert sha(R/p)==h
inventory=read(R/'docs/lab-w15-p1/migration-inventory.json')
for p,h in (inventory['sources']|inventory['additional_source']).items():assert sha(R/p)==h
functions=runpy.run_path(str(R/'tests/LabWindows/w15-p1-build.py'));state={}
for s in m['statements']:
 assert functions['digest'](state)==s['prefix_before_sha256']
 functions['apply'](state,s['sql']);functions['validate'](state)
 assert state[s['table']]==s['expected_target_after'] and functions['digest'](state)==s['prefix_after_sha256']
assert state==read(R/'docs/lab-w15-p1/expected-schema.json')
matrix=read(R/'docs/lab-w15-p1/privilege-matrix.json');assert len(matrix['ddl'])==178
for a,b in zip(matrix['ddl'],m['statements']):assert a['sql']==b['sql'] and a['target_required']==b['privileges_on_target']
channel=read(D/'channel-offline-selftest.json');assert channel['passed'] and channel['assertions']==42
assert read(D/'offline-selftest.json')['passed']
run='P2R1-'+uuid.uuid4().hex.upper()
approval={'scope':'LAB-W15-P2-STRUCTURAL-ONLY','intervention':'LAB-W15-P2-R1','source':'Explicit user recovery authorization after P2 channel failure; same 178 approved DDL; no commercial approval','run_id':run,'profile_sha256':sha(profile),'manifest_logical_sha256':saved,'VM':'salon-demo-w15-p0','VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','mysql_uuid':'cc899a60-f0a3-11f1-9888-73d7ddcd6aad','mysql_version':'8.4.13','schema':'salon_demo_f1c','DDL_count':178,'temporary_grants':'Original P1 matrix only; restore all grants and ACCOUNT LOCK','commercial_operations':False,'negative_DML_tests_authorized':False,'previous_intervention_preserved':True}
(D/'authorization.json').write_text(json.dumps(approval,indent=2)+'\n',encoding='utf-8')
files={n:R/'tests/LabWindows'/n for n in ['W15P2StructuralTarget.php','W15P2Expression.php','W15P2Inspector.php','w15-p2-install.php','w15-p2-environment.php','w15-p2-guest.sh','w15-p2-cleanup.php']}
files|={'observed-profile.json':profile,'ddl-manifest.json':plan}
payload={'authorization':approval,'manifest_file_sha256':sha(plan),'files':{n:sha(p)for n,p in files.items()},'business_authorized':False}
(D/'payload.json').write_text(json.dumps(payload,indent=2)+'\n',encoding='utf-8');files['payload.json']=D/'payload.json'
archive=D/'payload.tar.gz'
with tarfile.open(archive,'w:gz')as t:
 for name,p in files.items():t.add(p,arcname=name,recursive=False)
(D/'host-review.json').write_text(json.dumps({'run_id':run,'approved_profile_matches':True,'approved_manifest_matches':True,'P1_P2_delivery_hashes_preserved':True,'sources_preserved':True,'prefixes_replayed':178,'archive_sha256':sha(archive),'archive_bytes':archive.stat().st_size,'payload_files':payload['files'],'SQL_executed':0},indent=2)+'\n',encoding='utf-8')
print(json.dumps({'run_id':run,'archive_sha256':sha(archive),'archive_bytes':archive.stat().st_size,'closed_DDL':178,'SQL_executed':0}))
