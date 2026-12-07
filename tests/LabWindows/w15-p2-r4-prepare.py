"""R4 evidence identity/preservation only. No VM or database operation."""
import hashlib,json,pathlib,uuid,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r4';assert not D.exists();D.mkdir()
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
for p,h in read(R/'docs/lab-w15-p2-r3/delivery-files.json')['files'].items():assert sha(R/p)==h,p
for p,h in read(R/'docs/lab-w15-p2-r3/preservation-before.json').items():assert sha(R/p)==h,p
files={}
for base in ['docs','app','config','database','tests/LabWindows']:
 for p in(R/base).rglob('*'):
  if p.is_file()and'lab-w15-p2-r4'not in p.parts and not p.name.startswith('w15-p2-r4-'):files[p.relative_to(R).as_posix()]=sha(p)
files['AGENTS.md']=sha(R/'AGENTS.md')
(D/'preservation-before.json').write_text(json.dumps(files,indent=2)+'\n',encoding='utf-8')
v={'run_id':'P2R4-'+uuid.uuid4().hex.upper(),'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','VDI_UUID':'a0b32a29-412d-4054-ab7f-725b0b3de13b','scope':'OBSERVATION_ONLY_HOST_AND_EXISTING_CHANNEL_NO_POWER_ACTIONS','DDL':False,'DML':False,'SQL':False,'start_shutdown_reset_force':False,'prior_files_verified':len(files),'R3_delivery_verified':True}
(D/'authorization.json').write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8');print(json.dumps(v))
