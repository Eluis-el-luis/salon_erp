#!/bin/bash
set -Eeuo pipefail
umask 077
export DEBIAN_FRONTEND=noninteractive
phase=network_guard
say(){ printf 'W15|%s|%s\n' "$1" "${2:-}" | tee /dev/ttyS0; }
trap 'say FAILED "phase=$phase line=$LINENO status=$?"' ERR
[[ ! -e /var/lib/w15/provision-complete ]] || { say FAILED already_completed; exit 2; }
mkdir -p /var/lib/w15 /var/log/w15 /root/w15 /etc/w15/secrets
chmod 700 /root/w15 /etc/w15/secrets
chmod 755 /etc/w15
chmod 711 /var/lib/w15 /var/log/w15
systemctl mask --now ssh.service ssh.socket >/dev/null 2>&1 || true
sysctl -w net.ipv6.conf.all.disable_ipv6=1 net.ipv6.conf.default.disable_ipv6=1 >/dev/null
ip link set enp0s3 up
ip addr replace 10.0.2.15/24 dev enp0s3
ip route replace default via 10.0.2.2 dev enp0s3
# The two /25 prohibit routes override the connected /24, including host/NAT services.
# Public packets still use the gateway's L2 next hop; DHCP/DNS proxy are not used.
for net in 10.0.2.0/25 10.0.2.128/25 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 169.254.0.0/16 100.64.0.0/10 224.0.0.0/4; do ip route replace prohibit "$net"; done
printf 'nameserver 1.1.1.1\nnameserver 9.9.9.9\n' >/etc/resolv.conf
ip -j route >/var/lib/w15/provision-routes.json
say NETWORK_GUARD_READY 'private destinations prohibited; carrier still under host control'
for n in $(seq 1 900); do [[ $(cat /sys/class/net/enp0s3/carrier 2>/dev/null || echo 0) == 1 ]] && break; sleep 1; done
[[ $(cat /sys/class/net/enp0s3/carrier) == 1 ]]
phase=packages
printf '#!/bin/sh\nexit 101\n' >/usr/sbin/policy-rc.d; chmod 755 /usr/sbin/policy-rc.d
apt-get update
apt-get install -y --no-install-recommends ca-certificates curl gnupg nftables bzip2 sudo
install -d -m 755 /etc/apt/keyrings
curl --fail --silent --show-error --location https://packages.sury.org/php/apt.gpg -o /etc/apt/keyrings/w15-sury.gpg
curl --fail --silent --show-error --location https://repo.mysql.com/RPM-GPG-KEY-mysql-2025 -o /etc/apt/keyrings/w15-mysql.asc
gpg --batch --show-keys --with-colons /etc/apt/keyrings/w15-sury.gpg >/var/lib/w15/sury-key-public.txt
gpg --batch --show-keys --with-colons /etc/apt/keyrings/w15-mysql.asc >/var/lib/w15/mysql-key-public.txt
printf 'deb [signed-by=/etc/apt/keyrings/w15-sury.gpg] https://packages.sury.org/php/ bookworm main\n' >/etc/apt/sources.list.d/w15-php.list
printf 'deb [signed-by=/etc/apt/keyrings/w15-mysql.asc] https://repo.mysql.com/apt/debian/ bookworm mysql-8.4-lts\n' >/etc/apt/sources.list.d/w15-mysql.list
chmod 644 /etc/apt/keyrings/w15-* /etc/apt/sources.list.d/w15-*.list
apt-get update
apt-cache policy php8.3-cli mysql-community-server-core >/var/lib/w15/package-candidates.txt
apt-get install -y --no-install-recommends php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-intl php8.3-zip php8.3-bcmath mysql-community-server-core mysql-community-client-core mysql-community-client-plugins
php8.3 --version | head -n 1
/usr/sbin/mysqld --version
ldd /usr/sbin/mysqld >/var/lib/w15/mysqld-dependencies.txt
! grep -q 'not found' /var/lib/w15/mysqld-dependencies.txt
say PACKAGES_READY
phase=guest_control
modprobe vboxguest
install -d -m 700 /root/w15/ga-mount /root/w15/ga-extract
found=0
for dev in /dev/sr*; do
  mount -o ro "$dev" /root/w15/ga-mount
  if [[ -f /root/w15/ga-mount/VBoxLinuxAdditions.run ]]; then found=1; break; fi
  umount /root/w15/ga-mount
