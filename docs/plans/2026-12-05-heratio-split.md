# Plan: the full split of the OpenRiC reference service from Heratio

Dr Johan Pieterse, 5 December 2026: "there should be 0 dependency between Heratio and openric.org." This plan says what ties them together today and how each tie is cut. Nothing in it is built yet.

## What ties them today

| Tie | Direction | What happens when Heratio changes |
| --- | --- | --- |
| The service runs on Heratio's MySQL database (`DB_DATABASE=heratio`) | OpenRiC reads Heratio | Heratio data, schema or downtime changes what ric.theahg.co.za serves, and what the probe publishes (the three failures of 4-5 December came from Heratio rows) |
| The service reads 119 tables: 91 AtoM/Heratio-shaped (`information_object`, `actor`, `event`, `term`, `slug`, `relation`, `ric_*` and their `_i18n`) and 28 operational | OpenRiC reads Heratio | As above |
| The service's own tables live in Heratio's database: `openric_usage`, `openric_question`, `openric_key_request`, `openric_open_write`, `openric_audit_log` | OpenRiC writes into Heratio | A Heratio backup, restore or clean-up takes OpenRiC's counts, questions and keys with it |
| Shared operational tables: `ahg_api_key`, `ahg_settings`, `ahg_webhook*`, `ahg_dropdown*`, `ahg_api_log`, `ahg_api_rate_limit`, `integrity_*`, `ric_sync_*`, `ric_orphan_tracking` | Both | An API key or setting changed for one changes the other |
| Heratio mints its RiC identifiers under the service's domain (`config/ric.php`: `RIC_BASE_URI` defaults to `https://ric.theahg.co.za/ric`) | Heratio relies on OpenRiC | Heratio's identifiers stop resolving to Heratio if the service changes |
| Heratio links to `https://ric.theahg.co.za/explorer` (`_external-links.blade.php`) and its RiC panel notes the cross-origin case | Heratio relies on OpenRiC | A dead link in Heratio if the explorer moves |
| openric.org: 74 pages and scripts call or link to ric.theahg.co.za (examples, demo, probe results, page counter, Ask a question, help) | openric.org relies on the service | None once the service no longer relies on Heratio |

openric.org itself (GitHub Pages) holds no Heratio code or data. The ties are the service's database, and Heratio's use of the service's domain.

## The plan

### Step 1: the service gets its own database (OpenRiC)

1. Audit the 28 operational tables against the service's routes: keep what the service uses (API keys, settings, rate limits, webhooks, its own `openric_*` tables); remove the code paths it carries from Heratio but never serves (`integrity_*`, `ric_sync_*`, `ric_orphan_tracking`, `ahg_ai_job`, `ahg_doi`, `ahg_tts_settings`, `ahg_condition_photo`, `library_item` and the like are expected to be dead weight).
2. Write the schema of the tables that remain as the service's own migrations, so `php artisan migrate` builds a complete empty database. Today there are 5 migrations and the rest of the schema is Heratio's.
3. Create `openric_reference` (MySQL, its own user with rights only on it).
4. Load the data once (see decision 1): the published entities the service serves today (592 records, 521 agents, 247 activities, 195 places, 1,284 instantiations, 15 repositories, 4 functions, 3 rules), with the 92 undated "Pieterse AI" Creation activities and the undated Accumulations fixed or left out, so the probe passes 80 of 80.
5. Move the `openric_*` rows (counts, questions, key requests, open writes, audit log) into the new database with their history. Issue the service its own API keys; Heratio's keys stop working on it.
6. Point `.env` at `openric_reference`, run the probe and the service's tests, compare every list total and a sample of entity pages before and after.
7. Remove the service's database user's rights on `heratio`, so nothing can read it again by accident.

### Step 2: the dataset becomes the service's own, versioned (OpenRiC)

