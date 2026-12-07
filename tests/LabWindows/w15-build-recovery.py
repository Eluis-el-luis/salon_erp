import base64,io,json,pathlib,sys
root=pathlib.Path(r'E:\salon-lab-w15');repo=pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0,str(root/'tools/pycdlib'));import pycdlib
source=(repo/'tests/LabWindows/w15-guest-provision.sh').read_text('utf-8')
block=source[source.index('phase=guest_control'):source.index('phase=mysql_initialize')]
script='#!/bin/bash\nset -Eeuo pipefail\numask 077\nsay(){ printf "W15|%s|%s\\n" "$1" "${2:-}" | tee /dev/ttyS0; }\ntrap \'say FAILED "offline-maintenance line=$LINENO"\' ERR\n'+block+'\nsay OFFLINE_MAINTENANCE_READY\n'
config={'hostname':'salon-w15','ssh_pwauth':False,'disable_root':True,'write_files':[{'path':'/opt/w15/bootstrap/w15-offline-maintenance.sh','permissions':'0700','encoding':'b64','content':base64.b64encode(script.encode()).decode()}],'runcmd':[['bash','/opt/w15/bootstrap/w15-offline-maintenance.sh']]}
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for name,data in [('user-data',('#cloud-config\n'+json.dumps(config)).encode()),('meta-data',b'instance-id: w15-offline-maintenance-01\nlocal-hostname: salon-w15\n'),('network-config',b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n')]:
 iso.add_fp(io.BytesIO(data),len(data),iso_path='/'+name.upper().replace('-','_')+';1',rr_name=name,joliet_path='/'+name)
dest=root/'private/nocloud-maintenance.iso';assert not dest.exists();iso.write(str(dest));iso.close();print('W15 private maintenance seed prepared; no passwords, SQL or network changes')
