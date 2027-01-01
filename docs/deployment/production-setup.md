# Production deployment checklist

How the reference service at ric.openric.org is set up (since 17 December 2026; ric.theahg.co.za only redirects there permanently, path included), and what to check after any change to it. The values are the real ones for this host; another deployment substitutes its own. Secrets live only in `.env` and never in the repository.

## 1. Environment (`.env`)

`.env` is owned by `root:www-data` with mode 640, so the php-fpm worker can read it and other users cannot.

| Setting | Production value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns on the HTTPS redirect in `SecurityHeadersMiddleware` |
| `APP_DEBUG` | `false` | With `true`, a failing request shows a stack trace with file paths and configuration values |
| `LOG_LEVEL` | `info` | `debug` fills `storage/logs` with query detail |
| `APP_URL` | `https://ric.openric.org` | The service's address: links, thumbnails, and the base of every IRI unless `RIC_BASE_URI` is set |
| `RIC_BASE_URI` | `https://w3id.org/openric` | The base of every IRI the service sends, kept apart from the address and never taken from the host a request came in on (`AhgRic\Support\Iri`). Run `php artisan openric:rebuild-graph` after changing it, so the SPARQL store holds the same IRIs |
| `OPENRIC_OPEN_WRITE` | `false` | Anonymous writes stay off; the sandbox purge handles any that were made while it was on |
| `OPENRIC_AI_DAILY_CAP` | `200` (the default when unset) | The most model calls the wizard's `/api/ric/v1/wizard/suggest` makes in a day for the whole server, on top of 10 a minute per caller; after that it answers 429. `0` stops it |

: Environment settings for production

Secrets kept in `.env` and nowhere else: `APP_KEY`, `DB_PASSWORD`, `FUSEKI_USER` and `FUSEKI_PASSWORD`, `OPENRIC_AI_KEY`, `OPENRIC_STATS_TOKEN`. Read them with `grep`, never print them.

The configuration is not cached (`bootstrap/cache` holds only `packages.php` and `services.php`), so an edit to `.env` takes effect on the next request. If anyone ever runs `php artisan config:cache`, every later `.env` edit needs it run again.

The AI wizard (`OPENRIC_AI_URL`, `OPENRIC_AI_KEY`, `OPENRIC_AI_MODEL`) calls the AHG gateway only. Before the call it masks email addresses and any run of ten or more digits (phone and ID numbers) in the description; names are not masked. A suggestion comes back marked `generated`, and the openric.org wizard shows it as suggested by an AI model on every step.

Changing `APP_ENV` does not affect artisan: `bin/release` runs no artisan commands, and none of the `openric:` commands asks for confirmation in production.

## 2. Web server (nginx)

The site file is `/etc/nginx/sites-enabled/ric.openric.org.conf`; the copy in `deploy/ric.openric.org.conf` is the reference. The old host keeps its own site file, `deploy/ric.theahg.co.za.conf`, which does nothing but redirect.

- Port 80 answers every request with a 301 to HTTPS.
- TLS uses the Let's Encrypt certificate for theahg.co.za, renewed by Certbot.
- nginx passes `HTTPS=on` to php-fpm through `fastcgi_params`, so Laravel sees requests as secure. No proxy sits in between, so `X-Forwarded-Proto` and trusted proxies are not needed.
- nginx sets `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options`, `Referrer-Policy` and the Content Security Policy. The middleware sets only `Strict-Transport-Security` and `Permissions-Policy`. Setting a header in both places sends it twice; that happened once already.
- The old `openric.org` site file on this host was switched off on 30 November 2026 and kept in `sites-available`. The public openric.org is on GitHub Pages. Do not enable that file again.

### Where identifiers resolve

