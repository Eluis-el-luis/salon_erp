#!/bin/bash
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $(hostname) == salon-w15 && -f /var/lib/w15/provision-complete ]]
[[ $(find /sys/class/net -mindepth 1 -maxdepth 1 ! -name lo | wc -l) == 0 ]]
# Root maintenance is explicitly outside the future armed interval; shut its failed backend.
systemctl stop w15-guest-control.service vboxadd-service.service >/dev/null 2>&1 || true
systemctl disable w15-guest-control.service vboxadd-service.service >/dev/null 2>&1 || true
systemctl mask --now vboxadd-service.service >/dev/null 2>&1 || true
mkdir -p /etc/systemd/system/w15-guest-control.service.d
printf '[Unit]\nConditionPathExists=/etc/w15/maintenance-authorized\n' >/etc/systemd/system/w15-guest-control.service.d/closed.conf
[[ ! -e /etc/w15/maintenance-authorized ]]
systemctl daemon-reload
mkdir -p /etc/systemd/system/w15-mysql.service.d
printf '[Service]\nRuntimeDirectoryMode=0700\n' >/etc/systemd/system/w15-mysql.service.d/w15-socket.conf
chmod 700 /run/w15-mysql
systemctl daemon-reload
systemctl stop systemd-resolved.service
systemctl disable systemd-resolved.service >/dev/null 2>&1
# No competing commercial transaction exists. Wait for the one-time technical attestor.
if systemctl cat w15-offline-attest.service >/dev/null 2>&1; then
 for n in $(seq 1 120); do
  state=$(systemctl show w15-offline-attest.service -p ActiveState --value)
  [[ $state != activating ]] && break
  sleep 1
 done
 [[ $state != activating ]]
 systemctl show w15-offline-attest.service -p ActiveState -p Result -p ExecMainStatus >/var/lib/w15/infrastructure/automatic-offline-attestor-result.txt
else
 printf 'No automatic offline attestor installed; explicit authenticated maintenance owns P0 verification.\n' >/var/lib/w15/infrastructure/automatic-offline-attestor-result.txt
fi
systemctl disable w15-offline-attest.service >/dev/null 2>&1 || true
ready=0
for n in $(seq 1 600); do
 if php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin.php final >/dev/null; then ready=1;break;fi
 sleep 1
done
[[ $ready == 1 ]]
find /opt/w15/sources -type d -exec chmod 755 {} +
find /opt/w15/sources -type f -exec chmod 644 {} +
chmod 644 /opt/w15/bootstrap/w15-outside-probe.php
php8.3 -n -r '$b="/opt/w15/sources/";$m=json_decode(file_get_contents($b."w15-source-manifest.json"),true,512,JSON_THROW_ON_ERROR);foreach($m["files"]as$p=>$h){if(!hash_equals($h,hash_file("sha256",$b.$p)))exit(2);}file_put_contents("/var/lib/w15/infrastructure/source-integrity.json",json_encode(["files"=>count($m["files"]),"verified"=>true,"manifest_sha256"=>hash_file("sha256",$b."w15-source-manifest.json")],JSON_PRETTY_PRINT));'
if ss -ltnH | grep -qE ':3317[[:space:]]'; then exit 3;fi
runuser -u w15-writer -- php8.3 -n -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so -d extension=posix.so -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-outside-probe.php >/var/lib/w15/infrastructure/outside-writer-probe.json
w15_mysql_pid=$(systemctl show w15-mysql.service -p MainPID --value)
if runuser -u w15-writer -- nsenter --target "$w15_mysql_pid" --net /bin/true 2>/var/lib/w15/infrastructure/namespace-entry-denied.txt; then exit 3;fi
if runuser -u w15-observer -- test -r /etc/w15/secrets/writer.secret; then exit 3;fi
printf 'Observer cannot read writer credential.\n' >/var/lib/w15/infrastructure/observer-secret-exclusion.txt
systemctl start w15-writer-probe.service w15-observer-probe.service
bash /opt/w15/bootstrap/w15-guest-inventory.sh
systemctl is-enabled w15-guest-control.service >/var/lib/w15/infrastructure/guest-control-enabled.txt || true
systemctl is-active w15-guest-control.service >/var/lib/w15/infrastructure/guest-control-active.txt || true
systemctl is-enabled w15-offline-attest.service >/var/lib/w15/infrastructure/offline-attestor-enabled.txt || true
tar -czf /var/lib/w15/final-public-evidence.tar.gz -C /var/lib/w15 infrastructure final-identity.json setup-identity.json provision-routes.json provision-firewall.txt package-candidates.txt sury-key-public.txt mysql-key-public.txt mysqld-dependencies.txt
printf 'W15|PUBLIC_EVIDENCE|final|'
base64 -w 0 /var/lib/w15/final-public-evidence.tar.gz
printf '\nW15|MAINTENANCE_CHECKS_COMPLETE|all NICs absent; no commercial operation\n'
