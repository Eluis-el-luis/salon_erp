"""Read-only source/profile checks and host-only R2 seal. No VM or SQL action."""
import hashlib,json,pathlib,re,sys
R=pathlib.Path(__file__).resolve().parents[2];attempt=sys.argv[1]if len(sys.argv)>1 else'attempt-02';assert re.fullmatch(r'attempt-[0-9]{2}',attempt);D=R/'docs/lab-w15-p2-r2'/attempt
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
for previous in ['lab-w15-p1','lab-w15-p2','lab-w15-p2-r1']:
 for p,h in read(R/'docs'/previous/'delivery-files.json')['files'].items():assert sha(R/p)==h,p
profile=R/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json';plan=R/'docs/lab-w15-p1/ddl-manifest.json'
assert sha(profile)=='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
m=read(plan);recorded=m.pop('logical_sha256');actual=hashlib.sha256(json.dumps(m,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest();assert actual==recorded=='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3'
assert read(D/'offline-selftest.json')['passed']
guest=['tests/LabWindows/w15-p2-r2-os.php','tests/LabWindows/w15-p2-r2-directories.php','tests/LabWindows/w15-p2-r2-observe.php']
for f in guest:
 s=(R/f).read_text(encoding='utf-8')
 assert not re.search(r'\b(?:file_put_contents|fwrite|unlink|rename|mkdir|chmod|chown|copy)\s*\(',s),f
 assert not re.search(r'->\s*(?:exec|beginTransaction|commit|rollBack)\s*\(',s),f
 assert 'require ' not in s and 'include ' not in s
observe=(R/guest[-1]).read_text(encoding='utf-8');assert "'/^(SELECT|SHOW)\\s/i'"in observe and "str_contains($sql,';')"in observe
files=['tests/LabWindows/w15-p2-r2-run.ps1','tests/LabWindows/W15P2R1Channel.ps1','tests/LabWindows/w15-p2-r2-selftest.ps1','tests/LabWindows/w15-p2-r2-prepare.py','tests/LabWindows/f1c-segregated-target.w15-p0.observed.json','docs/lab-w15-p1/ddl-manifest.json']+guest
seal={'run_id':read(D/'authorization.json')['run_id'],'files':{f:sha(R/f)for f in files},'scope':'CHANNEL_DIRECTORY_READS_OPTIONAL_READ_ONLY_SQL','normal_business_authority':False,'DDL_allowed':False,'DML_allowed':False}
dest=D/'launch-contract.json';assert not dest.exists();dest.write_text(json.dumps(seal,indent=2)+'\n',encoding='utf-8')
review={'passed':True,'prior_deliveries_unchanged':True,'profile_sha256':sha(profile),'manifest_logical_sha256':actual,'extractor_sha256':sha(R/'tests/LabWindows/W15P2R1Channel.ps1'),'read_only_guest_sources':{f:sha(R/f)for f in guest},'no_installer_or_ERP_source_in_R2_allowlist':True,'VM_started':False,'SQL_executed':0}
(D/'host-preflight.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8');print(json.dumps(review))
