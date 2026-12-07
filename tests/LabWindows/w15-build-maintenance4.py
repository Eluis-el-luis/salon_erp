import base64,io,json,pathlib,sys
r=pathlib.Path(r'E:\salon-lab-w15');sys.path.insert(0,str(r/'tools/pycdlib'));import pycdlib
old=pycdlib.PyCdlib();old.open(str(r/'private/nocloud-maintenance3.iso'));buf=io.BytesIO();old.get_file_from_iso_fp(buf,joliet_path='/user-data');old.close();config=json.loads(buf.getvalue().decode().split('\n',1)[1])
for item in config['write_files']:
 if item['path'].endswith('w15-maintenance3.sh'):
  text=base64.b64decode(item['content']).decode()
  extra='''
printf 'W15|OWNER_STATUS|' | tee /dev/ttyS0
passwd -S w15prov | tee /dev/ttyS0
journalctl -u w15-guest-control.service --no-pager -n 120 | grep -oE 'VERR_[A-Z_]+|rc=-?[0-9]+' | tail -n 12 | sed 's/^/W15|GC_DIAG|/' | tee /dev/ttyS0 || true
# Temporary public endpoint pins; HTTPS names and repository signatures remain mandatory.
printf '\\n151.101.230.132 deb.debian.org\\n151.101.231.52 packages.sury.org\\n23.198.89.174 repo.mysql.com\\n' >>/etc/hosts
'''
  text=text.replace('bash /opt/w15/bootstrap/w15-network-maintenance.sh',extra+'\nbash /opt/w15/bootstrap/w15-network-maintenance.sh')
  item['content']=base64.b64encode(text.encode()).decode()
 if item['path'].endswith('w15-provision-resume.sh'):
  text=base64.b64decode(item['content']).decode()
  full='''
phase=guest_control_complete
mkdir -p /root/w15/ga-full
found=0
for dev in /dev/sr*; do
 mount -o ro "$dev" /root/w15/ga-full
 if [[ -f /root/w15/ga-full/VBoxLinuxAdditions.run ]]; then found=1;break;fi
 umount /root/w15/ga-full
done
[[ $found == 1 ]]
sh /root/w15/ga-full/VBoxLinuxAdditions.run --nox11 -- --no-setup >/var/log/w15/ga-userspace-install.log 2>&1
systemctl mask --now vboxadd-service.service >/dev/null 2>&1 || true
systemctl restart w15-guest-control.service
umount /root/w15/ga-full
say GUEST_CONTROL_READY 'official userspace installation; no kernel rebuild, X or shared folder'
'''
  text=text.replace('phase=mysql_initialize',full+'\nphase=mysql_initialize')
  item['content']=base64.b64encode(text.encode()).decode()
iso=pycdlib.PyCdlib();iso.new(interchange_level=3,vol_ident='cidata',joliet=3,rock_ridge='1.09')
for name,data in [('user-data',('#cloud-config\n'+json.dumps(config)).encode()),('meta-data',b'instance-id: w15-offline-maintenance-04\nlocal-hostname: salon-w15\n'),('network-config',b'version: 2\nethernets:\n  enp0s3:\n    dhcp4: false\n    dhcp6: false\n    optional: true\n    addresses: [10.0.2.15/24]\n')]:iso.add_fp(io.BytesIO(data),len(data),iso_path='/'+name.upper().replace('-','_')+';1',rr_name=name,joliet_path='/'+name)
iso.add_file(str(r/'media/w15-sources.tar.gz'),iso_path='/SOURCES.TGZ;1',rr_name='w15-sources.tar.gz',joliet_path='/w15-sources.tar.gz')
dest=r/'private/nocloud-maintenance4.iso';assert not dest.exists();iso.write(str(dest));iso.close();print('W15 maintenance4: public endpoint pins, host DNS resolver, complete official maintenance userspace')