1. The loaded data becomes a seed in the service repository (SQL or JSON fixtures), so anyone can rebuild ric.theahg.co.za from the repository alone, and the spec's fixtures and the live examples come from one source.
2. Changes to the reference data go through a commit like code, so a probe result can only change when OpenRiC changes it.

### Step 3: Heratio stops using the service's domain (handover to the Heratio session)

1. Heratio mints its RiC identifiers under its own domain, with redirects from the old `ric.theahg.co.za/ric/...` identifiers for the records already published, so links outside do not break.
2. Heratio's explorer link either points at Heratio's own explorer or is removed.
3. OpenRiC does none of this; it hands the list to the Heratio session and keeps the redirects answering until Heratio confirms.

### Step 4: optional, later

- The service's address: ric.theahg.co.za is an AHG domain, and OpenRiC belongs to Plain Sailing. A move to an openric.org address (for example `api.openric.org`), with ric.theahg.co.za redirecting, would finish the separation by name too (decision 3).
- In the longer run, the service and the Workspace could converge, so there is one RiC-native code base instead of the AtoM-shaped schema the service inherited. Not part of this split.

## Decisions for Dr Pieterse

Answered 5 December 2026: 1, A (copy once from Heratio); 3, the address moves to openric.org (`ric.openric.org` proposed, ric.theahg.co.za redirecting); 4, a separate server. 2 is open (yes, but with or without client material to be confirmed).

1. **Where the data comes from.** (A) One copy of the published subset from Heratio, cleaned, then never read again. Quickest, and the live examples keep working. (B) Build the sample from the spec's 39 fixtures plus curated demonstration data. Cleanest, but every example link on openric.org must be checked and many rewritten. Recommended: A.
2. **May the sample be published in the repository (step 2)?** Some entities came from client and partner collections (the Egyptian Boat, for example). If any may not be republished, they are replaced by demonstration data before the seed is committed.
3. **The address:** keep ric.theahg.co.za, or move to an openric.org address.
4. **The database server:** a separate database on the same MySQL server is enough for zero data dependency; a separate server is not needed unless you want the service to survive the host going down.

## Progress

**5 December 2026: the copy is built and tested.** `php artisan openric:split-export FILE` (app/Console/Commands/SplitExport.php) reads Heratio once and writes one SQL file: the schema of the 118 tables the service uses, then the rows it serves. Left behind: 521 objects a visitor cannot see today (unpublished descriptions and what hangs off them), and every row of the user, donor, rights-holder, access-control, log, key, settings, integrity and sync tables. The names the service already serves as agents come along, so what it serves does not change.

Tested in a throwaway MySQL 8.0 container with the service pointed at it:
- every list total equals live: 592 records, 521 agents, 247 activities, 195 places, 3 rules, 1,284 instantiations, 4 functions, 15 repositories;
- 37 entities compared field by field: 32 identical; 5 differ only in sending no field where live sends an empty list (the hidden entries were not copied);
- the probe: 76 pass, the same 3 failures as live (Heratio's undated activities, which become OpenRiC's to fix after the cut-over), and one more advisory skip because the test address is not in the live SPARQL store.

Found on the way:
- The copied data holds no ric.theahg.co.za address: every identifier comes from APP_URL, so the move to ric.openric.org is one setting plus a permanent redirect.
- The SPARQL store is the service's own: `openric:rebuild-graph` fills the `openric` Fuseki dataset from its own data. The new server needs its own Fuseki; nothing comes from Heratio.
- `static_page_i18n` carries Heratio's own pages (27 mentions of heratio.org); to be replaced or emptied after the cut-over. Three descriptions point at a Heratio vocabulary address for an ICIP restriction; left as data.

