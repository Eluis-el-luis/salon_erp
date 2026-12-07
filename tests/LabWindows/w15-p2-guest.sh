#!/bin/bash
# New P2 root-maintenance entry, never invokes a P0 provisioning/verification script.
set -Eeuo pipefail
umask 077
cd -- "$(dirname -- "$0")"
[[ $EUID == 0 && $(hostname) == salon-w15 ]]
[[ ! -e execution-started ]]
printf '%s\n' 'LAB-W15-P2 started; do not replay' > execution-started
[[ $(systemctl is-active w15-mysql.service) == active ]]
w15_p2_mysql_pid=$(systemctl show w15-mysql.service -p MainPID --value)
[[ $w15_p2_mysql_pid =~ ^[0-9]+$ && $w15_p2_mysql_pid -gt 1 ]]
function w15_p2_safety_cleanup() {
 nsenter --target "$w15_p2_mysql_pid" --net /usr/bin/php8.3 -n -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 w15-p2-cleanup.php
}
trap w15_p2_safety_cleanup EXIT
[[ $(find /sys/class/net -mindepth 1 -maxdepth 1 ! -name lo | wc -l) == 0 ]]
mkdir -m 700 evidence
ip -j address > evidence/addresses-main.json
ip -j route > evidence/routes-main.json
ss -ltnp > evidence/listeners-main.txt
if ss -ltnH | grep -qE ':3317[[:space:]]'; then exit 4;fi
systemctl show w15-mysql.service -p MainPID -p ExecStart -p User -p ActiveState > evidence/mysql-service.txt
systemctl --no-pager --plain list-units --state=running --type=service > evidence/services.txt
nsenter --target "$w15_p2_mysql_pid" --net ss -ltnp > evidence/listeners-private.txt
[[ $(nsenter --target "$w15_p2_mysql_pid" --net ss -ltnH | wc -l) == 1 ]]
nsenter --target "$w15_p2_mysql_pid" --net ss -ltnH | grep -q '127.0.0.1:3317'
nsenter --target "$w15_p2_mysql_pid" --net ip -j route > evidence/routes-private.json
nsenter --target "$w15_p2_mysql_pid" --net /usr/bin/php8.3 -n -d extension=posix.so w15-p2-environment.php "$w15_p2_mysql_pid"
nsenter --target "$w15_p2_mysql_pid" --net /usr/bin/php8.3 -n -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so -d extension=posix.so -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 w15-p2-install.php
printf 'P2|GUEST_FINISHED\n'
