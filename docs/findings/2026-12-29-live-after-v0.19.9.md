# What live serves after v0.19.9 (29 December 2026)

Read on 29 December 2026, about 07:00 SAST, from https://ric.openric.org, with no writes. It follows the finding of 26 December (`2026-12-26-live-after-v0.19.7.md`) and covers v0.19.8 (league/commonmark 2.12.0, nesbot/carbon 3.17.0) and v0.19.9 (egulias/email-validator 4.0.7), both security releases.

## Readings

| Check | Result |
| --- | --- |
| `/health` version | 0.19.9, the newest tag |
| Declared specification | v0.64.0 |
| `/health` | `ok`; webhook retry 04:59 UTC, daily digest 04:30 UTC and graph rebuild 01:00 UTC on 29 December, all `stale: false` |
| SPARQL graph | 36,984 triples, built 19 December, checked 01:00 UTC on 29 December, `stale: false` |
| `GET /api/ric/v1/agents?limit=1` (reads the database) | 200 |
| First built asset in `/build/manifest.json` (`assets/app-BEBBn503.css`) | 200 |
| `bin/check-freshness` with `EXPECT_VERSION=0.19.9` | current |

: Live service readings, 29 December 2026

The database route and the built asset are the two requests added to the freshness check on 28 December (a2fac2e) after the 600-mode files of 23 December. Both pass. The scheduled freshness run at 01:07 UTC on 29 December was green.

## Notes

- v0.19.9's `composer install` stopped at `package:discover`, because `bootstrap/cache` gave the deploying account no write access (its ACL gave the owning group read only). The packages were installed and nothing changed for readers. Dr Johan Pieterse added the account to the ACL the same morning, and the install then finished.
- The scheduled freshness run already compares the version: it passes `EXPECT_VERSION` from `version.json` on `main`, which each release sets. No version-comparison gap remains.