Still to do, in order:
1. Dr Pieterse: the separate server (address and access), DNS for ric.openric.org, and decision 2 (with or without client material).
2. On the new server: the service, MySQL with its own database and user, Fuseki, TLS. Load a fresh export, run `openric:rebuild-graph`, run the probe and the comparison against it.
3. Cut-over: a fresh export, load, switch DNS; ric.theahg.co.za answers with a permanent redirect to ric.openric.org; openric.org's 74 pages move to the new address in one commit.
4. Handover to the Heratio session: its RiC identifiers and explorer link (step 3 above).
5. After the cut-over: OpenRiC fixes its own undated activities so the probe passes all checks, and replaces Heratio's static pages.

## 16 December 2026: the plan for 100% off Heratio

Dr Johan Pieterse, 16 December 2026: after the demo data was filled in, "plan to split 100% off Heratio". The steps above still stand. What has changed since 5 December, and the ties the first list missed:

**Done since 5 December.** ric.openric.org has DNS, a certificate and its own nginx site (stage 1 of the move, a 302 to ric.theahg.co.za for now). The graph store is host-only. The service is on Laravel 13 with no Heratio package: `composer.json` loads only `./packages/*`, so the code is reused, not depended on.

**The demo data is made up where it was missing.** On 16 December, 22 actors got a type, two got names, 39 activities got a 1950 demo date and 171 productions name a new agent, "OpenRiC Demo Creator" (919430). It sits in Heratio's database for now and comes across with the export. Backup and undo: `storage/app/demo-fill-20261216/`. That also makes decision 1 simpler: the export carries demo data that passes the spec's shapes.

**Ties the first list missed:**

| Tie | Direction | Cut by |
| --- | --- | --- |
| Heratio calls the service's API (`RIC_API_URL=https://ric.theahg.co.za/api/ric/v1` in Heratio's `.env`) | Heratio relies on OpenRiC | Handover: Heratio serves its RiC from its own code, or stops calling. The service keeps answering until Heratio confirms |
| The `ric` dataset in the service's Fuseki container is Heratio's and is used by Heratio every day | Heratio relies on OpenRiC | Handover: Heratio runs its own store; the `ric` dataset leaves the service's container after Heratio confirms |
| The nightly graph copy goes to `/mnt/nas/heratio/backups/openric-service` | OpenRiC writes into Heratio's share | An OpenRiC folder on the NAS (or the new server's own backups); one cron line |
| `.env` still has `OPENRIC_FRONTEND_URL=https://heratio.theahg.co.za` and the comment "Shares Heratio's MySQL" | Leftover | Remove at the cut-over; the routes no longer read it |
| One host: MySQL server, php-fpm, nginx and the Workspace demo reset timed after Heratio's | Shared machine | The separate server (decision 4) |

