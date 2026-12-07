#!/bin/bash
set -Eeuo pipefail
[[ $EUID == 0 && $(hostname) == salon-w15 ]]
sysctl -w net.ipv6.conf.all.disable_ipv6=1 net.ipv6.conf.default.disable_ipv6=1 >/dev/null
ip link set enp0s3 up
ip addr replace 10.0.2.15/24 dev enp0s3
ip route replace default via 10.0.2.2 dev enp0s3
for net in 10.0.2.0/25 10.0.2.128/25 10.0.0.0/8 26.0.0.0/8 172.16.0.0/12 192.168.0.0/16 169.254.0.0/16 100.64.0.0/10 224.0.0.0/4; do ip route replace prohibit "$net"; done
# VirtualBox's in-process DNS proxy only, not a host/LAN server.
ip route replace 10.0.2.3/32 dev enp0s3 scope link
printf 'nameserver 10.0.2.3\n' >/etc/resolv.conf
ip -j route >/var/lib/w15/provision-routes.json
for target in 10.0.2.2 192.168.1.9 192.168.56.1 26.29.150.91; do
 if ip route get "$target" >/dev/null 2>&1; then echo 'W15|FAILED|host route unexpectedly reachable';exit 2;fi
done
echo 'W15|NETWORK_GUARD_READY|NAT in-process DNS proxy exception; host/LAN/VPN prohibited'
