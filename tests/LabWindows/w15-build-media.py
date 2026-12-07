"""Build only new W15 media. Never reads .env, historical disks or credentials."""
import base64, hashlib, io, json, os, pathlib, shutil, sys, tarfile, zipfile
root=pathlib.Path(r'E:\salon-lab-w15'); repo=pathlib.Path(__file__).resolve().parents[2]
tools=root/'tools'; tools.mkdir(exist_ok=True)
wheel=root/'media/pycdlib-1.22.0-py3-none-any.whl'
assert hashlib.sha256(wheel.read_bytes()).hexdigest()=='bfa0b3631345a14b2741fe088398b6b8dc2838442ea607fd07d027dcc67b9e94'
with zipfile.ZipFile(wheel) as z:
    for item in z.infolist():
        assert not pathlib.PurePosixPath(item.filename).is_absolute() and '..' not in pathlib.PurePosixPath(item.filename).parts
    z.extractall(tools/'pycdlib')
sys.path.insert(0,str(tools/'pycdlib')); import pycdlib
rawdir=root/'media/raw'; rawdir.mkdir(exist_ok=False)
with tarfile.open(root/'media/debian-12-generic-amd64.tar.xz','r:xz') as t:
    members=t.getmembers()
    assert len(members)==1 and members[0].isfile() and '/' not in members[0].name and '..' not in members[0].name
    t.extractall(rawdir,filter='data')
raw=rawdir/members[0].name
private=root/'private'; assert private.is_dir()
pw_hash=(private/'w15prov.hash').read_text('ascii')
assert pw_hash.startswith('$6$')
files=[]
for name in ['w15-guest-provision.sh','w15-guest-admin.php','w15-guest-probe.php']:
    content=(repo/'tests/LabWindows'/name).read_text('utf-8').replace('\r\n','\n').encode()
    files.append({'path':'/opt/w15/bootstrap/'+name,'permissions':'0700' if name.endswith('.sh') else '0644','owner':'root:root','encoding':'b64','content':base64.b64encode(content).decode()})
# JSON is a valid YAML subset. Password hash stays on private seed media only.
config={'hostname':'salon-w15','manage_etc_hosts':True,'disable_root':True,'ssh_pwauth':False,
 'users':[{'name':'w15prov','groups':['sudo'],'shell':'/bin/bash','sudo':'ALL=(ALL) NOPASSWD:ALL','lock_passwd':False,'passwd':pw_hash}],
 'write_files':files,'runcmd':[['bash','/opt/w15/bootstrap/w15-guest-provision.sh']]}
user=('#cloud-config\n'+json.dumps(config)).encode()
meta=b'instance-id: w15-54302c6b-b278-4411-aa44-07b6283e9a90\nlocal-hostname: salon-w15\n'
network=b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n'
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for fn,data in [('user-data',user),('meta-data',meta),('network-config',network)]:
    iso.add_fp(io.BytesIO(data),len(data),iso_path='/'+fn.upper().replace('-','_')+';1',rr_name=fn,joliet_path='/'+fn)
iso.write(str(private/'nocloud-seed.iso'));iso.close()
ga=pathlib.Path(r'C:\Program Files\Oracle\VirtualBox\VBoxGuestAdditions.iso')
shutil.copyfile(ga,root/'media/VBoxGuestAdditions.iso')
assert hashlib.sha256(ga.read_bytes()).digest()==hashlib.sha256((root/'media/VBoxGuestAdditions.iso').read_bytes()).digest()
e={'raw_path':str(raw),'raw_bytes':raw.stat().st_size,'guest_additions_sha256':hashlib.sha256(ga.read_bytes()).hexdigest(),'seed_private':True,'source_sha256':{f.name:hashlib.sha256(f.read_bytes()).hexdigest() for f in (repo/'tests/LabWindows').glob('w15-guest-*')}}
(root/'evidence/media-built.json').write_text(json.dumps(e,indent=2))
print(json.dumps(e))
