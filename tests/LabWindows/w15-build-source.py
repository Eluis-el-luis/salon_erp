"""Allowlisted source transfer; no application bootstrap or autoload execution."""
import hashlib,json,pathlib,tarfile,io
repo=pathlib.Path(__file__).resolve().parents[2];root=pathlib.Path(r'E:\salon-lab-w15')
lock=json.loads((repo/'composer.lock').read_text(encoding='utf-8')); selected={}
for path in (repo/'app/Services/CashDemoDurable').glob('*.php'):selected[path.relative_to(repo).as_posix()]=path
for name in ['CashDemoAuthority','CashRefundAuthorization','UnitInventoryAuthorization']:
 path=repo/f'app/Contracts/{name}.php';selected[path.relative_to(repo).as_posix()]=path
for name in ['CashDemoRun','CashDemoOperation']:
 path=repo/f'app/Models/{name}.php';selected[path.relative_to(repo).as_posix()]=path
for name in ['composer.json','composer.lock']:
 selected[name]=repo/name
omit={'.git','tests','test','Tests','Test','docs','doc','examples','example','bin','.github','cache','logs','backups','__pycache__'}
for package in lock['packages']:
 base=repo/'vendor'/package['name']
 assert base.is_dir(),package['name']
 for path in base.rglob('*'):
  if not path.is_file() or path.is_symlink():continue
  relative=path.relative_to(base)
  if any(p in omit or p.startswith('.env') for p in relative.parts):continue
  if path.suffix.lower() in {'.sql','.sqlite','.db','.log','.bak','.pem','.key','.p12','.phar'}:continue
  selected[path.relative_to(repo).as_posix()]=path
manifest={'purpose':'P0 offline source/dependency inventory only; no ERP bootstrap/autoload installed','runtime_packages':[{k:p.get(k) for k in ['name','version','source','dist']}for p in lock['packages']], 'files':{key:hashlib.sha256(path.read_bytes()).hexdigest()for key,path in sorted(selected.items())},'exclusions':sorted(omit), 'autoload_ready':False,'commercial_enabled':False}
data=json.dumps(manifest,sort_keys=True,indent=2).encode()
output=root/'media/w15-sources.tar.gz';assert not output.exists()
with tarfile.open(output,'w:gz') as t:
 for key,path in sorted(selected.items()):
  assert not path.is_symlink() and '.env' not in pathlib.PurePosixPath(key).parts
  t.add(path,arcname=key,recursive=False)
 ti=tarfile.TarInfo('w15-source-manifest.json');ti.size=len(data);ti.mode=0o444;t.addfile(ti,io.BytesIO(data))
(root/'evidence/source-transfer.json').write_text(json.dumps({'bundle_sha256':hashlib.sha256(output.read_bytes()).hexdigest(),'manifest_sha256':hashlib.sha256(data).hexdigest(),'files':len(selected),'runtime_packages':len(lock['packages']),'bytes':output.stat().st_size,'autoload_ready':False},indent=2))
print((root/'evidence/source-transfer.json').read_text())
