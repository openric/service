# OpenRiC Service — deployment notes

## What this is

A standalone Laravel 13 app (13.47.0 since the move in openric/service#22) that serves `/api/ric/v1/*`. Its code came from Heratio's
`ahg-ric`, `ahg-api` and `ahg-core` packages and now lives in this repository under `packages/`; composer loads only `./packages/*`, so nothing is shared with Heratio at run time.

Since 16 December 2026 the service has its own MySQL database, `openric_reference`, on this host, with its own user whose rights cover that database only. It was loaded once from Heratio with `php artisan openric:split-export FILE`, and the service no longer reads Heratio's database. Laravel's own tables (cache, sessions, jobs) come from the service's migrations: `php artisan migrate`. The database password must be quoted in `.env` (`DB_PASSWORD="..."`): an unquoted `#` starts a comment and cuts the value. The plan for the rest of the split is in `docs/plans/2026-12-05-heratio-split.md`.

## Local test

```bash
cd /usr/share/nginx/OpenRiC
php artisan serve --port=8100 --host=127.0.0.1
# in another shell:
curl http://127.0.0.1:8100/api/ric/v1/health
# {"status":"ok","service":"RIC-O Linked Data API","version":"...","store":{"status":"ok","ms":12},"scheduled":{...}}
```

### What `/health` reports

`/health` always answers 200 with JSON. Read the `status` field:

- `ok`: the service is running and the triple store answered a trivial `ASK {}` query.
- `degraded`: the store did not answer within the bound. `store.status` is then `unreachable`. The service waits at most 2 seconds to connect and 3 seconds for an answer, so `/health` answers within about 3 seconds even when the store hangs. On 4 December 2026 the store hung while `/health` still said `ok`. That is why the store check was added.

`store.ms` is how long the check took. `scheduled` lists when each scheduled command last succeeded. A command is stale after 30 hours, or if it has never succeeded.

The uptime check (`deploy/uptime-check.sh`) and the freshness workflow both treat anything but `ok` as a failure.

### Its own PHP pool

The service runs on a PHP pool of its own, `openric` (`deploy/php-fpm-openric.conf`, socket `/run/php-fpm.openric-service.sock`, up to 10 workers). OpenRiC Workspace has `openric-workspace` (up to 15 workers). Before that, both shared the host's pool `www` with PSIS, AtoM and other sites, and a crawler flood on those sites starved them on 4 December 2026 (`docs/findings/2026-12-04-hang.md`). To install the pools or set them up again, run `sudo bash deploy/apply-openric-pools.sh`. It checks each step and puts everything back if a check fails. The slow log is `/var/log/php8.3-fpm.openric.slow.log`.

### Time limits on outside calls

From 15 December 2026 nothing the service calls out to can hold a PHP worker for good. Every HTTP call has a timeout (the health check's store probe 3 seconds, SPARQL queries 30). Every outside program a request starts runs under `timeout`: `convert` for thumbnails and the SHACL check 60 seconds, `pdftotext` 30 and `pdfinfo` 10. A program that hangs is stopped and the request fails as it would on a bad file; one that ignores the stop is killed two seconds later. The only program left without a limit is the admin RiC sync, which is started in the background on purpose. `tests/Unit/BoundedBackendsTest.php` fails on any new call without a limit.

### Where the store runs

Fuseki 6.3.0 runs in the Docker container `fuseki` (image `ahg/jena-fuseki:6.3.0`), on `127.0.0.1:3030`, with its data in `/var/lib/fuseki6`. It has been live since 8 December 2026. Fuseki 5.6.0's data in `/var/lib/fuseki` is kept for rollback. `/opt/fuseki` points to an old 5.1.0 unpack and is not what runs. Check it directly with `curl http://localhost:3030/$/ping`.

## Production wiring — already provisioned

The host already has the vhost file at
`/etc/nginx/sites-available/ric.theahg.co.za.conf`. The current version serves
the Flask community site at `/` and was waiting for a Laravel app to land at
`/app`. We don't use the `/app` prefix — instead this service serves
`/api/ric/v1/*` directly.

### ric.openric.org until the move

`ric.openric.org` resolves to this host and has its own certificate (7 December 2026). Until stage 2 of the move (`docs/plans/2026-12-07-move-to-ric-openric-org.md`) the site in `deploy/ric.openric.org.conf` only answers on that certificate and sends every request on to `ric.theahg.co.za` with a 302, so the service never mints identifiers on the new name. Without the site, nginx answered the name from its default site with another site's certificate. The file's header has the apply and verify commands.

### One-shot apply

```bash
sudo cp /usr/share/nginx/OpenRiC/deploy/ric.theahg.co.za.conf /etc/nginx/sites-available/
sudo nginx -t && sudo systemctl reload nginx
```

The new vhost:

- Keeps the Flask community site (`/`, `/docs`, `/whats-new`, `/explorer`,
  `/login`, `/register`, `/logout`, `/ric-api`, `/static`) proxying to port 5055.
- Serves the Laravel API at `/api/ric/v1/*` (longest-prefix match wins, so
  these never conflict).
- Serves the spec-canonical semantic URI resolver at `/id/{kind}/{id}`
  (openric-spec viewing-api §3.1). Content-negotiates `Accept` and 303s
  to either the JSON-LD API endpoint or the human-readable view. The
  `location ~ ^/id(/|$)` block must stay in the vhost — without it
  nginx returns its own 404 before Laravel sees the request.
- 301-redirects old `/sparql` and `/oai` → `/api/ric/v1/sparql` and
  `/api/ric/v1/oai` for back-compat.
- Drops the dead `/app/*` + `@laravel` blocks that referenced a Laravel app
  that was moved into Heratio.

### Verify

```bash
curl -sI https://ric.theahg.co.za/api/ric/v1/health
# HTTP/2 200
# content-type: application/json
```

## Scheduler — NOT provisioned until you install the cron file

Unlike the vhost and the systemd drop-in, this one was missing. Every other
Laravel app on this host (heratio, registry, callhub, sasa) has a `schedule:run`
entry in `/etc/cron.d/`; OpenRiC did not, so anything in `routes/console.php`
was scheduled and then silently never ran. Found 2026-09-28 when the daily
digest was added.

```bash
sudo cp /usr/share/nginx/OpenRiC/deploy/cron/openric-schedule /etc/cron.d/openric-schedule
sudo chown root:root /etc/cron.d/openric-schedule
sudo chmod 0644 /etc/cron.d/openric-schedule
```

Verify what is registered, and when it next fires:

```bash
php artisan schedule:list
```

Note the times shown are UTC. `openric:daily-digest` is declared as 06:30
`Africa/Johannesburg` and appears as `30 4 * * *`.

Two things that are easy to get wrong here:

- **Run as `www-data`, never root.** Running `artisan` as root creates
  root-owned files under `storage/` that the php-fpm worker then cannot write.
- Cron-driven `artisan` is **not** subject to the php-fpm `ProtectSystem=full`
  restriction, because it is forked from cron rather than from the
  `php8.3-fpm.service` unit. That is why the digest can write
  `/var/spool/workbench/notifications` from here, and it is also why a daily
  log written by cron can succeed while a web request still fails.

## Mint the service API key (for Heratio → this service auth)

After the vhost is live, run on the server:

```bash
cd /usr/share/nginx/OpenRiC
# Pick an owner user id (any admin):
mysql heratio -sNe "SELECT id,username FROM user WHERE username='johanpiet'"
# e.g. 900148

php artisan ric:mint-service-key --owner=900148 --name="heratio → openric-service"
# Output:
#   Key minted (row id=NNN, prefix=xxxxxxxx, scopes=read,write,delete).
#   Copy the following into Heratio's .env:
#     RIC_SERVICE_API_KEY=<64-char hex>
#   This is the LAST time the raw key is shown.
```

## Flip Heratio to use the service

Edit Heratio's `.env`:

```
RIC_API_URL=https://ric.theahg.co.za/api/ric/v1
RIC_SERVICE_API_KEY=<paste from the mint command>
RIC_HTTP_TIMEOUT=5
```

Reload config:

```bash
cd /usr/share/nginx/heratio
php artisan config:clear
php artisan ric:verify-split  # should return 15 pass, 0 fail
```

## Rollback

Of the switch to the service's own database: copy `.env.bak-heratio-20261216` back over `.env` (it points at Heratio's database). Anything written since the switch (counts, questions, key requests) stays in `openric_reference`.
