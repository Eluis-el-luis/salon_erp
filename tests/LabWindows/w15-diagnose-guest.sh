#!/bin/bash
set -Eeuo pipefail
[[ $EUID == 0 && $(hostname) == salon-w15 ]]
ps -eo user,pid,ppid,stat,etime,pcpu,comm,wchan:25 | grep -E 'mysqld|cloud-init|systemctl|php|PID' | sed 's/^/W15|PROCESS_DIAG|/'
w15_mysql_pid=$(pgrep -x mysqld || true)
if [[ -n $w15_mysql_pid ]]; then
 ps -L -p "$w15_mysql_pid" -o pid,tid,pcpu,stat,comm,wchan:25 --sort=-pcpu | head -n 12 | sed 's/^/W15|THREAD_DIAG|/'
 cat "/proc/$w15_mysql_pid/io" | sed 's/^/W15|IO_DIAG|/'
 sleep 5
 cat "/proc/$w15_mysql_pid/io" | sed 's/^/W15|IO_DIAG_AFTER|/'
fi
for f in /var/log/w15/mysql-initialize.private /var/log/w15/mysql-runtime.log; do
 if [[ -f $f ]]; then
  stat -c 'W15|LOG_METADATA|%n bytes=%s modified=%y' "$f"
  grep -viE 'password|credential|secret' "$f" | grep -E 'InnoDB|initialization|Data Dictionary|ready for connections|Shutdown|\[ERROR\]' | tail -n 20 | sed 's/^/W15|MYSQL_EVENT_DIAG|/' || true
 fi
done
systemctl show w15-mysql.service -p ActiveState -p SubState -p Result | sed 's/^/W15|SERVICE_DIAG|/'
for f in /opt/w15/bootstrap/w15-outside-probe.php /opt/w15/bootstrap/w15-offline-maintenance.sh; do
 if [[ -f $f ]]; then stat -c 'W15|SOURCE_METADATA|%n bytes=%s permissions=%a' "$f";sha256sum "$f" | sed 's/^/W15|SOURCE_HASH_DIAG|/';fi
done
printf 'W15|DIAGNOSTIC_COMPLETE|read-only new-guest metadata\n'