- `/id/{kind}/{id}` (the spec's semantic URI) and the short entity paths (`/informationobject/{slug}`, `/actor/{slug}`, `/place/{id}` and the rest) answer 303 with `Vary: Accept`.
- A data client (`Accept` with JSON-LD, JSON, Turtle or RDF/XML) goes to `/api/ric/v1/{collection}/{id}`.
- A browser goes to the record page in the Graph Explorer, `https://viewer.openric.org/?start=/{segment}/{id}`. `OPENRIC_RECORD_PAGE` in `.env` overrides the record page for both forms (from v0.18.8).
- An unpublished record answers 404 on `/id/`, and the redirect never names its slug.
- The `/{instance}/{type}/{key}` resolver behaves the same, but nginx does not pass it to the app on this host.

## 3. php-fpm and file permissions

php-fpm runs with `ProtectSystem=full`, which makes `/usr` read-only for the worker. The drop-in `/etc/systemd/system/php8.3-fpm.service.d/openric-storage.conf` grants write access back:

```ini
[Service]
ReadWritePaths=/usr/share/nginx/OpenRiC/storage
ReadWritePaths=/usr/share/nginx/OpenRiC/bootstrap/cache
```

The account that deploys (runs `composer install` after a release) must be able to write `bootstrap/cache`, because `package:discover` writes there. On 23 and 28 December 2026 it could not, and the install stopped. `bin/release` now refuses a release when the account running it cannot write `bootstrap/cache`, and prints the fix: `setfacl -m u:<account>:rwx bootstrap/cache`, run as root.

`storage/logs` carries a default ACL for `www-data`. Do not run `php artisan` as root in this directory: a log file created by root blocks the worker until it is chowned. Use `sudo -u www-data php artisan ...`.

## 4. Code that runs

The service code in `packages/ahg-ric` is mirrored into `vendor/ahg/ric`, and only the vendor copy runs. A release copies each changed file with `install -m 664` and compares the two with `cmp`. Files under `app/`, `config/` and the root `routes/` are live as soon as they are saved.

## 5. Scheduler

`/etc/cron.d/openric-schedule` runs `schedule:run` every minute as `www-data`, under `flock`, logging to `storage/logs/schedule.log`. It is installed from `deploy/cron/openric-schedule`. Until 27 November 2026 it logged to `/var/log/openric-schedule.log`, which `www-data` cannot create, so the scheduler never started and neither command below ran from 28 September.

To see how current the public graph is, read `sparql_graph` in the service description: `built_at` is the last build that changed it, `checked_at` the last run that checked it (a run that finds nothing changed counts), and `stale` is true when no run has checked it for 30 hours. `storage/app/openric-graph/<dataset>/checked.json` holds the last check.

`/api/ric/v1/health` lists every scheduled command under `scheduled`, with `last_success` and `stale` (true when it has not succeeded for 30 hours, or never has). It is recorded in `storage/app/openric-schedule/last-success.json` each time a scheduled command exits with 0, from v0.18.13.

Something outside the host reads these too, because a scheduler that stops cannot report itself (it stopped silently from 28 September to 27 November 2026). The GitHub workflow `freshness.yml` in `openric/service` runs `bin/check-freshness` against the live service at 07:15 and 19:15 SAST. It fails, naming each cause, when the service does not answer, `/health` is not `ok`, a scheduled command is stale or has never succeeded, `sparql_graph` is stale, `GET /api/ric/v1/agents?limit=1` (a route that reads the database) does not answer 200, or the first built asset named in `/build/manifest.json` does not answer 200 (from 28 December 2026: a file the web server cannot read, as on 23 December, breaks these while `/health` still answers). GitHub emails a failed scheduled run to the person who last changed the workflow's schedule (Dr Johan Pieterse), and the run shows red on the repository's Actions page. Run it yourself at any time with `BASE=https://ric.openric.org/api/ric/v1 bin/check-freshness`, or from the Actions page with "Run workflow". GitHub pauses scheduled workflows after 60 days with no commit to the repository, and the Actions page then says so: re-enable it there.

Stale means no success for 30 hours. When the check fails, read `storage/logs/schedule.log` for the run, then `storage/logs/laravel-*.log`; a graph rebuild whose check failed keeps the old graph and raises a Workbench notification.

| Command | When (SAST) | What it does |
|---|---|---|
| `openric:rebuild-graph` | 03:00 daily | Rebuilds the public SPARQL graph from the API serializer. It refuses the build if a `rico:` term is not in RiC-O 1.1, an `openricx:` term is not in the published extension ontology, or the size moves outside half to double the last build. A shrink below half is accepted when every entity that dropped out of the build answers 404 (withdrawn or deleted), from v0.18.15; if any still answers, the API's lists broke and the old graph is kept. Every run, also one that finds nothing changed, compares the live graph's content with the last build, from v0.18.17 (see "What the rebuild checks"). When every entity is withdrawn, the graph is cleared. `--force` accepts any size. |
| `openric:daily-digest` | 06:30 daily | Sends the daily digest |

: Scheduled commands

## 6. Fuseki

Fuseki runs in the Docker container `fuseki` and listens on `127.0.0.1:3030` and on `192.168.122.1:3030`, the libvirt bridge, so the virtual machines on this host (heratio-dev among them) can reach the shared store. No web proxy reaches it. Queries need no login. Every write needs basic authentication (OpenRiC's comes from `.env`): SPARQL Update only at `/<dataset>/update` and Graph Store writes only at `/<dataset>/data`. From 29 November 2026 a dataset's own address answers reads only; until then it took updates and writes without a login. Each dataset's configuration is in `/var/lib/fuseki/configuration/`, with the copy from before that change kept as `*.ttl.pre-root-writes-20261129`. Datasets: `openric` (live, rebuilt from the API), `openric_staging` (disposable, for tests), `openric-model` (the RiC-O 1.1 ontology, and Heratio data alongside it), `ric` (Heratio and PSIS) and `openric-workspace-live` (OpenRiC Workspace, which rewrites every graph each night). The rebuild keeps up to seven N-Triples backups of the live graph in `storage/app/openric-graph/openric/`; it backs up no other dataset.

Fuseki's log is the container's own (`docker logs fuseki`). It names each request, its address and its result, but not the caller, and recreating the container starts it again. It does not show a request refused at the login (checked on 30 November 2026), so a writer with a wrong password has to be looked for in that writer's own log. Since 8 December 2026 it runs Fuseki 6.3.0, with its data in `/var/lib/fuseki6`; how it is built, run and taken back to 5.6.0 is in [docs/ops/fuseki](../ops/fuseki/README.md). Sign-in is still `shiro.ini` in that folder: check that its `[urls]` rules require the login for `/update`, `/data` and `/$/`. An unsigned read of `/<dataset>/data` must answer 401. `shiro.ini` holds the admin password and is readable by every account, so the folder itself is closed: `/var/lib/fuseki6` belongs to the container's user (100:101) with mode 700, and reading it on the host needs `sudo`. If the folder is recreated, close it again with `sudo chown 100:101 /var/lib/fuseki6 && sudo chmod 700 /var/lib/fuseki6`.

### What the rebuild checks

From v0.18.17 every run of `openric:rebuild-graph` reads the whole live graph and compares what it says with what the last build wrote, including the runs that find nothing changed in the API. Order and blank node names do not count; a changed, added or lost value does, even when the number of triples is the same. If the graph differs, the rebuild writes the right graph, keeps the one it found as `storage/app/openric-graph/<dataset>/altered-*.nt` (the last 30), and raises a Workbench alert "OpenRiC graph was altered". Treat that alert as a security question: compare the kept file with the newest backup and find out who wrote to the store. A Fuseki upgrade that spells literals differently would raise it once.

An entity that is listed but whose page fails, or that the last build held and is no longer listed but still answers, raises "OpenRiC graph: published entities missing" the first time. It is listed under `missing` in `last.json` until it is back.

A refused build keeps the old graph but takes out the entities that answer 404, so it never holds back a withdrawal. If that removal fails, the alert says so. The first run after the upgrade to v0.18.17 has no earlier digest to compare with and replaces the graph once; until it succeeds, a refused build cannot take anything out.

To compare the graph's values with the API's, run `bin/compare-graph`. It reads the public API and SPARQL endpoint only, changes nothing, and shares no code with the rebuild. For a sample of every entity kind (`--sample`, five by default; `--offset` moves it) it compares titles, names, dates, relations, access conditions and extents in both directions. Exit 0 means they agree, 1 that they differ, 2 that it could not compare.

Not checked: entities outside the sample in `bin/compare-graph`; whether the API itself is right; changes made and undone between two runs of the rebuild; and the other datasets in the store.

### When a record is withdrawn

Setting a record back to draft, or taking away its publication status, hides it at once from every surface that answers from the database: the record and its lists, autocomplete, the hierarchy and the record it sits under, its relations, `/id/` and its IRI (410 for a record that was in the last build, below, and 404 otherwise), OAI-PMH, exports, the graph viewer and its digital objects. Nothing needs clearing. `PublishedOnlyTest::test_a_withdrawn_record_leaves_every_public_surface` follows one record through its withdrawal; the export and graph viewer are checked by the other tests in `PublishedOnlyTest` and `GraphViewerVisibilityTest`.

The public SPARQL graph is the exception. It is a copy, rebuilt at 03:00 each day, so a withdrawn record stays queryable there until the next successful rebuild: up to about a day. A large withdrawal is no exception: from v0.18.15 the rebuild accepts a graph that shrinks because records were withdrawn, and clears the graph if all were. Before that, a graph under half its last size was refused and kept, so the withdrawn records stayed. If a rebuild's check fails for another reason, the old graph is kept and the record stays until a rebuild succeeds; the freshness check reports the graph stale after 30 hours without a successful check. To remove a withdrawn record from SPARQL now, rebuild by hand:

```
cd /usr/share/nginx/OpenRiC && sudo -u www-data php artisan openric:rebuild-graph
```

The service description's `sparql_graph.built_at` then shows the new build.

From v0.18.16 a withdrawn record gets a tombstone. Each rebuild notes the entities that were in the last published graph and now answer 404, in `storage/app/openric-graph/<dataset>/withdrawn.json`. From then on the record answers `410 Gone` at its API address, at `/id/` and at its IRI, with a short problem document (`https://openric.org/errors/withdrawn`) that gives the date and names no content. A draft that was never published is never noted, so it still answers 404 like a missing record. From v0.18.18 the 410 starts the moment the record is withdrawn: until the next rebuild notes it, the last build's own list of what it published (`last.json`, beside the register) stands in, and the problem document gives no date. A record published and withdrawn again between two rebuilds was in no build, so it answers 404. Both files are needed: if `last.json` is lost, a withdrawn record answers 404 until it is noted, and never gets noted. If a record is published again, the next rebuild drops it from the register and it answers normally. To withdraw a tombstone by hand, remove its line from the file. Any backup of the service must therefore include `last.json` and `withdrawn.json` from `storage/app/openric-graph/<dataset>/`: restored to the same place, a withdrawn record answers 410 again with its date, with no rebuild needed (checked by `PublishedOnlyTest`, 15 December 2026).

From v0.18.16 each record also names the record set it sits in (`rico:isOrWasIncludedIn` and `rico:isDirectlyIncludedIn`), so the public SPARQL graph holds the hierarchy. Before that it held none. The SPARQL Access profile (section 4.4) lists the direction in which each relation is written.

### Restoring the graph from a backup

The backup is taken just before each nightly rebuild, so it holds the graph as it stood before that run; the next rebuild brings a restored graph up to date from the API in any case. A restore drill on 15 December 2026 loaded `backup-20261215-010022.nt` into a separate Fuseki 6.3.0 container and got back all 35,001 triples, identical to the file line for line (blank node names aside). To repeat it without touching the live store:

```
docker run -d --rm --name fuseki-restore-drill -p 127.0.0.1:3399:3399 ahg/jena-fuseki:6.3.0 --port=3399 --mem --update /drill
curl -X PUT -H 'Content-Type: application/n-triples' --data-binary @storage/app/openric-graph/openric/backup-YYYYMMDD-HHMMSS.nt 'http://127.0.0.1:3399/drill/data?default'
curl -H 'Accept: text/csv' --data-urlencode 'query=SELECT (COUNT(*) AS ?n) WHERE {?s ?p ?o}' http://127.0.0.1:3399/drill/sparql
docker stop fuseki-restore-drill
```

To restore the live graph itself, send the same `PUT` to `http://127.0.0.1:3030/openric/data?default` with the Fuseki login from `.env`; the next rebuild will raise "OpenRiC graph was altered" once, because the store no longer holds what the last build wrote. Restore `last.json` and `withdrawn.json` to the same folder too (see above).

From 16 December 2026 `/etc/cron.d/openric-graph-offsite` (installed from `deploy/cron/openric-graph-offsite`) copies the whole folder, backups, `last.json` and `withdrawn.json` included, to `/mnt/nas/heratio/backups/openric-service/openric-graph/` at 03:30, after the rebuild. Nothing is deleted there. Each run adds a line to `storage/logs/graph-offsite.log`; a failed copy also raises a Workbench notification.

### Backing up and restoring the service's own data

Since 16 December 2026 the service has its own database, `openric_reference`. `bin/backup` backs up everything a restore needs into one folder, readable by its owner only:

- `database.sql.gz`, a `mysqldump` of the database;
- `files.tar`, the folders of `storage/app` that hold data (`uploads`, `thumbnails`, `private`, `public` and `openric-graph`, with `last.json` and `withdrawn.json`);
- `env`, the settings, which hold the application key and the database password;
- `manifest.json`, with the table and migration counts;
- `SHA256SUMS`.

Any part that fails stops it with a non-zero exit. `/etc/cron.d/openric-backup`, installed from `deploy/cron/openric-backup`, runs it at 02:45 as `www-data`, into `/mnt/nas/heratio/backups/openric-service/full/`, keeping the newest fourteen. Each run is logged in `storage/logs/backup.log`; a failed run also raises a Workbench notification.

```
sudo cp deploy/cron/openric-backup /etc/cron.d/openric-backup
sudo -u www-data bin/backup --to=/mnt/nas/heratio/backups/openric-service/full --keep=14
```

`bin/restore --from=FOLDER` checks the digests and changes nothing. `--database=NAME` loads the dump into a database of that name, and `--files-to=PATH` unpacks the files there. Restoring over the live database and `storage/app` needs `--live --yes`. The settings are never copied over `.env`: compare them by hand.

A restore drill on 18 December 2026 checked a backup's digests, unpacked its files into a scratch folder, and loaded its dump into a separate MySQL 8.0 container. All 126 tables and 5 migrations came back, as the manifest gives. To repeat it without touching the live server:

```
bin/restore --from=FOLDER --files-to=/tmp/restore-drill
docker run -d --rm --name openric-svc-drill -e MYSQL_ROOT_PASSWORD=drill -e MYSQL_DATABASE=drill mysql:8.0
gunzip -c FOLDER/database.sql.gz | docker exec -i openric-svc-drill mysql -uroot -pdrill drill
docker exec openric-svc-drill mysql -uroot -pdrill -N -e "SELECT count(*) FROM information_schema.tables WHERE table_schema='drill'"
docker stop openric-svc-drill
```

## 7. API keys

Mint keys with `openric:issue-key` (or `ric:mint-service-key` for the Heratio service key) and switch them off with `openric:revoke-key`. A raw key is shown once, at minting. Delete routes need the `delete` scope, not `write`.

The `/admin/ric` pages (sync status, queue, orphans, entity browse and edit) need a signed-in session or a key with the `admin` scope, from v0.18.7; without one they answer 401, and a key without `admin` gets 403. The app has no login page, so mint an operator key with `ric:mint-service-key --scopes=read,admin` and send it as `X-API-Key`. Never grant `admin` to a key issued from a public key request. On ric.openric.org nginx also answers 404 for `/admin`.

The AtoM-compatible API (`/api/v1/*` and the legacy `/api/*` routes) and the `/api/v2` privacy, breach and audit reads need the same `admin` scope or a session, from v0.18.9. They read drafts, donors and accessions. nginx answers 404 for them on ric.openric.org; a deployment that passes `/api` to the app gets the app's own refusal instead.

SPARQL (`/api/ric/v1/sparql`) answers from its own dataset only: from v0.18.9 a query with a `SERVICE` clause gets 403, so the store never fetches an address a caller names. To refuse it in Fuseki as well, set `arq:httpServiceAllowed false` in the dataset's configuration.

## 8. Checks after a deployment

```
curl -sI http://ric.openric.org/ | head -1                                    # 301
curl -sI https://ric.theahg.co.za/api/ric/v1/ | grep -i '^location'          # https://ric.openric.org/api/ric/v1/
curl -sI https://ric.openric.org/api/ric/v1/ | grep -ci x-frame-options        # 1
curl -s https://ric.openric.org/api/ric/v1/ | jq -c '{version, spec: .openric_conformance.spec_version}'
curl -s https://ric.openric.org/api/ric/v1/ | jq -c .sparql_graph                  # stale: false
curl -s https://ric.openric.org/api/ric/v1/health | jq -c .scheduled              # each stale: false after its first run
curl -s -o /dev/null -w '%{http_code}\n' -X DELETE https://ric.openric.org/api/ric/v1/places/1   # 401
systemctl show php8.3-fpm | grep ReadWritePaths                                # includes OpenRiC
/usr/share/nginx/openric-spec/conformance/probe.sh                             # read-only conformance probe
```

The probe only reads. Probes or tests that write go to `openric_staging`, never to the live dataset.

## 9. Conformance probe

The probe is `conformance/probe.sh` in the specification repository (`/usr/share/nginx/openric-spec`, GitHub `openric/spec`). It checks the service against the specification version of that checkout: the endpoints, the JSON Schemas and the SHACL shapes of each profile. Run it from a checkout at the release you mean to verify, and give that version with every result.

```
cd /usr/share/nginx/openric-spec && git log -1 --oneline       # the spec version the run checks
BASE=https://ric.openric.org/api/ric/v1 bash conformance/probe.sh --profile=export-only --json=/tmp/export-only.json
```

- It needs `python3` with `jsonschema`, `pyshacl` and `rdflib`; without them the SHACL and triple checks are skipped, not passed.
- The service allows 60 requests a minute from one address. A run that is not throttled meets HTTP 429 and its counts are not valid: pause between profiles, as the scheduled run does (65 seconds), or between requests.
- The write round trip needs an API key in `KEY` and writes; it is skipped without one. Never run it against the live dataset.

Where the results are kept:

| Where | What |
|---|---|
| `conformance-results` branch of `openric/spec` (`latest.json`, `history/<date>.json`) | The scheduled read-only run of the GitHub workflow `conformance.yml`, one file a day |
| The workflow run's `conformance-run` artifact | The same run with each profile's text log, for 30 days |
| `docs/status/` in this repository | A dated note for each run made by hand, with the spec version, the counts and what failed |

The service's description (`GET /api/ric/v1/`) declares in `openric_conformance.spec_version` the specification version it was last verified against. It is set by hand in `packages/ahg-ric/routes/api.php` and raised only after a probe run against the newer version passes.

Raise it only in the release that records the verification, and push the two together. `SpecVersionPinTest` compares the declared version with the newest "verified against spec vX.Y.Z" entry in `CHANGELOG.md`, so a raise pushed ahead of its release commit turns CI red: that is what failed runs 50331575481 and 50347437846 on 18 December 2026. `bin/release` refuses a release whose declared version has no matching verified entry, either in the changelog already or in the release's own description (for example `./bin/release patch "Conformance: verified against spec v0.64.0 ..."`).
