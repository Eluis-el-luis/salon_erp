"""Validate exported P2 public evidence and preservation. No SQL or VM actions."""
import hashlib,json,pathlib,tarfile
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r1'
def h(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):return json.loads(p.read_text(encoding='utf-8-sig'))
archive=D/'guest-public.tar.gz';target=D/'guest'
assert archive.is_file()
if not target.exists():
 target.mkdir()
 with tarfile.open(archive,'r:gz')as t:
  for member in t.getmembers():
   path=pathlib.PurePosixPath(member.name)
   assert not path.is_absolute() and '..' not in path.parts and not member.issym() and not member.islnk()
  t.extractall(target,filter='data')
events=[];chain='';progress=target/'evidence/progress.jsonl'
if progress.exists():
 for line in progress.read_text(encoding='utf-8').splitlines():
  row=json.loads(line);saved=row.pop('sha256');assert row['previous_sha256']==chain
  # PHP canonicalizes the root stdClass; nested event data is an insertion-ordered PHP array.
  ordered={k:row[k] for k in sorted(row)}
  actual=hashlib.sha256(json.dumps(ordered,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()
  assert saved==actual,('Journal digest',row['sequence'],saved,actual)
  chain=saved;events.append(row)
confirmed=[r['data']['position']for r in events if r['kind']=='ddl_confirmed']
returned=[r['data']for r in events if r['kind']=='ddl_returned']
assert confirmed==list(range(1,len(confirmed)+1))
result_path=target/'evidence/result.json';result=read(result_path) if result_path.exists()else None
before=read(D/'preservation-before.json');changed=[p for p,d in before.items()if not (R/p).is_file() or h(R/p)!=d]
assert not changed,changed
vm=(D/'vm-after.txt').read_text(encoding='utf-8-sig');assert 'VMState="poweroff"'in vm and 'uart1="off"'in vm
assert all('nic'+str(i)+'="none"'in vm for i in range(1,9))
counts={};final_path=target/'evidence/structural-final.json'
if final_path.exists():
 meta=read(final_path)['metadata'];tables=[r['TABLE_NAME']for r in meta['tables']if r['TABLE_NAME']!='w15_technical_probe']
 indices={(r['TABLE_NAME'],r['INDEX_NAME']):int(r['NON_UNIQUE'])for r in meta['indexes']if r['TABLE_NAME']!='w15_technical_probe'}
 counts={'new_tables':len(tables),'FK_constraints':len({(r['TABLE_NAME'],r['CONSTRAINT_NAME'])for r in meta['foreign_keys']}),'referencing_columns':len(meta['foreign_keys']),'CHECK':len([r for r in meta['checks']if r['TABLE_NAME']!='w15_technical_probe']),'UNIQUE_including_PK':sum(v==0 for v in indices.values()),'PK':sum(n=='PRIMARY'for _,n in indices),'all_index_objects_including_implicit':len(indices),'generated_STORED':len([r for r in meta['columns']if r['EXTRA']=='STORED GENERATED'])}
summary={'status':result['status']if result else'NO_INSTALLER_RESULT','confirmed_DDL':len(confirmed),'returned_DDL':len(returned),'SQLSTATEs':sorted({r['SQLSTATE']for r in returned}),'journal_hash_chain_valid':True,'journal_events':len(events),'last_journal_sha256':chain,'constraint_counts_live':counts,'preserved_files':len(before),'changed_files':changed,'VM':'poweroff','NICs':0,'UART':'off/disconnected','export_sha256':h(archive),'business_operations':0,'installation_replayed':False,'failure':result['failure']if result else None,'cleanup_error':result['cleanup'].get('error')if result else None,'cleanup_reports':[p.name for p in (target/'evidence').glob('safety-cleanup-*.json')]}
(D/'verification.json').write_text(json.dumps(summary,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps(summary,ensure_ascii=False))
