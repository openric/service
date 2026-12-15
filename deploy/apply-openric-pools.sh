#!/usr/bin/env bash
# Give the OpenRiC service and OpenRiC Workspace PHP pools of their own, so a flood on another
# site of this host cannot starve them (docs/findings/2026-12-04-hang.md). Run as root:
#   sudo bash /usr/share/nginx/OpenRiC/deploy/apply-openric-pools.sh
# Every step is checked; if a check fails, everything is put back as it was.
set -euo pipefail

here=$(cd "$(dirname "$0")" && pwd)
pools=/etc/php/8.3/fpm/pool.d
sites=(/etc/nginx/sites-enabled/ric.theahg.co.za.conf /etc/nginx/sites-enabled/workspace.openric.org.conf)
socks=(/run/php-fpm.openric-service.sock /run/php-fpm.openric-workspace.sock)
stamp=$(date +%Y%m%d%H%M%S)
# Backups outside sites-enabled, which nginx loads in full.
backup=/var/backups/openric-pools-$stamp
mkdir -p "$backup"

for s in "${sites[@]}"; do
  real=$(readlink -f "$s")
  grep -q 'fastcgi_pass unix:/run/php/php8.3-fpm.sock;' "$real" || { echo "$real does not use the shared pool; nothing changed"; exit 1; }
done

rollback() {
  echo "A check failed; putting everything back."
  rm -f "$pools/openric.conf" "$pools/openric-workspace.conf"
  for s in "${sites[@]}"; do real=$(readlink -f "$s"); [ -f "$backup/$(basename "$real")" ] && cp "$backup/$(basename "$real")" "$real"; done
  php-fpm8.3 -t && systemctl reload php8.3-fpm
  nginx -t && systemctl reload nginx
  exit 1
}
trap rollback ERR

install -m 644 "$here/php-fpm-openric.conf" "$pools/openric.conf"
install -m 644 "$here/php-fpm-openric-workspace.conf" "$pools/openric-workspace.conf"
php-fpm8.3 -t
systemctl reload php8.3-fpm
sleep 2
for k in 0 1; do test -S "${socks[$k]}"; done

for k in 0 1; do
  real=$(readlink -f "${sites[$k]}")
  cp "$real" "$backup/"
  sed -i "s#fastcgi_pass unix:/run/php/php8.3-fpm.sock;#fastcgi_pass unix:${socks[$k]};#" "$real"
done
nginx -t
systemctl reload nginx
sleep 2

curl -sf --max-time 10 https://ric.theahg.co.za/api/ric/v1/health | grep -q '"status":"ok"'
curl -sf --max-time 10 -o /dev/null https://workspace.openric.org/discover
trap - ERR
echo "Done: the service and the Workspace run on their own PHP pools. The old site files are in $backup."
