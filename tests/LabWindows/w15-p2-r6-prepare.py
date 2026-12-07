"""R6 preservation identity only; never copy VDI/config, launch VM or connect SQL."""
import pathlib,json,hashlib,uuid,datetime
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r6';assert not D.exists()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
for p,h in read(R/'docs/lab-w15-p2-r5/delivery-files.json')['files'].items():assert sha(R/p)==h,p
for p,h in read(R/'docs/lab-w15-p2-r5/preservation-before.json').items():assert sha(R/p)==h,p
D.mkdir();base={}
for folder in ['docs','app','config','database','tests/LabWindows']:
 for p in(R/folder).rglob('*'):
  if p.is_file()and'lab-w15-p2-r6'not in p.parts and not p.name.startswith('w15-p2-r6-'):base[p.relative_to(R).as_posix()]=sha(p)
base['AGENTS.md']=sha(R/'AGENTS.md')
(D/'preservation-before.json').write_text(json.dumps(base,indent=2)+'\n',encoding='utf-8')
v={'run_id':'P2R6-'+uuid.uuid4().hex.upper(),'utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'VM_UUID':'54302c6b-b278-4411-aa44-07b6283e9a90','scope':'ONE_DIAGNOSTIC_BOOT_READ_ONLY_HEALTH_CONDITIONAL_SELECT_SHOW_ONE_ORDERLY_SHUTDOWN','cold_copy_authorized':False,'cold_copy_performed':False,'copy_omission_reason':'No independent explicit owner authorization for copying VDI or configuration','DDL':False,'DML':False,'GRANT_REVOKE':False,'ALTER_USER':False,'VM_start_authorized_by_R6':True,'no_manual_MySQL_start_restart_repair':True,'previous_files_verified':len(base)}
(D/'authorization.json').write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8');print(json.dumps(v))