done
[[ $found == 1 ]]
sh /root/w15/ga-mount/VBoxLinuxAdditions.run --noexec --target /root/w15/ga-extract >/var/log/w15/ga-extract.log 2>&1
tar -xjf /root/w15/ga-extract/VBoxGuestAdditions-amd64.tar.bz2 -C /root/w15/ga-extract
service=$(find /root/w15/ga-extract -type f -name VBoxService | head -n 1)
[[ -n $service ]]
install -D -m 755 "$service" /usr/local/lib/w15/VBoxService
cat >/etc/systemd/system/w15-guest-control.service <<'UNIT'
[Unit]
Description=W15 trusted hypervisor maintenance channel
[Service]
ExecStart=/usr/local/lib/w15/VBoxService --foreground
Restart=no
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now w15-guest-control.service
umount /root/w15/ga-mount
say GUEST_CONTROL_READY
phase=mysql_initialize
useradd --system --home-dir /var/lib/w15-mysql --shell /usr/sbin/nologin mysql-w15
useradd --system --create-home --home-dir /var/lib/w15-writer --shell /usr/sbin/nologin w15-writer
useradd --system --create-home --home-dir /var/lib/w15-observer --shell /usr/sbin/nologin w15-observer
install -d -o mysql-w15 -g mysql-w15 -m 700 /var/lib/w15-mysql /var/lib/w15/mysql-tmp
[[ -z $(find /var/lib/w15-mysql -mindepth 1 -print -quit) ]]
install -o mysql-w15 -g mysql-w15 -m 600 /dev/null /var/log/w15/mysql-runtime.log
install -o mysql-w15 -g mysql-w15 -m 600 /dev/null /var/log/w15/mysql-initialize.private
cat >/etc/w15/mysql.cnf <<'CNF'
[mysqld]
user=mysql-w15
datadir=/var/lib/w15-mysql
socket=/run/w15-mysql/mysql.sock
pid-file=/run/w15-mysql/mysqld.pid
port=3317
bind-address=127.0.0.1
mysqlx=OFF
skip-name-resolve
skip-log-bin
local-infile=OFF
secure-file-priv=NULL
log-error=/var/log/w15/mysql-runtime.log
tmpdir=/var/lib/w15/mysql-tmp
default-storage-engine=InnoDB
innodb-buffer-pool-size=134217728
sql-mode=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
CNF
chmod 644 /etc/w15/mysql.cnf
/usr/sbin/mysqld --defaults-file=/etc/w15/mysql.cnf --initialize --log-error=/var/log/w15/mysql-initialize.private
cat >/etc/systemd/system/w15-mysql.service <<'UNIT'
[Unit]
Description=W15 independent MySQL private network namespace
[Service]
Type=simple
User=mysql-w15
Group=mysql-w15
RuntimeDirectory=w15-mysql
RuntimeDirectoryMode=0755
ExecStart=/usr/sbin/mysqld --defaults-file=/etc/w15/mysql.cnf
PrivateNetwork=yes
PrivateTmp=yes
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=yes
ProtectKernelTunables=yes
ProtectControlGroups=yes
RestrictNamespaces=yes
ReadWritePaths=/var/lib/w15-mysql /var/lib/w15/mysql-tmp /var/log/w15 /run/w15-mysql
UMask=0077
Restart=no
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now w15-mysql.service
for n in $(seq 1 120); do [[ -S /run/w15-mysql/mysql.sock ]] && break; sleep 1; done
[[ -S /run/w15-mysql/mysql.sock ]]
sleep 2
phase=accounts
php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin.php
say ACCOUNTS_READY
phase=technical_checks
systemctl start w15-writer-probe.service w15-observer-probe.service
php8.3 -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 /opt/w15/bootstrap/w15-guest-admin.php final
systemctl mask --now ssh.service ssh.socket cron.service atd.service apt-daily.timer apt-daily-upgrade.timer >/dev/null 2>&1 || true
chmod -R go-rwx /root/w15
touch /var/lib/w15/provision-complete
say PROVISION_COMPLETE 'technical infrastructure only; F1c remains closed'
