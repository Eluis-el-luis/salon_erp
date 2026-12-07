"""New R7 evidence/source preparation only; never operate VM or SQL."""
import pathlib,json,hashlib,uuid,datetime
R=pathlib.Path(__file__).resolve().parents[2];T=R/'tests/LabWindows';D=R/'docs/lab-w15-p2-r7'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert not D.exists()
for p,h in read(R/'docs/lab-w15-p2-r6/delivery-files.json')['files'].items():assert sha(R/p)==h,p
for p,h in read(R/'docs/lab-w15-p2-r6/preservation-before.json').items():assert sha(R/p)==h,p
D.mkdir();base={}
for folder in ['docs','app','config','database','tests/LabWindows']:
 for p in(R/folder).rglob('*'):
  if p.is_file()and'lab-w15-p2-r7'not in p.parts and not p.name.startswith('w15-p2-r7-'):base[p.relative_to(R).as_posix()]=sha(p)
base['AGENTS.md']=sha(R/'AGENTS.md')
(D/'preservation-before.json').write_text(json.dumps(base,indent=2)+'\n',encoding='utf-8')
v={'run_id':'P2R7-'+uuid.uuid4().hex.upper(),'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','VDI_UUID':'a0b32a29-412d-4054-ab7f-725b0b3de13b','scope':'HOST_OBSERVATION_AND_EXISTING_CHANNEL_RECONCILIATION_ONLY_OFFLINE_SPLIT_PROBES','SQL':False,'start_shutdown_reset_force_or_KILL':False,'reconfigure_UART':False,'repeat_R6_or_PROCESS_reads':False,'prior_files_verified':len(base)}
(D/'authorization.json').write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
for old,new in [('w15-p2-r5-host.ps1','w15-p2-r7-host.ps1'),('w15-p2-r5-final-host.ps1','w15-p2-r7-final-host.ps1')]:
 p=T/new;assert not p.exists();s=(T/old).read_text(encoding='utf-8-sig').replace('R5','R7').replace('r5','r7');p.write_text(s,encoding='utf-8')
print(json.dumps(v))
