"""Export only named non-secret W15 evidence, never private/ or VM disk contents."""
import hashlib,json,pathlib,tarfile
root=pathlib.Path(r'E:\salon-lab-w15');repo=pathlib.Path(__file__).resolve().parents[2];out=repo/'docs/lab-w15-p0'
names=['media-built.json','source-transfer.json','guest-service-public.json','temporary-nat-connected.json','temporary-nat-maintenance3.json','temporary-nat-maintenance4.json','offline-maintenance.json','before-install-vm.txt','offline-vm.txt','final-vm.txt']
names += [p.name for p in (root/'evidence').glob('serial-maintenance-channel*.json')]+[p.name for p in (root/'evidence').glob('guest-initialization-diagnostic*.json')]
for name in names:
 src=root/'evidence'/name
 if src.exists():
  dst=out/name
  if dst.exists():assert dst.read_bytes()==src.read_bytes()
  else:dst.write_bytes(src.read_bytes())
for filename,label in [('w15-public-evidence.tar.gz','guest'),('provisioned-public-evidence.tar.gz','guest-provisioned'),('offline-public-evidence.tar.gz','guest-offline'),('final-public-evidence.tar.gz','guest-final')]:
 archive=root/'evidence'/filename
 if not archive.exists():continue
 target=out/label;target.mkdir(exist_ok=True)
 with tarfile.open(archive)as t:
  for m in t.getmembers():
   p=pathlib.PurePosixPath(m.name)
   assert not p.is_absolute() and '..' not in p.parts and not m.issym() and not m.islnk()
   assert p.parts[0]=='infrastructure' or p.name in ['final-identity.json','setup-identity.json','provision-routes.json','provision-firewall.txt','package-candidates.txt','sury-key-public.txt','mysql-key-public.txt','mysqld-dependencies.txt']
  t.extractall(target,filter='data')
print(json.dumps({'public_files':len(list(out.rglob('*'))),'private_exported':False}))
