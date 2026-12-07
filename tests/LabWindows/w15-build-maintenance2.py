import base64,hashlib,io,json,pathlib,sys,tarfile
root=pathlib.Path(r'E:\salon-lab-w15');sys.path.insert(0,str(root/'tools/pycdlib'));import pycdlib
data=(root/'media/VBoxLinuxAdditions.run').read_bytes()
offset=sum(map(len,data.splitlines(keepends=True)[:762]))
with tarfile.open(fileobj=io.BytesIO(data[offset:]),mode='r:') as t:
 item=next(m for m in t.getmembers() if m.name.endswith('VBoxGuestAdditions-amd64.tar.bz2'))
 inner=t.extractfile(item).read()
with tarfile.open(fileobj=io.BytesIO(inner),mode='r:bz2') as t:
 item=next(m for m in t.getmembers() if m.name.endswith('/VBoxService') and m.isfile())
 binary=t.extractfile(item).read()
script='''#!/bin/bash
set -Eeuo pipefail
modprobe vboxguest
cat >/etc/systemd/system/w15-guest-control.service <<'UNIT'
[Unit]
Description=W15 trusted hypervisor maintenance channel
[Service]
ExecStart=/usr/local/lib/w15/VBoxService --foreground
Restart=no
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now w15-guest-control.service
printf 'W15|OFFLINE_MAINTENANCE_READY|official VBoxService extracted on host without guest bzip2\\n' | tee /dev/ttyS0
'''
files=[]
for path,content,mode in [('/usr/local/lib/w15/VBoxService',binary,'0755'),('/opt/w15/bootstrap/w15-maintenance2.sh',script.encode(),'0700')]:files.append({'path':path,'permissions':mode,'encoding':'b64','content':base64.b64encode(content).decode()})
config={'hostname':'salon-w15','ssh_pwauth':False,'disable_root':True,'write_files':files,'runcmd':[['bash','/opt/w15/bootstrap/w15-maintenance2.sh']]}
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for name,content in [('user-data',('#cloud-config\n'+json.dumps(config)).encode()),('meta-data',b'instance-id: w15-offline-maintenance-02\nlocal-hostname: salon-w15\n'),('network-config',b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n')]:iso.add_fp(io.BytesIO(content),len(content),iso_path='/'+name.upper().replace('-','_')+';1',rr_name=name,joliet_path='/'+name)
dest=root/'private/nocloud-maintenance2.iso';assert not dest.exists();iso.write(str(dest));iso.close()
(root/'evidence/guest-service-public.json').write_text(json.dumps({'binary_sha256':hashlib.sha256(binary).hexdigest(),'bytes':len(binary),'source':'Own copied official VBoxGuestAdditions.iso 7.2.6; Makeself tar then amd64 tar.bz2','guest_full_GA_installed':False},indent=2))
print('W15 maintenance2 seed ready; official guest-service SHA256 '+hashlib.sha256(binary).hexdigest())
