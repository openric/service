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

## Size and order

Steps 1 and 2 are one OpenRiC release, built and checked end to end before it goes live (about two to three days of work). Step 3 is the Heratio session's, after step 1. The freeze: this is architecture, so it runs only on your word, as the audit follow-up did.
