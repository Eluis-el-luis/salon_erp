import base64,hashlib,io,json,pathlib,sys
r=pathlib.Path(r'E:\salon-lab-w15');repo=pathlib.Path(__file__).resolve().parents[2];sys.path.insert(0,str(r/'tools/pycdlib'));import pycdlib
source=(repo/'tests/LabWindows/w15-guest-provision.sh').read_text('utf-8');sql=source[source.index('phase=mysql_initialize'):]
start='''#!/bin/bash
set -Eeuo pipefail
umask 077
say(){ printf 'W15|%s|%s\\n' "$1" "${2:-}" | tee /dev/ttyS0; }
phase=finish_preflight
trap 'say FAILED "finish phase=$phase line=$LINENO status=$?"' ERR
[[ $(hostname) == salon-w15 && ! -e /var/lib/w15-mysql/auto.cnf ]]
chmod 755 /etc/w15
chmod 711 /var/lib/w15 /var/log/w15
# All required packages already installed from verified repositories. No network is needed.
php8.3 --version | head -n 1
/usr/sbin/mysqld --version
if [[ -f /var/log/w15/ga-userspace-install.log ]]; then
 sed -n '1,25p' /var/log/w15/ga-userspace-install.log | sed 's/^/W15|GA_INSTALL_DIAG|/' | tee /dev/ttyS0
fi
systemctl mask --now w15-guest-control.service vboxadd-service.service >/dev/null 2>&1 || true
'''+sql+'''
phase=source_transfer
mkdir -p /root/w15/source-mount /opt/w15/sources
found=0
for dev in /dev/sr*; do
 mount -o ro "$dev" /root/w15/source-mount
 if [[ -f /root/w15/source-mount/w15-sources.tar.gz ]]; then found=1;break;fi
 umount /root/w15/source-mount
done
[[ $found == 1 ]]
tar -xzf /root/w15/source-mount/w15-sources.tar.gz -C /opt/w15/sources --no-same-owner --no-same-permissions
umount /root/w15/source-mount
bash /opt/w15/bootstrap/w15-finalize-guest.sh
cat >/etc/systemd/system/w15-offline-attest.service <<'UNIT'
[Unit]
Description=W15 one-time offline infrastructure attestation only
After=w15-mysql.service
Requires=w15-mysql.service
[Service]
Type=oneshot
ExecStart=/bin/bash /opt/w15/bootstrap/w15-serial-attest.sh offline
TimeoutStartSec=300
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable w15-offline-attest.service
bash /opt/w15/bootstrap/w15-serial-attest.sh provisioned
say INFRASTRUCTURE_COMPLETE 'technical evidence emitted; no ERP schema or commerce'
'''
files=[]
for name in ['w15-guest-admin.php','w15-guest-probe.php','w15-finalize-guest.sh','w15-guest-inventory.sh','w15-serial-attest.sh']:
 files.append(('/opt/w15/bootstrap/'+name,(repo/'tests/LabWindows'/name).read_text('utf-8').replace('\r\n','\n').encode(),'0644' if name.endswith('.php') else '0700'))
files.append(('/opt/w15/bootstrap/w15-finish-infrastructure.sh',start.encode(),'0700'))
c={'hostname':'salon-w15','ssh_pwauth':False,'disable_root':True,'write_files':[{'path':p,'permissions':m,'encoding':'b64','content':base64.b64encode(d).decode()}for p,d,m in files],'runcmd':[['bash','/opt/w15/bootstrap/w15-finish-infrastructure.sh']]}
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for name,data in [('user-data',('#cloud-config\n'+json.dumps(c)).encode()),('meta-data',b'instance-id: w15-finish-infrastructure-01\nlocal-hostname: salon-w15\n'),('network-config',b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n')]:iso.add_fp(io.BytesIO(data),len(data),iso_path='/'+name.upper().replace('-','_')+';1',rr_name=name,joliet_path='/'+name)
iso.add_file(str(r/'media/w15-sources.tar.gz'),iso_path='/SOURCES.TGZ;1',rr_name='w15-sources.tar.gz',joliet_path='/w15-sources.tar.gz')
dest=r/'private/nocloud-finish.iso';assert not dest.exists();iso.write(str(dest));iso.close();print('W15 offline finalization seed prepared; secure new MySQL initialization and technical probes only')
