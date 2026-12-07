"""Verify P1 artifacts and preservation; never contacts SQL or the VM."""
import hashlib,json,pathlib,re
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p1'
def h(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8'))
before=read(D/'preservation-before.json')
changed=[p for p,v in before.items() if not (R/p).is_file() or h(R/p)!=v]
assert not changed,changed
report=R/'docs/LAB_W15_P1_PREPARACION_ESTRUCTURAL.md'
text=report.read_text(encoding='utf-8')
manifest=read(D/'ddl-manifest.json');stored=manifest.pop('logical_sha256')
canonical=lambda x:json.dumps(x,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
assert hashlib.sha256(canonical(manifest)).hexdigest()==stored
assert stored in text
for f,v in manifest['compiler_sources'].items():assert h(R/f)==v
assert manifest['profile_approval'] is False and manifest['sql_executed']==0
assert not manifest['grants_applied'] and not manifest['capabilities_enabled']
matrix=read(D/'privilege-matrix.json')
assert len(matrix['ddl'])==len(manifest['statements'])==178
for row,s in zip(matrix['ddl'],manifest['statements']):
 assert row['position']==s['position'] and row['sha256']==s['sql_sha256']
 assert row['target_required']==s['privileges_on_target']
for link in re.findall(r'\]\(([^)]+)\)',text):
 if not link.startswith('https://'):
  target=(report.parent/link).resolve()
  # Final preservation file is emitted below.
  assert target.exists() or target in [D/'preservation-final.json',D/'delivery-files.json'],link
for f in ['config/salon.php','app/Services/CashDemoDurable/TargetProfile.php']:
 assert (R/f).is_file()
config=(R/'config/salon.php').read_text(encoding='utf-8')
assert "'unit_inventory' => ['enabled' => false]" in config
assert "'cash_refund' => ['enabled' => false]" in config
assert "'shared_services' => ['enabled' => false, 'sql_verified' => false]" in config
profile=read(D/'profile-review.json');assert profile['vm_state_now']=='poweroff' and profile['network_adapters_now']==0
(D/'preservation-final.json').write_text(json.dumps({'files_checked':len(before),'changed':changed,'passed':not changed,'method':'SHA-256 of every path in preservation-before.json; no SQL row comparison or protected DB access','historical_742_rows':'Not queried; earlier evidence preserved','W11_difference_centavos':3750,'VM_last_observation':'poweroff, 0 NIC; read-only VBox query','SQL_executed':0,'DDL_executed':0,'DML_executed':0,'grants_changed':0,'profile_promoted':False,'normal_flags_closed':True,'manifest_logical_sha256':stored},indent=2)+'\n',encoding='utf-8')
files=sorted([p for p in D.iterdir() if p.is_file() and p.name!='delivery-files.json']+[report]+list((R/'tests/LabWindows').glob('w15-p1-*')))
(D/'delivery-files.json').write_text(json.dumps({'files':{p.relative_to(R).as_posix():h(p) for p in files},'SQL_or_business_authorization':False},indent=2)+'\n',encoding='utf-8')
print(json.dumps({'preserved_files':len(before),'changed':len(changed),'artifact_files':len(files),'manifest_verified':stored,'SQL_executed':0,'VM':'poweroff'}))
