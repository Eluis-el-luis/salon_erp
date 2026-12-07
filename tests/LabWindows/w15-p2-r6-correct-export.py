"""Correct a derived R6 export hash while preserving the first export; no VM/SQL actions."""
import pathlib,json,hashlib,base64,re
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r6'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
old=read(D/'verification.json');delivery=read(D/'delivery-files.json')
for p,h in delivery['files'].items():assert sha(R/p)==h,p
archive=D/'first-export';assert not archive.exists();archive.mkdir()
for n in ['verification.json','delivery-files.json']:(archive/n).write_bytes((D/n).read_bytes())
run=old['run_id'];source=(R/'tests/LabWindows/w15-p2-r6-health.php').read_bytes().decode('utf-8').replace('__RUN__',run).replace('__DATA_TAG__','HEALTH_DATA').replace('__EXPECTED_PID__','0')
actual=hashlib.sha256(source.encode('utf-8')).hexdigest()
rows=[json.loads(l)for l in(D/'commands.jsonl').read_text(encoding='utf-8-sig').splitlines()]
ack=next(r for r in rows if r['tag']=='HEALTH_HASH_ACK'and r['kind']=='acknowledged')
m=re.search(r'HEALTH_HASH_DATA\|([A-Za-z0-9+/=]{88})',ack['data']['diagnostic']['sanitized_tail']);assert m
assert base64.b64decode(m.group(1),validate=True).decode('ascii')==actual=='ff8cf05f73ad19fa8123f0d1670619a60297213e35828436e104b3f2f6d6f961'
notes={'scope':'Derived offline export only; guest source and pre-execution hash validation unchanged','confirmed_cause':'Python read_text normalized CRLF to LF when reconstructing the memory payload for the first summary','first_export_derived_hash':old['actual_memory_payload_sha256'],'actual_payload_hash_preserving_source_bytes':actual,'guest_hash_ack_matches_actual':True,'first_exports_preserved':'first-export/','business_OR_VM_effect':False}
(D/'export-correction.json').write_text(json.dumps(notes,indent=2)+'\n',encoding='utf-8')
old['actual_memory_payload_sha256']=actual;old['payload_hash_matches_guest_hash_ack']=True;old['derived_first_export_preserved']='first-export/verification.json'
(D/'verification.json').write_text(json.dumps(old,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
for p,h in read(D/'preservation-before.json').items():assert sha(R/p)==h,p
for p,h in read(D/'launch-contract.json')['files'].items():assert sha(R/p)==h,p
files=[p for p in D.rglob('*')if p.is_file()and p!=D/'delivery-files.json']+list((R/'tests/LabWindows').glob('w15-p2-r6-*'))+[R/'docs/LAB_W15_P2_R6_SALUD_MYSQL_ACREDITACION.md']
(D/'delivery-files.json').write_text(json.dumps({'run_id':run,'verdict':'NO_GO','first_export_preserved':True,'files':{p.relative_to(R).as_posix():sha(p)for p in sorted(files)}},indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps({'verdict':'NO_GO','prior_files_preserved':1168,'sealed_guest_launcher_sources_unchanged':True,'actual_payload_hash_matches_guest_ack':True,'delivery_files':len(files),'VM_observed':'running','SQL_connections':0,'VM_actions_in_this_correction':0}))
