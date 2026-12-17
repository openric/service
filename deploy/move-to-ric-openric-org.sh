#!/usr/bin/env bash
# OpenRiC - move the reference service to ric.openric.org, stage 2 (docs/plans/2026-12-07-move-to-ric-openric-org.md).
# Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Run as root:  sudo /usr/share/nginx/OpenRiC/deploy/move-to-ric-openric-org.sh
# Undo:         sudo /usr/share/nginx/OpenRiC/deploy/move-to-ric-openric-org.sh --undo
#
# 1. Keeps copies of both nginx sites and .env in /root/ric-move-backup.
# 2. The service answers on ric.openric.org (APP_URL) and mints its IRIs under https://w3id.org/openric (RIC_BASE_URI).
# 3. ric.openric.org serves the service; ric.theahg.co.za sends every request there with a 301 (Heratio's /ric/ to
#    heratio.org). If nginx -t fails, everything is put back and nothing is reloaded.
# 4. Rebuilds the public SPARQL graph so it holds the new IRIs.
set -euo pipefail

APP=/usr/share/nginx/OpenRiC
AVAIL=/etc/nginx/sites-available
ENABLED=/etc/nginx/sites-enabled
BACKUP=/root/ric-move-backup
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)."; exit 1; }

restore() {
    cp -a "$BACKUP/ric.theahg.co.za.conf" "$AVAIL/ric.theahg.co.za.conf"
    # On 17 Dec 2026 the enabled site was a copy, not a link; it was kept as ric.theahg.co.za.enabled.conf.
    if [ -f "$BACKUP/ric.theahg.co.za.enabled.conf" ]; then cp -a "$BACKUP/ric.theahg.co.za.enabled.conf" "$ENABLED/ric.theahg.co.za.conf"; fi
    if [ -f "$BACKUP/ric.openric.org.conf" ]; then cp -a "$BACKUP/ric.openric.org.conf" "$AVAIL/ric.openric.org.conf"; fi
    cp -a "$BACKUP/env" "$APP/.env"
}

if [ "${1:-}" = "--undo" ]; then
    [ -d "$BACKUP" ] || { echo "No backup in $BACKUP."; exit 1; }
    restore
    nginx -t && systemctl reload nginx
    sudo -u www-data /usr/bin/php8.3 "$APP/artisan" config:clear >/dev/null
    sudo -u www-data /usr/bin/php8.3 "$APP/artisan" openric:rebuild-graph
    echo "Put back: ric.theahg.co.za serves the service again, with its old IRIs."
    exit 0
fi

[ -f /etc/letsencrypt/live/ric.openric.org/fullchain.pem ] || { echo "No certificate for ric.openric.org."; exit 1; }
mkdir -p "$BACKUP"
cp -a "$AVAIL/ric.theahg.co.za.conf" "$BACKUP/ric.theahg.co.za.conf"
if [ -f "$AVAIL/ric.openric.org.conf" ]; then cp -a "$AVAIL/ric.openric.org.conf" "$BACKUP/ric.openric.org.conf"; fi
cp -a "$APP/.env" "$BACKUP/env"
echo "1. Backed up to $BACKUP"

# The address and the IRI base. The values hold no # or spaces, so they need no quotes.
sed -i 's|^APP_URL=.*|APP_URL=https://ric.openric.org|' "$APP/.env"
if grep -q '^RIC_BASE_URI=' "$APP/.env"; then
    sed -i 's|^RIC_BASE_URI=.*|RIC_BASE_URI=https://w3id.org/openric|' "$APP/.env"
else
    printf '\n# Entity IRIs are minted under w3id.org (move to ric.openric.org, 17 Dec 2026)\nRIC_BASE_URI=https://w3id.org/openric\n' >> "$APP/.env"
fi
echo "2. .env: APP_URL=https://ric.openric.org, RIC_BASE_URI=https://w3id.org/openric"

cp "$APP/deploy/ric.openric.org.conf" "$AVAIL/ric.openric.org.conf"
cp "$APP/deploy/ric.theahg.co.za.conf" "$AVAIL/ric.theahg.co.za.conf"
ln -sf "$AVAIL/ric.openric.org.conf" "$ENABLED/ric.openric.org.conf"
# The enabled site must be a link, or nginx goes on reading an old copy.
if [ -f "$ENABLED/ric.theahg.co.za.conf" ] && [ ! -L "$ENABLED/ric.theahg.co.za.conf" ]; then
    cp -a "$ENABLED/ric.theahg.co.za.conf" "$BACKUP/ric.theahg.co.za.enabled.conf"
fi
ln -sf "$AVAIL/ric.theahg.co.za.conf" "$ENABLED/ric.theahg.co.za.conf"
if ! nginx -t; then
    restore
    echo "nginx -t failed: everything is put back, nothing was reloaded."
    exit 1
fi
systemctl reload nginx
sudo -u www-data /usr/bin/php8.3 "$APP/artisan" config:clear >/dev/null
echo "3. nginx reloaded: ric.openric.org serves, ric.theahg.co.za redirects"

echo "4. Rebuilding the SPARQL graph (a few minutes)..."
sudo -u www-data /usr/bin/php8.3 "$APP/artisan" openric:rebuild-graph

echo
echo "Checks:"
curl -s -o /dev/null -w "   new health        %{http_code}\n" https://ric.openric.org/api/ric/v1/health
curl -s -o /dev/null -w "   old address       %{http_code} -> %{redirect_url}\n" https://ric.theahg.co.za/api/ric/v1/health
curl -s -o /dev/null -w "   Heratio /ric/     %{http_code} -> %{redirect_url}\n" https://ric.theahg.co.za/ric/x
curl -s "https://ric.openric.org/api/ric/v1/records?limit=1" | grep -o '"@id":"[^"]*"' | head -1 | sed 's/^/   first IRI         /'
echo "Done."
