"""Seal R3 delivery without any VM, process control or SQL access."""
import hashlib,json,pathlib
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r3'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
v=read(D/'verification.json');assert v['verdict']=='NO_GO'and v['shutdown_request_count']==1
assert v['previous_files_preserved']==1068 and not v['changed_files']
for p,h in read(D/'preservation-before.json').items():assert sha(R/p)==h,p
for p,h in read(D/'launch-contract.json')['files'].items():assert sha(R/p)==h,p
files=[p for p in D.rglob('*')if p.is_file()and p.name!='delivery-files.json']
files+=list((R/'tests/LabWindows').glob('w15-p2-r3-*'))
files+=[R/'docs/LAB_W15_P2_R3_SALUD_MYSQL_VM.md']
out={'run_id':v['run_id'],'verdict':'NO_GO','last_VM_state':'running','VM_state_is_last_observation_not_new_query':True,'UART_removed':False,'all_VM_actions_stopped':True,'DDL_or_commercial_authority':False,'files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}}
dest=D/'delivery-files.json';assert not dest.exists();dest.write_text(json.dumps(out,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps({'delivery_files':len(out['files']),'prior_files_unchanged':1068,'verdict':'NO_GO','last_VM_state':'running','UART_removed':False,'SQL_connections':0,'shutdown_requests':1}))
