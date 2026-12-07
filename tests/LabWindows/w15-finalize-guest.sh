#!/bin/bash
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $(hostname) == salon-w15 && -f /var/lib/w15/provision-complete ]]
# Lock any cloud-image default principal; no inherited SSH/password credential is used.
if id debian >/dev/null 2>&1; then usermod --lock --shell /usr/sbin/nologin debian; fi
systemctl mask --now ssh.service ssh.socket cron.service atd.service apt-daily.timer apt-daily-upgrade.timer systemd-networkd-wait-online.service >/dev/null 2>&1 || true
touch /etc/cloud/cloud-init.disabled
chmod 600 /etc/cloud/cloud-init.disabled
chown -R root:root /opt/w15/bootstrap /opt/w15/sources
chmod -R go-w /opt/w15/bootstrap /opt/w15/sources
php8.3 -n -r '
$base="/opt/w15/sources/";
$m=json_decode(file_get_contents($base."w15-source-manifest.json"),true,512,JSON_THROW_ON_ERROR);
foreach($m["files"] as $path=>$hash){if(str_contains($path,"..")||!hash_equals($hash,hash_file("sha256",$base.$path)))exit(2);}
echo "W15|SOURCE_INTEGRITY|".count($m["files"])." files verified; autoload not enabled\n";
'
echo 'W15|GUEST_FINALIZED|no commercial runner; maintenance remains privileged and outside future demo interval'
