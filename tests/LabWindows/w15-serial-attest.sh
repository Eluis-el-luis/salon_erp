#!/bin/bash
set -Eeuo pipefail
umask 077
[[ $EUID == 0 && $(hostname) == salon-w15 ]]
stage=${1:-provisioned}
[[ $stage == provisioned || $stage == offline ]]
if [[ $stage == offline ]]; then
 [[ ! -e /var/lib/w15/offline-attested ]]
 [[ $(find /sys/class/net -mindepth 1 -maxdepth 1 ! -name lo | wc -l) == 0 ]]
 systemctl start w15-writer-probe.service w15-observer-probe.service
fi
bash /opt/w15/bootstrap/w15-guest-inventory.sh
mkdir -p /var/lib/w15/infrastructure
if [[ -f /var/log/w15/ga-userspace-install.log ]]; then
 cp /var/log/w15/ga-userspace-install.log /var/lib/w15/infrastructure/ga-userspace-install-public.log
fi
sha256sum /opt/w15/bootstrap/*.php /opt/w15/bootstrap/*.sh >/var/lib/w15/infrastructure/bootstrap-sha256.txt
systemctl is-enabled w15-guest-control.service > /var/lib/w15/infrastructure/guest-control-enabled.txt || true
tar -czf "/var/lib/w15/${stage}-public-evidence.tar.gz" -C /var/lib/w15 infrastructure final-identity.json setup-identity.json provision-routes.json provision-firewall.txt package-candidates.txt sury-key-public.txt mysql-key-public.txt mysqld-dependencies.txt
if [[ $stage == offline ]]; then
 touch /var/lib/w15/offline-attested
 systemctl disable w15-offline-attest.service >/dev/null 2>&1
fi
printf 'W15|PUBLIC_EVIDENCE|%s|' "$stage" >/dev/ttyS0
base64 -w 0 "/var/lib/w15/${stage}-public-evidence.tar.gz" >/dev/ttyS0
printf '\nW15|ATTESTATION_COMPLETE|%s\n' "$stage" >/dev/ttyS0
