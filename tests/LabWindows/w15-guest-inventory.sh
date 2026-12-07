#!/bin/bash
set -Eeuo pipefail
umask 077
[[ $(hostname) == salon-w15 && $EUID == 0 ]]
out=/var/lib/w15/infrastructure
mkdir -p "$out"
uname -a >"$out/kernel.txt"
cat /etc/os-release >"$out/os-release.txt"
php8.3 --version >"$out/php-version.txt"
php8.3 -m >"$out/php-modules.txt"
dpkg-query -W -f='${binary:Package}\t${Version}\n' >"$out/packages.txt"
ps -eo user,pid,ppid,comm >"$out/processes.txt"
getent passwd >"$out/OS-principals.txt"
ip -j address >"$out/addresses.json"
ip -j route >"$out/routes.json"
ss -ltnup >"$out/main-namespace-listeners.txt"
pid=$(systemctl show w15-mysql.service -p MainPID --value)
[[ $pid =~ ^[1-9][0-9]*$ ]]
nsenter -t "$pid" -n ss -ltnup >"$out/mysql-namespace-listeners.txt"
readlink /proc/1/ns/net /proc/"$pid"/ns/net >"$out/namespaces.txt"
systemctl list-timers --all --no-pager >"$out/timers.txt"
systemctl list-units --type=service --state=running --no-pager >"$out/running-services.txt"
systemctl cat w15-mysql.service w15-writer-probe.service w15-observer-probe.service >"$out/units.txt"
find /etc/w15 /root/w15 -maxdepth 2 -printf '%m %u %g %p\n' >"$out/secret-permissions-names-only.txt"
for target in 10.0.2.2 192.168.1.1 172.16.0.1 26.29.150.91; do
 if ip route get "$target" >"$out/route-check-${target}.txt" 2>&1; then echo "FAILED route unexpectedly accessible: $target";exit 2; fi
done
# Own MySQL namespace must have only loopback; no guest main namespace TCP path.
nsenter -t "$pid" -n ip -j address >"$out/mysql-namespace-addresses.json"
php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin.php final
echo 'W15|INVENTORY_COMPLETE|no commerce; public technical evidence only'