**Answered 16 December 2026:** decision 2, the sample is published in the repository with the client material; decision 4 changes to the same server for now (a separate database and user on this host's MySQL 8.0), a separate server later.

**Found 16 December (from the Heratio session):** the shared graph store holds more Heratio data than the `ric` dataset. `openric-model`, which the service reads for the RiC-O ontology, also holds Heratio production's RiC records (2,919 `urn:ahg:ric:*` subjects) and graphs from heratio.org. `ric` holds 905 PSIS records, vocabularies and inference graphs. Heratio reads from `openric-model` but writes to `ric`. So the cut is: the service keeps only the ontology in a dataset of its own; Heratio and PSIS get their own store with their records. No dataset is dropped or emptied until Heratio's own store has its copy and the Heratio session confirms.

**Heratio's side, 16 December:** Heratio dev and production no longer set `RIC_API_URL` or `RIC_SERVICE_API_KEY`. No Heratio page was reading the service; the only tie was Heratio's DCAT description, which now advertises Heratio's own endpoints. The service's database has no API keys at all (the export left them behind), so Heratio's key, and any other key issued before the switch, no longer works. Nobody had requested a key and the logs show no refused calls; a new write key is minted with `php artisan ric:mint-service-key` when one is needed. Heratio's own store and its identifier base are still open on Heratio's side.

**16 December, later:** Heratio has its own triple store (container `fuseki-heratio` on 127.0.0.1:3031), and from Heratio v1.172.52 nothing in Heratio reads or writes the service's store on 3030. Heratio copied its graphs read-only and left the rest. Still in the service's container: `/ric` (905 PSIS records, vocabularies) and the `urn:atom:auth-res` graphs in `/openric-model`, which belong with PSIS and OpenRiC. Both datasets stay untouched for about a week, to 23 December, as Heratio's fallback. After that the service moves its ontology to a dataset of its own, and the PSIS graphs go to PSIS. SASA's `.env` still names `localhost:3030/ric`, which nothing uses any more.

**16 December, NAS:** the nightly graph copy stays where it is, in its own folder `backups/openric-service` on the NAS share already mounted at `/mnt/nas/heratio` (Dr Johan Pieterse: the daily backup to the NAS already exists). No second share while the service is on the same server; the empty dataset `tank/openric` is there for the move to a server of its own.

**The order, to 100%:**

1. Dr Pieterse: decision 2 (may the sample be published, with or without client material such as the Egyptian Boat), and the separate server's address and access.
2. OpenRiC, on the new server: MySQL with `openric_reference` and its own user, Fuseki with only the `openric` and `openric-model` datasets, the service, TLS for ric.openric.org. Load a fresh `openric:split-export`, run `openric:rebuild-graph`, the probe, the test suite and the list comparison.
3. OpenRiC: if decision 2 says no client material, replace those entities with demo data before the seed is committed (step 2 above).
4. Cut-over, one release: DNS for ric.openric.org to the new server, the identifier base moves to ric.openric.org, ric.theahg.co.za answers with a permanent redirect, openric.org's pages move to the new address in one commit, the NAS copy moves to an OpenRiC folder.
5. Handover to the Heratio session, sent at the start so it can run in parallel: its identifiers under its own domain, its explorer link, its calls to `RIC_API_URL`, and its own home for the `ric` dataset.
6. When Heratio confirms each item: remove the service's rights on `heratio`, remove the `ric` dataset from the old container, retire the old service install on this host. Then the test of 100%: stop Heratio's database and Fuseki dataset on a copy and run the probe against the new server; it must give the same result.

Until step 4, nothing new may read the `heratio` database (as before). Steps 2-4 are architecture, so they run on Dr Pieterse's word under the freeze.

**16 December 2026: the database exists.** `openric_reference` is on this host's MySQL, with its own user whose rights cover that database only (it is refused Heratio's tables). Loaded from a fresh `openric:split-export`; Laravel's own tables (cache, sessions, jobs, users) built with the service's own migrations, which the export had left out. The service, run locally against it:
- every list total equals live: 592 records, 526 agents, 247 activities, 195 places, 3 rules, 1,284 instantiations, 4 functions, 16 repositories;
- 8 entities compared field by field, today's demo values included: 7 identical, 1 differs only in sending no result list where live sends an empty one (the draft result was not copied);
- the probe: §6.4 (every activity has a date) now passes with the demo dates; §6.2 and §6.3 still fail on activities whose only results are drafts, left alone on purpose; the other failures come from the local address.

**16 December 2026, 08:52 UTC: the live service is on `openric_reference`.** A fresh export was loaded, then `.env` was switched (backup `.env.bak-heratio-20261216`). A first attempt failed for a few minutes because an unquoted `#` in the new password ended the value in `.env`; quoting it fixed that. After the switch: health ok, all eight list totals as before, sample entities, SPARQL and the explorer answer, and the cache writes to the new database. The service no longer reads Heratio's database.

Still to do: the move to ric.openric.org; Heratio's four handover items; removing the `ric` dataset from our store when Heratio has its own.

## Size and order

Steps 1 and 2 are one OpenRiC release, built and checked end to end before it goes live (about two to three days of work). Step 3 is the Heratio session's, after step 1. The freeze: this is architecture, so it runs only on your word, as the audit follow-up did.
