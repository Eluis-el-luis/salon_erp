"""Create NEW R5 identity, preservation baseline and host-only observer. No VM/SQL actions."""
import pathlib,json,hashlib,uuid,datetime
R=pathlib.Path(__file__).resolve().parents[2];T=R/'tests/LabWindows';D=R/'docs/lab-w15-p2-r5'
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert not D.exists()
for p,h in read(R/'docs/lab-w15-p2-r4/delivery-files.json')['files'].items():assert sha(R/p)==h,p
for p,h in read(R/'docs/lab-w15-p2-r4/preservation-before.json').items():assert sha(R/p)==h,p
D.mkdir();base={}
for folder in ['docs','app','config','database','tests/LabWindows']:
 for p in(R/folder).rglob('*'):
  if p.is_file()and'lab-w15-p2-r5'not in p.parts and not p.name.startswith('w15-p2-r5-'):base[p.relative_to(R).as_posix()]=sha(p)
base['AGENTS.md']=sha(R/'AGENTS.md')
(D/'preservation-before.json').write_text(json.dumps(base,indent=2)+'\n',encoding='utf-8')
v={'run_id':'P2R5-'+uuid.uuid4().hex.upper(),'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','VDI_UUID':'a0b32a29-412d-4054-ab7f-725b0b3de13b','scope':'READ_ONLY_HOST_AND_MINIMAL_PRIVATE_VGA_INTERACTION','SQL':False,'power_start_stop_reset_force':False,'single_innocuous_keyboard_probe':'ENTER_MAKE_BREAK_ONLY','no_secrets_in_arguments_or_logs':True,'previous_files_verified':len(base)}
(D/'authorization.json').write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
s=(T/'w15-p2-r4-host.ps1').read_text(encoding='utf-8-sig').replace('R4','R5').replace('r4','r5');p=T/'w15-p2-r5-host.ps1';assert not p.exists();p.write_text(s,encoding='utf-8')
print(json.dumps(v))
