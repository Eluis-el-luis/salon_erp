import pathlib
repo=pathlib.Path(__file__).resolve().parents[2]; root=pathlib.Path(r'E:\salon-lab-w15')
source=(repo/'tests/LabWindows/w15-guest-provision.sh').read_text('utf-8')
package=source[source.index('phase=packages'):source.index('phase=guest_control')]
guard="""nft add table inet w15_provision
nft 'add chain inet w15_provision output { type filter hook output priority -20; policy accept; }'
nft add rule inet w15_provision output ip daddr 10.0.2.3 udp dport 53 accept
nft add rule inet w15_provision output ip daddr 10.0.2.3 tcp dport 53 accept
nft 'add rule inet w15_provision output ip daddr { 10.0.0.0/8, 26.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 169.254.0.0/16, 100.64.0.0/10 } reject'
nft list ruleset >/var/lib/w15/provision-firewall.txt
"""
package=package.replace('install -d -m 755 /etc/apt/keyrings',guard+'install -d -m 755 /etc/apt/keyrings')
sql=source[source.index('phase=mysql_initialize'):]
script='#!/bin/bash\nset -Eeuo pipefail\numask 077\nexport DEBIAN_FRONTEND=noninteractive\nsay(){ printf "W15|%s|%s\\n" "$1" "${2:-}" | tee /dev/ttyS0; }\ntrap \'say FAILED "resume phase=$phase line=$LINENO status=$?"\' ERR\n[[ $(hostname) == salon-w15 && ! -e /var/lib/w15-mysql/auto.cnf ]]\nchmod 755 /etc/w15\nchmod 711 /var/lib/w15 /var/log/w15\n'+package+'\n'+sql
dest=root/'media/w15-provision-resume.sh';assert not (root/'evidence/resume-started.json').exists();dest.write_text(script,encoding='utf-8',newline='\n');print('W15 explicit resume prepared: packages then new secure MySQL initialization; no previous SQL')
