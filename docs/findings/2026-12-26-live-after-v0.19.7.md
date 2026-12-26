# What live serves after v0.19.7 (26 December 2026)

Read on 26 December 2026, about 11:30 SAST, from https://ric.openric.org, with no writes. This closes the open item from the 23 December finding (`2026-12-23-spec-v0.64.0.md`): the version live serves after the v0.19.7 release and its outage fix.

## Readings

| Check | Result |
| --- | --- |
| `GET /api/ric/v1/` version | 0.19.7, the newest tag |
| Declared specification | v0.64.0, which is also the latest (`latest_spec_version` 0.64.0) |
| Profiles | Core Discovery 0.7.2, Authority Context 0.5.1, Graph Traversal 0.7.1, Digital Object Linkage 0.9.0, Round-Trip Editing 0.7.0, Export-Only 0.10.0, Provenance Event 0.10.1, all full; SPARQL Access 0.1.0 (draft) full |
| `/health` | `ok`; the three scheduled commands (webhook retry 09:31 UTC, daily digest 04:30 UTC, graph rebuild 01:00 UTC on 26 December) all `stale: false` |
| SPARQL graph | dataset `openric`, 36,984 triples, built 19 December 01:00 UTC, checked 26 December 01:00 UTC, `stale: false` |
| `bin/check-freshness` with `EXPECT_VERSION=0.19.7` | passes |
| `DELETE /api/ric/v1/places/1` without a key | 401 |
| `X-Frame-Options` on the API | present |
| `http://ric.openric.org/` | 301 to HTTPS |
| `https://ric.theahg.co.za/api/ric/v1/` | 301 to `https://ric.openric.org/api/ric/v1/` |

## Verdict

Live serves v0.19.7, declares spec v0.64.0 and Digital Object Linkage 0.9.0, and its scheduled work is current. Nothing is outstanding from the 23 December outage. The graph's `built_at` stays at 19 December because the nightly rebuild stops when the catalogue export has the same checksum as the last build (`packages/ahg-ric/src/Console/Commands/RebuildGraph.php` line 179); `checked_at` shows it ran.

The operator checklist (`docs/deployment/production-setup.md`) now runs these checks against ric.openric.org instead of the old host (#41).
