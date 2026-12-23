# The live service on 21 December 2026

Read between 15:14 and 15:17 SAST, from the outside, with read-only requests. Everything asked for below was found in order; no issue is needed.

| What | Found |
|---|---|
| Version | `/api/ric/v1/health` answers `ok`, version 0.19.4, the newest tag. The graph store answered in 49 ms. |
| Scheduled jobs | Webhook retry, daily digest and graph rebuild all ran today; none is stale. |
| Conformance probe | `conformance/probe.sh` of openric/spec at specification v0.63.0, profiles core-discovery, authority-context, digital-object-linkage, provenance-event and export-only: 62 passed, 0 failed, 4 skipped. |
| Certificate | ric.openric.org, issued by Let's Encrypt, valid 7 December 2026 to 7 March 2027. |
| Old address | `ric.theahg.co.za/api/ric/v1/records` answers 301 to the same path on ric.openric.org. |
| Identifiers | `https://w3id.org/openric/` answers 302 to https://openric.org/. |
| Closed paths | `/admin`, `/admin/ric`, `/api/v1/informationobjects` and `/api/v2/privacy` answer 404. |

: The live service, 21 December 2026

The four skipped checks are three SHACL or RDF comparisons (the entities, a `rico_ld` document, and one triple set in the three export formats) and the activity reached from a record. Skipped is not passed: they were not tested in this run.

## The scheduled checks

"Live service freshness" passed on every run listed from the evening of 18 December to 21 December: 50388981489 (18 December), 50477641550 and 50534788466 (19 December), 50615118559 and 50676648728 (20 December) and 50805189815 (21 December). The weekly dependency audit passed today (50797568280).

## The two red runs of 18 December

Runs 50331575481 and 50347437846 failed the same single test, `SpecVersionPinTest`: the version the service declared was ahead of the newest "verified against spec" entry in the changelog. The version raise had been pushed before the release commit that records the verification. The working rule since then: push a raise of the declared version only together with its release commit.

## Corrected with this finding

`docs/deployment/production-setup.md` said nginx closes the admin pages and the AtoM-compatible API on ric.theahg.co.za. That host only redirects since 17 December; the two sentences now name ric.openric.org.

## Addendum, 23 December 2026: live serves v0.19.5

Read from outside at 07:40 SAST on 23 December 2026: `GET https://ric.openric.org/api/ric/v1/health` answers `"status":"ok"`, `"version":"0.19.5"`, store ok, and all three scheduled commands fresh (`openric:rebuild-graph` 01:00 UTC, `openric:daily-digest` 04:30 UTC, `ahg:webhook-retry` 06:45 UTC). So the security fix of v0.19.5 (graph labels as plain text) is live. `version.json` in the repository says 0.19.5.

The evidence since this finding:

| Run | What | Result |
|---|---|---|
| 50840778403 | SPARQL smoke tests on the v0.19.5 commit 3138adc | passed |
| 51059440933 | Live service freshness, 22 December 12:38 UTC | passed |
| 51180883534 | Live service freshness, 22 December 22:00 UTC | passed |
| 51249375239 | SPARQL smoke tests on b7a1c64, 23 December 04:42 UTC | passed |

: Evidence for v0.19.5 on live, 23 December 2026

Until today the freshness check did not read the served version, so a release that never reached live would have passed it. From this commit, the scheduled run passes `EXPECT_VERSION` from `version.json`, and `bin/check-freshness` fails when `/health` reports another version. Its offline test covers both outcomes.
