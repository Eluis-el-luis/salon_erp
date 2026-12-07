import base64,hashlib,io,json,pathlib,sys
r=pathlib.Path(r'E:\salon-lab-w15');repo=pathlib.Path(__file__).resolve().parents[2];sys.path.insert(0,str(r/'tools/pycdlib'));import pycdlib
start='''#!/bin/bash
set -Eeuo pipefail
umask 077
say(){ printf 'W15|%s|%s\\n' "$1" "${2:-}" | tee /dev/ttyS0; }
trap 'say FAILED "maintenance3 line=$LINENO status=$?"' ERR
[[ $(hostname) == salon-w15 && ! -e /var/lib/w15-mysql/auto.cnf ]]
install -m 755 /usr/local/lib/w15/VBoxService /usr/sbin/VBoxService
printf 'w15prov:' >/root/w15/chpasswd-input
cat /root/w15/owner.hash >>/root/w15/chpasswd-input
printf '\\n' >>/root/w15/chpasswd-input
chpasswd -e </root/w15/chpasswd-input
chage -d "$(date +%Y-%m-%d)" -E -1 w15prov
printf '@include common-auth\\n@include common-account\\n@include common-session-noninteractive\\n' >/etc/pam.d/vboxadd
cat >/etc/systemd/system/w15-guest-control.service <<'UNIT'
[Unit]
Description=W15 trusted hypervisor maintenance channel
[Service]
ExecStart=/usr/sbin/VBoxService --foreground
Restart=no
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl restart w15-guest-control.service
passwd -S w15prov >/var/lib/w15/owner-password-status.txt
bash /opt/w15/bootstrap/w15-network-maintenance.sh
say NETWORK_GUARD_READY 'host/LAN/VPN prohibited; only NAT DNS proxy excepted'
for n in $(seq 1 900); do [[ $(cat /sys/class/net/enp0s3/carrier 2>/dev/null || echo 0) == 1 ]] && break; sleep 1; done
[[ $(cat /sys/class/net/enp0s3/carrier) == 1 ]]
bash /opt/w15/bootstrap/w15-provision-resume.sh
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
bash /opt/w15/bootstrap/w15-guest-inventory.sh
php8.3 -n -r 'echo "W15|PUBLIC_IDENTITY|".base64_encode(file_get_contents("/var/lib/w15/final-identity.json"))."\\n";'
say INFRASTRUCTURE_COMPLETE 'all technical checks finished; no ERP schema or commerce'
'''
files=[]
for name in ['w15-guest-admin.php','w15-guest-probe.php','w15-network-maintenance.sh','w15-finalize-guest.sh','w15-guest-inventory.sh']:
 files.append(('/opt/w15/bootstrap/'+name,(repo/'tests/LabWindows'/name).read_text('utf-8').replace('\r\n','\n').encode(),'0644' if name.endswith('.php') else '0700'))
files.extend([('/root/w15/owner.hash',(r/'private/w15prov.hash').read_bytes(),'0600'),('/opt/w15/bootstrap/w15-provision-resume.sh',(r/'media/w15-provision-resume.sh').read_bytes(),'0700'),('/opt/w15/bootstrap/w15-maintenance3.sh',start.encode(),'0700')])
c={'hostname':'salon-w15','ssh_pwauth':False,'disable_root':True,'write_files':[{'path':p,'permissions':m,'encoding':'b64','content':base64.b64encode(d).decode()}for p,d,m in files],'runcmd':[['bash','/opt/w15/bootstrap/w15-maintenance3.sh']]}
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for name,data in [('user-data',('#cloud-config\n'+json.dumps(c)).encode()),('meta-data',b'instance-id: w15-offline-maintenance-03\nlocal-hostname: salon-w15\n'),('network-config',b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n')]:iso.add_fp(io.BytesIO(data),len(data),iso_path='/'+name.upper().replace('-','_')+';1',rr_name=name,joliet_path='/'+name)
iso.add_file(str(r/'media/w15-sources.tar.gz'),iso_path='/SOURCES.TGZ;1',rr_name='w15-sources.tar.gz',joliet_path='/w15-sources.tar.gz')
dest=r/'private/nocloud-maintenance3.iso';assert not dest.exists();iso.write(str(dest));iso.close();print('W15 explicit maintenance3 seed prepared; new-resource bootstrap only')
