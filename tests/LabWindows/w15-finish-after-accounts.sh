#!/bin/bash
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $(hostname) == salon-w15 && -f /var/lib/w15-mysql/auto.cnf && ! -e /root/w15/sql-admin.secret ]]
php8.3 -r 'echo "W15|PHP_CAPABILITY|".json_encode(["pdo_mysql"=>extension_loaded("pdo_mysql"),"posix"=>function_exists("posix_geteuid"),"expired_PDO_constant"=>defined("PDO::MYSQL_ATTR_CAN_HANDLE_EXPIRED_PASSWORDS")])."\n";'
php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin-r2.php
systemctl start w15-writer-probe.service w15-observer-probe.service
php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin.php final
touch /var/lib/w15/provision-complete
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
systemctl stop w15-guest-control.service >/dev/null 2>&1 || true
systemctl disable w15-guest-control.service >/dev/null 2>&1 || true
mkdir -p /etc/systemd/system/w15-guest-control.service.d
printf '[Unit]\nConditionPathExists=/etc/w15/maintenance-authorized\n' >/etc/systemd/system/w15-guest-control.service.d/closed.conf
systemctl daemon-reload
bash /opt/w15/bootstrap/w15-serial-attest.sh provisioned
printf 'W15|RECOVERY_COMPLETE|technical infrastructure only\n'
