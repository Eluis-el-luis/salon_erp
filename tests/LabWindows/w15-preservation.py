import hashlib,json,pathlib,sys
r=pathlib.Path(__file__).resolve().parents[2];out=r/'docs/lab-w15-p0/preservation-initial.json'
files={}
for directory in ['app','config','database','docs','tests']:
 for f in (r/directory).rglob('*'):
  if not f.is_file() or f.is_symlink():continue
  key=f.relative_to(r).as_posix()
  if '/lab-w15-p0/' in key or f.name.startswith(('w15-','LAB_W15_')) or '__pycache__' in key:continue
  if f.suffix.lower() not in ['.php','.json','.md','.sql','.ps1','.sh']:continue
  files[key]=hashlib.sha256(f.read_bytes()).hexdigest()
if sys.argv[1]=='seal':
 assert not out.exists();out.write_text(json.dumps(files,sort_keys=True,indent=2));print(json.dumps({'files':len(files),'sha256':hashlib.sha256(out.read_bytes()).hexdigest()}))
else:
 original=json.loads(out.read_text());changed=[k for k,v in original.items() if files.get(k)!=v]
 result={'files':len(original),'changed':changed,'passed':not changed,'database_access':False}
 (out.parent/'preservation-final.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
