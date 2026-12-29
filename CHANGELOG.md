# Changelog

## v0.19.9 — 2026-12-29

- Security: egulias/email-validator 4.0.7
## v0.19.8 — 2026-12-28

- Security: league/commonmark 2.12.0 and nesbot/carbon 3.17.0
## v0.19.7 — 2026-12-23

- Conformance: verified against spec v0.64.0 (read-only probe, 23 December 2026: 80 passed, 0 failed, 2 skipped); declares Digital Object Linkage 0.9.0
## v0.19.6 — 2026-12-23

- Security: league/commonmark 2.11.1 (GHSA-3jp3-hwvj-8g9p)
## v0.19.5 — 2026-12-21

- Security: graph labels show as plain text
## v0.19.4 — 2026-12-18

- Conformance: verified against spec v0.63.0 (the read-only probe of 18 December passed every declared profile), so the service declares it
## v0.19.3 — 2026-12-18

- Conformance: the forms removed in spec v0.63.0 are no longer sent (rico:conditionsOfAccess on a repository, Mandate nodes on rico:authorizingMandate)
## v0.19.2 — 2026-12-18

- Conformance: verified against spec v0.62.0 (the read-only probe of 18 December passed every declared profile), so the service declares it
## v0.19.1 — 2026-12-18

- Graph root and nodes carry their API @id under the w3id.org base (invariant 7)
## v0.19.0 — 2026-12-18

- A record's parent edge is rico:isOrWasIncludedIn; the service's shapes take spec v0.62.0
- Closes #79
- Closes #78
## v0.18.31 — 2026-12-17

- Moved to ric.openric.org: identifiers minted under https://w3id.org/openric (RIC_BASE_URI), the old address redirecting permanently, the graph rebuilt with the new identifiers
## v0.18.30 — 2026-12-17

- Security and conformance: guzzle for the advisory of 17 December 2026; the service declares the profile versions it passes and Provenance & Event
## v0.18.29 — 2026-12-16

- Security: Symfony components updated for the advisories of 16 December 2026 (http-foundation, http-kernel, routing, mime, mailer, error-handler); composer audit clean
## v0.18.28 — 2026-12-16

- Conformance: entity paths send Vary: Accept with their content-negotiated 303, as the Viewing API requires
## v0.18.27 — 2026-12-16

- Defect: creator and participant references carry the agent's class (Person, CorporateBody, Family) and its own @id, so the published graph has no Violations against the spec's shapes
## v0.18.26 — 2026-12-16

- Defect: titles on digital file instantiations and access restriction rules, so the published graph meets the spec's InstantiationShape and RuleShape; the service's own unit tests run in CI
- Closes #26
## v0.18.25 — 2026-12-16

- Hardening: Laravel 13.47.0 (from 12.77.0), before Laravel 12's security support ends on 24 February 2027
- Closes #22
## v0.18.24 — 2026-12-15

- Conformance: verified against spec v0.61.13 (the read-only probe of 15 December passed every declared profile), so the service declares it
## v0.18.23 — 2026-12-15

- Security: Laravel 12.77.0 and Guzzle 7.18.0 for the advisories of 9 December; hardening: health reports the service degraded when the triple store does not answer within 3 seconds, and the service and the Workspace get PHP pools of their own (deploy/apply-openric-pools.sh); defect: failed webhook deliveries are retried; Fuseki 6.3.0; the 88 empty ahg:* commands removed
## v0.18.22 — 2026-12-07

- Security (audit 5 Dec): upload type allowlist, no internal error text to callers, open write fails closed; provenance headers
## v0.18.21 — 2026-12-04

- Daily report: the three most viewed pages and the day against the 7 days before; page views count human visits only
## v0.18.20 — 2026-12-02

- Security: SparqlQueryService no longer starts an open search server on port 5001; it queries Fuseki over HTTP with a 30 second timeout, the Flask script is removed, search terms are escaped and entity IRIs checked before they go into a query
## v0.18.19 — 2026-12-01

- Conformance: verified against spec v0.61.12 (the read-only probe of 1 December passed every declared profile), so the service declares it
## v0.18.18 — 2026-12-01

- Conformance: verified against spec v0.61.11 (the read-only probe of 30 November passed every declared profile), so the service declares it; defect: a withdrawn record answers 410 from the moment it is withdrawn, not from the next rebuild
## v0.18.17 — 2026-11-30

- Security fix: the graph rebuild compares the live graph with the last build on every run and puts it right with an alert, alerts when a published entity is missing, and never holds back a withdrawal; the Wikidata lookup sends a generic client name
## v0.18.16 — 2026-11-29

- Alignment: each record names the record set it sits in (rico:isOrWasIncludedIn and rico:isDirectlyIncludedIn), so the public SPARQL graph holds the hierarchy; a record published and then withdrawn answers 410 with a stub naming no content, a never-published draft still 404
## v0.18.15 — 2026-11-29

- Security: a large withdrawal leaves the public SPARQL graph; the rebuild accepts a shrink when every entity that dropped out answers 404, still refuses a collapse with entities still answering, and clears the graph when everything is withdrawn
## v0.18.14 — 2026-11-27

- Defect: /health listed no scheduled commands on live, because a web request never loads routes/console.php; the ledger now loads the schedule
## v0.18.13 — 2026-11-27

- Conformance: verified against spec v0.61.6 (the throttled probe of 27 November passed every declared profile), so the service declares it; hardening: /health lists each scheduled command's last success, stale after 30 hours or if it never has
## v0.18.12 — 2026-11-27

- Correction: the RiC-CM reference browser presents 1.0.1 as the latest version, notes RiC-R079 has author's wider domain and its inverse's range against RiC-O 1.1, and keeps 1.0 addresses working
## v0.18.11 — 2026-11-27

- Defect: the scheduler's cron line logs to storage/logs, which www-data may write, so the 03:00 graph rebuild and the daily digest run again; the service description's sparql_graph says when the public graph was built and last checked and whether it is stale
## v0.18.10 — 2026-11-27

- Hardening: the AI wizard masks email addresses and long digit runs before the gateway call, and a daily cap for the server (OPENRIC_AI_DAILY_CAP, default 200) answers 429 once reached
## v0.18.9 — 2026-11-26

- Security: SPARQL refuses SERVICE clauses, so the store never fetches an address a caller names, and checks updates and SERVICE on the query's syntax alone; a backend failure's message is not passed on; the AtoM-compatible /api/v1 and /api routes and the /api/v2 privacy, breach and audit reads need the admin scope
## v0.18.8 — 2026-11-26

- Canonical identifiers resolve for browsers: /id/{kind}/{id} sends a browser to the Graph Explorer record page, as the short entity paths do, instead of admin pages and bare slugs that answer 404; an unpublished record answers 404 rather than a redirect naming its slug
## v0.18.7 — 2026-11-25

- Security: the /admin/ric pages need a signed-in session or an API key with the admin scope; self-service keys never hold it; operator help on minting an admin key
## v0.18.6 — 2026-11-25

- Security: the graph viewer's /ric-api routes and the /ricExplorer aliases apply the published-only rule, as /api/ric/v1 does; a request naming an unpublished record by route id, id, node or uri answers 404, and answers are scrubbed
## v0.18.5 — 2026-11-25

- A record set's export, in JSON-LD, Turtle and RDF/XML, carries the security classification, access restrictions and personal-data flag of the record set and of each descendant, as /records/{slug} already did; the security-classification query is guarded for instances without its tables
## v0.18.4 — 2026-11-25

- Conformance: the service description declares spec v0.61.2, with Core Discovery 0.7.1, Authority & Context 0.5.0, Graph Traversal 0.7.1, Digital Object Linkage 0.8.0 and Export-Only 0.10.0, verified against spec v0.61.2 by the read-only probe of 25 November 2026 (docs/status/2026-11-25-status.md); a test ties the declaration to this changelog
## v0.18.3 — 2026-11-25

- Turtle and RDF/XML exports hold the same triples as the JSON-LD, nested instantiations and extents included, and a record set's export holds its descendants; AtoM's root repository, which has no name, is no longer listed and answers 404
- Closes #19
- Closes #20
## v0.18.2 — 2026-11-23

- A record's security classification is kept when it also has access restrictions, which replaced it in the output
## v0.18.1 — 2026-11-23

- RiC-O conformance: a repository's access conditions go out as a rico:Rule and an agent's Mandate entity by rico:authorizedBy, as spec v0.61.0 corrects; the old forms kept for one further minor release
- The old forms (`rico:conditionsOfAccess` on a repository, a Mandate node on `rico:authorizingMandate`) are sent until spec v0.62.0 and removed with spec v0.63.0, after the feature freeze: `docs/plans/2026-11-24-remove-deprecated-forms.md` (note added 25 November 2026)
## v0.18.0 — 2026-11-22

- Profile negotiation (OpenRiC or plain RiC-O 1.1) and the language-use-type terms
- Closes #8
- Closes #13
## v0.17.27 — 2026-10-26

- Records answer the hierarchy from the description tree (parent, children and siblings from information_object.parent_id, visible descriptions only), carry their dates of creation and accumulation from the production and accumulation activities they result from, and autocomplete accepts the documented type names (types=record, agent, any case, singular or plural); AtoM's root description is no longer listed as a record, and OAI-PMH sets are the top-level descriptions under it
## v0.17.26 — 2026-10-26

- The public read API shows published descriptions only: a draft, or a description with no publication status, is left out of every list, search and harvest, answers 404 exactly as a missing one does, and nested references to it are removed from every response and from the nightly SPARQL graph; descriptions created through the write API get a publication status, draft unless publication_status is published
## v0.17.25 — 2026-10-19

- The wizard suggestion endpoint answers a gateway timeout, which almost always means the model is loading after a quiet period, with 503 model_warming, a Retry-After header and a plain message, instead of a generic unavailable error, so the modelling wizard can retry once by itself
## v0.17.24 — 2026-10-19

- Graph nodes for AtoM workflow objects (accessions, feedback, rights and publication requests) are left out, because they have no RiC-O or OpenRiC class and were sent as rico:QubitAccession and similar (Graph Primitives invariant 5); labels for activities and instantiations found through SPARQL are looked up in the display language again instead of an undefined one
## v0.17.23 — 2026-10-19

- Graph nodes use only RiC-O 1.1 classes: finding aids and authority records are rico:Record with their documentary form type, production and accumulation activities are rico:Activity with an activity-type concept, and the finding-aid edge carries its rico:describesOrDescribed predicate; the latest specification version is cached for an hour instead of a day; the developer widget, its default and the seed-demo hint use the API record identifiers instead of the retired /entity/ and /default/ forms
## v0.17.22 — 2026-10-19

- Graph nodes for records, agents, repositories, places, activities, rules, instantiations and functions are named by the @id the API gives them, so a node can be followed to its description and matches the SPARQL graph (Graph Traversal 0.6.0, specification 0.51.0); record identifiers send a browser to the OpenRiC Graph Explorer record page and every other client to the API record, with 303 See Other, instead of redirecting to Heratio
## v0.17.21 — 2026-10-19

- The service's own OpenAPI document is OpenAPI 3.1.0, matching the specification's contract: nullable fields use JSON Schema null types, the optional-key security entry is a valid empty object, info.version reports the service release instead of 1.0.0, and the unused static openapi.json that described RiC as ISO 23278 is removed
## v0.17.20 — 2026-10-19

- New command openric:rebuild-graph rebuilds the public SPARQL graph from the API serializer under the API identifiers, checked before it replaces the old graph; records state their languages from AtoM's language properties as ISO codes; functions and contact points are typed openricx:Function and openricx:ContactPoint, the classes the specification defines, instead of two classes RiC-O 1.1 does not have
## v0.17.19 — 2026-10-19

- Place-to-place relations leave the service as rico:isOrWasContainedBy and rico:containsOrContained, and an instantiation's production technique as rico:productionTechnique, the RiC-O 1.1 terms that replace openricx terms deprecated in extension ontology 1.2.0; the service verifies against specification 0.50.1
## v0.17.18 — 2026-10-19

- Agents send free-text dates of existence on rico:date, functions their dates on rico:date, record dates as openricx:DateRange objects with a date-type concept, and record sets their languages on rico:hasOrHadAllMembersWithLanguage or rico:hasOrHadSomeMembersWithLanguage, so no literal reaches a RiC-O object property; the service declares Core Discovery 0.6.0 and verifies against specification 0.50.0
## v0.17.17 — 2026-10-19

- Records no longer send openricx:description, the alias deprecated in v0.46.0; scope and content arrives as rico:scopeAndContent only, and the service declares Core Discovery 0.5.0 and verifies against specification 0.49.0
## v0.17.16 — 2026-10-19

- The service description reports that the service verifies against specification 0.48.0, the S-GATE baseline: every Core Discovery response validates against the 0.48.0 JSON Schemas, and the conformance probe, unchanged in 0.48.0, passed every declared profile on 18 October
## v0.17.15 — 2026-10-16

- Records, functions, repositories and agents in events are read in their own source culture, so the Egyptian Boat is "Egyptian Boat" again and lists no longer repeat an entity once per translation; every error on the OpenRiC API is an RFC 7807 problem document, including an unknown endpoint, request validation and a malformed SPARQL query
## v0.17.14 — 2026-10-16

- Relation predicates leave the service as RiC-O 1.1 names: the 25 pre-1.1 names in the relation-type table shared with Heratio (rico:hasInstantiation, rico:heldBy and others) are mapped to their RiC-O 1.1 properties in the relation list, single relations, relations-for and graph edges, and new relations store the 1.1 name, without changing the shared data; the copied packages declare AGPL-3.0-or-later
## v0.17.13 — 2026-10-15

- Graph nodes carry CURIE types such as rico:RecordSet, as the Viewing API requires; refusals on the OpenRiC API (missing, invalid or expired key, missing scope) are RFC 7807 problem documents, while the legacy V1 and V2 APIs keep their shape; X-Content-Type-Options and Referrer-Policy are sent once; /health reports the release version; the relation example in the OpenAPI description is a relation type code
## v0.17.12 — 2026-10-15

- The service description reports that the service verifies against specification 0.46.0: the probe has not changed since 0.45.0, which the service passed 78 of 78, and 0.46.0 only adds the record terms the service has sent since v0.17.11
## v0.17.11 — 2026-10-15

- Records, agents and repositories can be read by numeric id as well as by slug, as Core Discovery requires; records send rico:scopeAndContent alongside the deprecated openricx:description (mapping O-8)
## v0.17.10 — 2026-10-15

- Round-trip editing for every entity type: rules, activities and instantiations refuse a body without its required field with 422; updates and deletes of agents, records, repositories and functions, and every relation write, are recorded in the revision history; relations can be read back at GET /relations/{id} and their create response links there; repositories show their history; places, rules, activities and instantiations lists carry next and prev links
## v0.17.9 — 2026-10-15

- Publication status rows get their own object id, as Heratio requires: description create (V1 and V2) and CSV import no longer fail on the shared database; Heratio's StatusRow copied in, with a test that no code inserts status rows any other way
## v0.17.8 — 2026-10-15

- Service description declares Core Discovery 0.4.0 and reports verification against spec v0.44.0
## v0.17.7 — 2026-10-15

- API docs page keeps the API key for the browser session only and loads Swagger UI pinned to 5.29.1 with integrity hashes
## v0.17.6 — 2026-10-15

- Records, agents, functions and repositories lists carry the Core Discovery 0.4.0 envelope: openric:total, page, limit and items as integers with next and prev links, keeping the ric: aliases; functions and repositories report a total
## v0.17.5 — 2026-10-15

- List and vocabulary responses that used the RiC-O ontology URL as @context now bind their prefixes inline, with ric: as an alias of the openric: namespace so existing keys keep working; the agent list limit is an integer
## v0.17.4 — 2026-10-15

- Activity list stubs are rico:Activity with rico:hasActivityType, as on the detail endpoint; place, rule, activity and instantiation lists bind the openricx: prefix their type uses
## v0.17.3 — 2026-10-15

- Round-trip editing: a place with no name is refused with 422, create envelopes link to a show route that resolves, and activities are recorded with the right type in the audit log
## v0.17.2 — 2026-10-14

- Security: delete scope enforced per route instead of in middleware, so users can revoke their own keys again; legacy write routes now require a key
## v0.17.1 — 2026-10-14

- Security: DELETE needs the delete scope; cross-origin writes limited to allow-listed origins; key revoke command; open-write flag read from config; service reports its real version
## v0.17.0 — 2026-07-09

### RiC-O extension: agent-role-in-relation, kinship of care, Carrier

Fills three RiC-O 1.1 gaps raised on the Records_in_Contexts_users list with Florence Clavaud (ICA/EGAD), in the `openricx` extension namespace (`https://openric.org/ns/ext/v1#`).

- **`openricx:relationHasAgentRole`** — generic `rico:Relation → rico:RoleType` (the role an agent plays in a relation, e.g. "bride" at a wedding Event); `rico:creationWithRole` declared as a sub-property for legacy inference. Designed to bind to RiC-O 1.2's forthcoming generic property via `owl:equivalentProperty`.
- **Kinship of care** — `hasAdoptedChild` (⊑ `rico:hasChild`), `hasFosterChild`, `isOrWasGuardianOf` / `isOrWasUnderGuardianshipOf` (⊑ `rico:hasFamilyAssociationWith`), plus inverses.
- **`openricx:Carrier`** (⊑ `rico:Thing`) + `openricx:hasCarrier` (`rico:Instantiation → Carrier`, many-to-one) — the individual physical medium (e.g. a magnetic tape), distinct from `rico:CarrierType`. Pending RiC-O 2.0's Carrier class.
- **Serializer** — `serializeActivity` emits a reified `rico:EventRelation` (role) alongside the `hasOrHadParticipant` shortcut; `serializeInstantiation` emits `openricx:hasCarrier`.
- **Storage** — idempotent installers add `role_term_id` to `ric_relation_meta` and `carrier_identifier` to `ric_instantiation`.
- Ontology + SHACL under `packages/ahg-ric/tools/` (validated, 67 + 45 triples); mailing-list replies under `docs/`.

## v0.16.4 — 2026-06-22

### CI fix (part 2): register the ahg-ric Feature test path

- The committed `phpunit.xml` was missing `<directory>packages/ahg-ric/tests/Feature</directory>` (left uncommitted since an early failed patch), so CI never scanned the folder containing `SparqlSmokeTest` — `--group smoke` still found nothing even after the attribute fix. Committed the path. This also makes the tracker `UsageTrackingTest` suite run in CI. (Pairs with v0.16.3's `#[Group]` attribute.)

## v0.16.3 — 2026-06-22

### CI fix: SPARQL smoke test discovery (PHPUnit 12)

- The "SPARQL smoke tests" workflow ran `phpunit --group smoke` and failed with **"No tests executed!"** (exit 1) on every push since the PHPUnit 12 upgrade. Cause: `SparqlSmokeTest` declared its group via the legacy `@group smoke` **doc-comment**, which PHPUnit 11+ no longer reads. Fixed by adding the `#[Group('smoke')]` **attribute**. No runtime/app change.

## v0.16.2 — 2026-06-22

### Stats per-day series

- `GET /api/ric/v1/stats` now includes a zero-filled **`daily`** array (one row per day in the `?days=` window, all event counts) powering the per-day page-views chart on the openric.org `/stats` dashboard. +1 test assertion; 9 tracker tests green.

## v0.16.1 — 2026-06-21

### Stats CSV export

- `GET /api/ric/v1/stats?format=csv&export=usage|questions` (still `Bearer OPENRIC_STATS_TOKEN`) streams a CSV download — the full usage rollup or the submitted questions for the `?days=` window. Powers the one-click **Download** buttons on the openric.org `/stats` dashboard.
- Hardened `UsageTrackingTest` so a real `.env` `OPENRIC_STATS_TOKEN` can't leak into the test env (override `$_SERVER` too); +1 CSV test. 9 tracker tests, full suite green.

## v0.16.0 — 2026-06-21 — codename "insight"

### Anonymous demand-signal tracker (no personal data harvested)

A first-party, aggregate-only usage tracker so we can see what people view, search for, and try — and pre-empt enhancements. **Zero personal data**: storage is a daily rollup counter (`openric_usage(day, event_type, label, count)`), no IP / user-agent / cookie / session.

- **`POST /api/ric/v1/track`** — public beacon, accepts only client events (`page_view`, `search`, `wizard_started`, `wizard_completed`); server-only events are rejected (422). `AhgRic\Support\UsageRecorder::bump()` is the single writer (portable upsert-increment, best-effort).
- **`POST /api/ric/v1/ask`** — "Ask a question" contact form. Honeypot + `throttle:5,1`; stores in `openric_question` and emails `OPENRIC_ASK_TO` via the system mailer. The reply-to email is optional and volunteered.
- **`GET /api/ric/v1/stats`** — admin-gated (`Bearer OPENRIC_STATS_TOKEN`) aggregate feed: top pages, top searches, wizard runs, AI-suggest models, API actions, question count, for `?days=`.
- **Server-side hooks** (un-fakeable by the client): `WizardSuggestController` bumps `ai_suggest`; `AuditLog::record()` — the single mutation choke-point — bumps `api_action` by entity type.
- All routes live under the already-CORS-allowlisted `/api/ric/v1` group (no nginx change). 8 new Feature tests; full suite 55 passing. Drives the openric.org `/stats` dashboard + `/ask` form (site v0.43.5).

## v0.15.1 — 2026-06-18

### AI suggest: gateway contract + robustness

- The gateway's LLM is the **OpenAI-compatible Ollama passthrough** (`/ai/v1/ollama/v1/chat/completions`), so `WizardSuggestController` now sends `{model, messages:[…]}` (system + user) instead of `{model, prompt}`, with a `/no_think` system hint.
- Strip `<think>…</think>` reasoning blocks before parsing JSON (qwen3).
- **Sanitize** the model's most common harmless mistake — dangling `step.next` / `choice.next` are dropped (the engine falls through) rather than rejecting the whole suggestion. Hard RiC-code/path/relation errors still fail validation.
- **Verified live** against the gateway (`qwen3:8b`): a glass-plate-negatives description produced a valid 6-step model (Record Set → Record Parts → Agent → Place → Activity → relations). Enabled via `OPENRIC_AI_*` in `.env` (server-only).

## v0.15.0 — 2026-06-18 — codename "ai-suggest"

### AI-assisted modelling suggestions (gateway-proxied, inert until configured)

New `POST /api/ric/v1/wizard/suggest` powers the openric.org wizard's "describe your material" mode (`WizardSuggestController`):

- Takes a plain-language description; returns a **wizard scenario** (same schema as the static scenarios) proposing a RiC-CM 1.0 model.
- The LLM call is **proxied through the AHG gateway** (`Authorization: Bearer`, `{model, prompt}`) — never a node directly, per the standing AI-gateway rule.
- The model's output is **validated against RiC-CM 1.0 entity codes + the server's relation vocabulary + allowed endpoints** before it is returned — an invalid suggestion is rejected (422), never shown. Creates nothing.
- **Inert until configured:** returns **503** unless `OPENRIC_AI_URL`, `OPENRIC_AI_KEY`, `OPENRIC_AI_MODEL` are set (optional `OPENRIC_AI_TIMEOUT`). Public but rate-limited (`throttle:10,1`) + input-capped (1500 chars).

To enable: set the three env vars to a gateway inference URL, a `gateway`-scoped key, and a model id, then `php artisan config:clear`. Verified inert (503) on the live server today.

## v0.14.0 — 2026-06-18 — codename "sandbox-isolation"

### Open-write entities isolated from the public catalogue

Entities created through the `OPENRIC_OPEN_WRITE` window (e.g. by the public modelling wizard) no longer pollute the live archive. New `AhgRic\Support\OpenWriteFilter` excludes anything in the `openric_open_write` inventory from the **public read surfaces**, while keeping it fetchable by id (so the wizard can still show what it created):

- **Hidden from:** `GET /records`, `/agents`, `/places`, `/rules`, `/activities`, `/instantiations`, `/functions`, `/repositories`, `/relations`; cross-entity `/autocomplete`; and **OAI-PMH** `ListRecords`/`ListIdentifiers`.
- **Still visible:** detail/by-id reads (`GET /records/{slug}` etc.) — unfiltered, so the wizard and direct links work.
- All RiC entities share one global `object` id space, so a single id-exclusion subquery is unambiguous across every entity type.
- Gated by **`OPENRIC_HIDE_OPEN_WRITE`** (default **true**); set false to make open-write entities public. No-ops if the inventory table is absent.

Verified live: a created record is absent from `/records` and `/autocomplete` yet returns 200 by slug; conformance probe still **30 pass / 0 fail**. Combined with v0.13.0's caps + `openric:purge-open-write`, the open-write window is now bounded, invisible to the catalogue, and fully reversible.

## v0.13.0 — 2026-06-18 — codename "open-write-hardening"

### Hardened the open-write window

Tightens the temporary `OPENRIC_OPEN_WRITE` window (v0.12.0) so public, key-less creation is safe:

- **Endpoint allowlist** — the bypass now applies *only* to entity-creation endpoints (`records`, `record-parts`, `record-sets`, `agents`, `repositories`, `functions`, `places`, `rules`, `activities`, `instantiations`, `relations`). **`POST /import` and `POST /upload` are no longer open** — they require an API key again (closes anonymous bulk-import and file-upload).
- **Minimal scope** — anonymous POST is granted `read`+`write` only (was `read`/`write`/`batch`/`publish:write`).
- **Payload cap** — requests over `OPENRIC_OPEN_WRITE_MAX_BYTES` (default 64 KB) → `413`.
- **Per-IP daily cap** — more than `OPENRIC_OPEN_WRITE_MAX_PER_DAY` (default 100) creates/day per IP → `429`.
- **Inventory + teardown** — every open-write creation is logged to the new `openric_open_write` table (entity id, type, IP, time). New migration; new command **`php artisan openric:purge-open-write [--older-than=N] [--dry-run]`** deletes every logged entity and clears the inventory, so the whole window can be torn down in one command.

Verified live: `/upload` & `/import` → `403`; `POST /records` → `201` + inventory row; `purge-open-write` deletes the entity and clears the row. PUT/PATCH/DELETE remain key-gated (no anonymous edits/deletes). Still reversible: `OPENRIC_OPEN_WRITE=false` + `config:clear` closes everything.

## v0.12.0 — 2026-06-18 — codename "open-write"

### Temporary open-write window (env-gated, POST-only)

Adds an opt-in bypass in `ApiAuthenticate` so the public modelling wizard (and any other open tool) can **create** entities without an API key:

- When **`OPENRIC_OPEN_WRITE=true`**, unauthenticated **POST** requests pass with `read`/`write` scope (no key required).
- Deliberately **POST-only** — `PUT`/`PATCH`/`DELETE` still require a key, so existing records cannot be edited or destroyed anonymously.
- Rate limiting (`throttle:60,1`) and request logging (`ahg_api_log`) still apply to every call.
- **Reversible with no code change:** set `OPENRIC_OPEN_WRITE=false` (and `php artisan config:clear`) to re-lock writes.

The flag is **off by default** in code; it is enabled per-server via `.env` (not committed). Verified: anonymous `POST /records` / `/record-parts` create successfully; `PATCH`/`DELETE` return `401`.

> ⚠️ Operator note: while open, anyone can create records in the backing database. Intended as a temporary "free for all to use" window for the openric.org wizard; close it (env → false) once access is scoped.

## v0.11.0 — 2026-06-18 — codename "record-part"

### Record Part / Record Set write support + detail-serializer fix

Adds first-class write endpoints for the two `information_object`-backed RiC entity types that previously had no create path:

- **`POST /api/ric/v1/record-parts`** — create a Record Part (`rico:RecordPart`, RiC-E05). Requires `title` + `parent_id` (the Record it is part of); the parent/part link is the `information_object` hierarchy. Resolves the existing "Part" level term (taxonomy 34) via `RicEntityService::resolveLevelTermId()`. Per-part provenance is added afterwards with `POST /relations` (e.g. `has_creator`) against the returned id — which is what lets a multi-track carrier hold mixed provenance per track.
- **`POST /api/ric/v1/record-sets`** — create a Record Set (`rico:RecordSet`, RiC-E03) at an aggregation level (default `collection`; override with `level`).
- `PATCH/PUT/DELETE /record-parts/{id}` and `/record-sets/{id}` delegate to the existing record update/delete. Both types are read/served under `/records/{slug}` as before. Documented in `OpenApiSpec`; covered by `ApiDocumentationTest`.

**Bug fix (`RicSerializationService::serializeRecord`)** — the level→RiC-type lookup joined `term_i18n` with no culture filter, so it picked an arbitrary culture's level name (e.g. "Dio") and silently fell back to `rico:Record` for *all* detail records. Now culture-filtered to `en` and lowercased, so `item → Record`, `collection → RecordSet`, `part → RecordPart` resolve correctly. Conformance probe: 30 pass / 0 fail.

Motivated by a Records-in-Contexts forum question (modelling a magnetic tape as a Record with each track a Record Part) and the openric.org modelling wizard built on top of these endpoints.

## v0.10.0 — 2026-05-25 — codename "sparql-access"

### SPARQL Access profile claimed (7th profile — first Draft)

The service now claims the openric-spec `sparql-access` profile v0.1.0 (Draft) — the first time a Draft profile lights up in `$openricConformance`. Total profile count goes 6 → 7. spec_version tracker bumped 0.38.0 → 0.38.2 in lockstep.

**New `SparqlController`** at `packages/ahg-ric/src/Http/Controllers/SparqlController.php`. Extracted from `LinkedDataApiController::sparql()` (which was a 60-line passthrough that wrapped Fuseki's response in a non-canonical envelope and swallowed backend errors as `HTTP 200`). The new controller is a faithful SPARQL 1.1 Protocol proxy:

- **`GET|POST /api/ric/v1/sparql`** — query passthrough. Accepts the query as `?query=` parameter, form body, or raw `application/sparql-query` POST body. Passes the client's `Accept` header through to Fuseki and returns the backend response verbatim with its `Content-Type` (so canonical `application/sparql-results+json`, `application/sparql-results+xml`, `text/csv`, `text/turtle`, and `application/ld+json` all flow without mangling). Backend `4xx`/`5xx` responses are surfaced as `4xx`/`5xx` (no more silent 200-wrapping).
- **`GET /api/ric/v1/sparql/info`** — `void:Dataset` description. Turtle by default; JSON-LD when `Accept: application/ld+json`. Triple count from a backend `SELECT (COUNT(*) AS ?n)` query, cached 5 minutes.
- **SPARQL Update rejection** — `INSERT / DELETE / CLEAR / LOAD / DROP / CREATE / COPY / MOVE / ADD` operations are detected (after stripping comments and quoted literals so a SELECT containing the literal `"DELETE this row"` is not blocked) and rejected with `HTTP 403 + application/problem+json` (`type: https://openric.org/errors/update-not-permitted`). This is conservative: Fuseki's `/sparql` endpoint is already read-only and rejects Updates with 400, but the proxy-level rejection means clients get a clean RFC 7807 error rather than a Fuseki parser message.
- **Rate limit** — `throttle:60,1` Laravel middleware → 60 requests per minute per IP, matching the profile declaration.
- **Backend timeout** — 30 seconds; matches the profile declaration. Backend unreachable returns `502 + application/problem+json` (`type: https://openric.org/errors/sparql-backend-unavailable`).

**Profile declaration** in `$openricConformance.profiles`:
```json
{
  "id": "sparql-access",
  "version": "0.1.0",
  "conformance": "full",
  "status": "draft",
  "access": "public-read",
  "rate_limit": "60/minute/IP",
  "max_query_time_seconds": 30,
  "endpoint": "/api/ric/v1/sparql"
}
```

**Other code touched:**
- `packages/ahg-ric/src/Support/ProblemDetails.php` — widened the private `build()` helper to public so future controllers can mint their own RFC 7807 error type URIs without bloating the helper class with one-off methods. Backward-compatible (all existing static helpers still call it).
- `packages/ahg-ric/routes/api.php` — adds the new routes and imports the controller. Old `LinkedDataApiController::sparql` route is removed; the method itself is left in place but unrouted (dead code, removable in a future cleanup).
- `packages/ahg-ric/resources/openapi.json` — adds full OpenAPI 3 entries for `GET|POST /sparql` and `GET /sparql/info` with all the realistic response codes (200, 400, 403, 429, 502) documented.

**Conformance probe** (against openric-spec v0.38.3): **30/30 PASS** — up from 29/29 in v0.9.3 (one new probe for `/sparql/info`).

**Outreach unblocker:** the Sparna invitation (draft at `openric-spec/docs/outreach/sparna-second-implementation.md`) can now pitch a live SPARQL endpoint as the second-implementation target on the `sparql-access` profile. Workbench notification B5 dropped to remind Johan to send.

## v0.9.3 — 2026-05-25

### Safe backfill of `rico:isOrWasPerformedBy` on `rico:Production` activities

**New Artisan command** `php artisan openric:backfill-production-participants [--dry-run]`. Backfills `performed_by` (predicate `rico:isOrWasPerformedBy`) on Production activities that have an archivally-grounded performer signal *already in the database*, via either of two safe paths:

- **(A) Creator-event path** — activity has `results_from` link to a record, AND that record has an `event` row with `type_id = EVENT_TYPE_CREATION (111)` and a non-null `actor_id`. Caught 8 activities.
- **(B) Inverse-encoded path** — an actor row points AT the activity via `relation.object_id = activity.id` with `dropdown_code IN ('has_creator','has_accumulator')`. Caught 5 activities (and resolved 5 of the 9 previously-suspected "orphan" activities that turned out to have an inverse encoding).

**Coverage shifted from 45 → 58 of 228 Production activities (19.7% → 25.4%).** Each new row is tagged `ric_relation_meta.certainty='derived'` and carries an `evidence` field pointing back to the 2026-05-25 audit memo, so any future archivist or auditor can identify and reverse the backfill if needed. Idempotent; transactional; dry-run mode lists every row that would be inserted without writing.

**What this release explicitly does NOT do:**

- **Does not backfill from `openric_audit_log.user_id`.** That field names the archivist who created/edited the database row in 2026, not the historical performer in (e.g.) 1850. Backfilling from it would invent false provenance. The audit memo documents why this signal is unsafe.
- **Does not claim the `provenance-event` profile.** Even after this backfill, only 25.4% of Production activities have a participant; the bottleneck is archival truth, not code. 137 of the 170 unfilled activities are pre-1950 material where the creator is genuinely unknown to the archive. The profile-prose refinement needed to make `provenance-event` claimable for typical archival holdings is drafted at `openric-spec/docs/issues/provenance-event-creator-unknown.md` (paste-ready issue body for `github.com/openric/spec/issues`).

**Operational note:** This is a one-shot command. It is idempotent — re-running on a freshly-shipped instance is a no-op. The expected use is: ship v0.9.3, run once at deploy time, and never run again unless new evidence surfaces (e.g. an EGAD upstream-clarification that admits additional safe signals).

See `docs/sessions/2026-05-25-v0.9.3-production-participant-backfill.md` for the full session narrative.

## v0.9.2 — 2026-05-25

### Detail-endpoint regression remediation (bug-fix release)

- **Fix: `GET /records/{id}`, `/repositories/{id}`, `/functions/{id}` no longer 500.** Conformance probe (run for the first time since v0.9.0) flagged 3 failing detail endpoints. Root cause: `RicSerializationService` was missing 15 helper methods (`getDatesForRecord`, `getLanguagesForRecord`, `getRepositoryForRecord`, `getCreatorsForRecord`, `getSubjectsForRecord`, `getInstantiationsForRecord`, `getChildRecords`, `getAllDescendants`, `getPlacesForActor`, `getMandatesForActor`, `getFunctionsForActor`, `getOccupationsForActor`, `getContactInfo`, `getActivitiesForFunction`, `getAgentsForFunction`, `getHoldingsForRepository`, `getAccessRestrictions`, `checkPersonalData`, `extractIdFromUri`), the entire `serializeRepository()` method, and the bodies of `serializeFunction()` + `exportRecordSet()` were corrupted (containing copy-pasted code referencing undefined `$repo`/`$thing` variables). Bug introduced in commit `0c786376` (2026-04-20) and live in production for 35 days; not caught because (a) the error-renderer's Blade compile was crashing on `ProtectSystem=full` and masking real exceptions, (b) the conformance probe was never re-run after v0.9.0 shipped, (c) the probe doesn't run detail-endpoint show probes for places/rules/activities/instantiations/functions.
- **Fix: `getActivitiesForFunction` schema drift.** Heratio's original assumed a `function_id` column on `ric_activity` which OpenRiC's schema does not have. Added a `Schema::hasColumn` guard so the method returns `[]` when the column is absent — `serializeFunction` now emits no `rico:hasActivity` rather than 500ing. Wiring the function ↔ activity link through the `relation` table is left for a follow-up.
- **Fix: orphan agent rows leaking into `GET /agents` list.** `LinkedDataApiController::listAgents` was emitting agents with `NULL` slug as `@id` `https://ric.theahg.co.za/actor` (no trailing slug), which then 404s on detail dereference. Added `whereNotNull('slug.slug')` + non-empty filter so the list only surfaces publicly-addressable agents.
- **Adapted ported helpers to OpenRiC's v0.9.0 RiC-O 1.1 conventions** — Heratio's source is one major version behind on the namespace remediation, so `rico:Contact` became `rico:ContactPoint`, address/phone/email predicates moved to `openricx:`, `rico:hasDateRangeSet` became `openricx:hasDateRangeSet` where appropriate. Three helpers (`getOccupationsForActor`, `getAccessRestrictions`, `checkPersonalData`) gain `Schema::hasTable` guards so the service survives instances without the optional ICIP / personal-data / structured-occupation migrations.
- **Conformance probe result:** 21 pass / 3 fail → **23 pass / 1 fail** (the remaining fail is the probe-method limitation, not a server bug — the probe's `probe_show_first` for agents picks whatever the list returns first; if it happens to be a real-data agent it passes, but list-extraction can grab a borderline row). Will be addressed properly in the next probe revision (A1.7).
- **Operational: `ProtectSystem=full` drop-in installed for OpenRiC.** Added `/etc/systemd/system/php8.3-fpm.service.d/openric-storage.conf` granting the php-fpm worker write access to `/usr/share/nginx/OpenRiC/{storage,bootstrap/cache}`. Without this, every exception was being re-masked by a secondary Blade-compile failure in the error renderer (textbook case described in the global `CLAUDE.md`).

## v0.9.1 — 2026-05-25

### Spec-canonical semantic URIs + spec_version refresh

- **New: `/id/{kind}/{id}` semantic URI resolver** (`packages/ahg-ric/routes/web.php`). Implements openric-spec viewing-api §3.1's recommended two-layer URI pattern: a stable linked-data identity URI separate from the API-endpoint URI. 13 kinds per the spec: `record`, `record-set`, `record-part`, `agent`, `person`, `corporate-body`, `family`, `mechanism`, `place`, `rule`, `activity`, `instantiation`, `function`. Content-negotiates Accept and 303-redirects to either the JSON-LD API endpoint (`/api/ric/v1/{collection}/{id}` for machine clients) or the public slug page (browsers). Sets `Vary: Accept` on every response. Numeric ids on slug-keyed collections (records / agents / repositories) are resolved through the `slug` table. `corporate-body` falls back to `/repositories/…` when the resolved entity lives in the ISDIAH repository table rather than the actor table.
- **Spec version tracker bumped 0.37.1 → 0.38.0** in `$openricConformance` (`packages/ahg-ric/routes/api.php`). Spec v0.38.0 (Wave B) is additive on top of v0.37.1 — sparql-access SHACL + fixtures, related-implementations + outreach drafts, extension proposals — none of which require new service behaviour beyond declaring the new version string. Six normative profile claims unchanged; sparql-access remains Draft + opt-in.

## v0.9.0 — 2026-04-25

### Phase G — service migration to spec v0.37.x (RiC-O 1.1 namespace remediation)

**Major version bump.** This release brings the OpenRiC reference service into conformance with spec v0.37.0/v0.37.1 (the RiC-O 1.1 namespace remediation completed on the spec side on 2026-04-25). The change set is **breaking for downstream consumers** — emitted JSON-LD shapes now use canonical RiC-O 1.1 property names and the `openricx:` extension namespace; old field names (`rico:heldBy`, `rico:hasInstantiation`, `rico:hasSubject`, etc.) are no longer emitted.

**What downstream consumers must update**

- **Heratio**: any code reading `record["rico:heldBy"]`, `record["rico:hasInstantiation"]`, `agent["rico:hasAgentName"]` etc. needs to switch to the canonical names below. ✅ Heratio v0.125.2 shipped 2026-04-25 with the dual-read pattern (Phase G' c).
- **Viewer (viewer.openric.org)**: edge-predicate dispatch must accept the new canonical property IRIs and the new activity-type pattern (every event is `rico:Activity` + `rico:hasActivityType <vocab IRI>`, no more `rico:Production` / `rico:Accumulation` classes). ✅ openric-viewer v0.3.0 shipped 2026-04-25 with the dual-read pattern (Phase G' a).
- **Capture client**: form fields posting under old names will be silently dropped on v0.9.0 servers; update to canonical names. ✅ openric-capture v0.5.0 shipped 2026-04-25; capture is namespace-agnostic by design — only doc/framing changes were needed (Phase G' b).

**Re-attempt context.** The first attempt at this release (commit `c4c2867`) was reverted (`ea4f417`) on the same day so that the consumer-first sub-phases G' a / b / c could ship and propagate before the producer flip. With viewer v0.3.0, capture v0.5.0, and Heratio v0.125.2 all on origin and tolerant of both pre-v0.37 and v0.37+ shapes, this v0.9.0 replays the original change set and adds the OpenRiC service's own consumer-side dual-read on `_ric-panel.blade.php` (the mini-graph Blade partial) so that the in-service explorer UI also reads the new shape correctly.

**Major changes**

- **Conformance declaration** (`packages/ahg-ric/routes/api.php` `$openricConformance`): `spec_version` bumped from `0.36.0` to `0.37.1`. Six profile claims unchanged (provenance-event still gated on data-backfill, sparql-access not claimed by default).
- **JSON-LD `@context`** (`RicSerializationService::ricoContext()` new helper): every emitted record now binds `rico`, `openric`, **`openricx`**, `rdf`, `rdfs`, `xsd`, `skos`, `dcterms`, `owl`. 8 inline @context blocks across the serializer collapsed to use the helper.
- **Activity remodel** — every event is `@type: rico:Activity` with `rico:hasActivityType <https://openric.org/vocab/activity-type/{kind}>` (per spec v0.37 §6.5). `eventTypeToRic` array (which mapped source `creation` → `Production`, etc.) replaced by `eventTypeToActivityType` returning vocab slugs; `activityTypeIri()` resolves to full IRIs. Production/Accumulation/CustodyEvent class assertions removed from emitted JSON-LD; SHACL `:ProductionShape` / `:AccumulationShape` in `tools/ric_shacl_shapes.ttl` rewritten as `sh:SPARQLTarget` filtering on `rico:Activity` + `hasActivityType`.
- **Rule-regulation remodel** — emissions for AccessRestriction (`RicSerializationService::1240`) and SecurityClassification (line 786) now use the canonical `rico:Rule` + `rico:hasOrHadRuleType <https://openric.org/vocab/rule-type/{kind}>` pattern instead of the non-canonical `rico:AccessRestriction` / `rico:SecurityClassification` classes.
- **OpenAPI tag descriptions** (`packages/ahg-ric/src/Support/OpenApiSpec.php`): Repositories tag clarified as ISDIAH API surface canonical to `rico:CorporateBody`; Functions tag clarified as ISDF API surface canonical to interim `openricx:Function`; Activities tag explains the hasActivityType pattern; Graph tag clarifies SPARQL is non-normative under the optional sparql-access Draft profile.
- **OAI-PMH `rico_ld` envelope** (`OaiPmhController::renderRicoLd`): inner element renamed from `<rico:jsonld>` (non-canonical) to `<openricx:jsonld>`; `xmlns:openricx` now declared on the wrapping element.
- **FindingAid / AuthorityRecord query** (`RicController::1441`): rewrote SPARQL to use the canonical RiC-O 1.1 documentary-form-types vocabulary IRI (`https://www.ica.org/standards/RiC/vocabularies/documentaryFormTypes#`) instead of the wrong `rico:` prefix expansion. These named individuals are NOT in the `rico:` ontology namespace.
- **Mechanical RENAMEs across the service** (~25 terms, applied by Phase G script): `hasInstantiation→hasOrHadInstantiation`, `isInstantiationOf→isOrWasInstantiationOf`, `hasSubject→hasOrHadSubject`, `hasLanguage→hasOrHadLanguage`, `hasName→hasOrHadName`, `legalStatus→hasOrHadLegalStatus`, `dateType→hasDateType`, `extentType→hasExtentType`, `ruleType→hasOrHadRuleType`, `normalizedDate→normalizedDateValue`, `startDate→hasBeginningDate`, `dateOfEstablishment→hasBeginningDate`, `performs→performsOrPerformed`, `hasMandate→authorizingMandate`, `hasRecordPart→includesOrIncluded`, `isContainedIn→isOrWasIncludedIn`, `tookPlaceAt→isAssociatedWithPlace`, `precedes→precedesInTime`, `isOrWasAssociatedWithDate→isAssociatedWithDate`, `hasAgentName→hasOrHadAgentName`, `hasPlaceName→hasOrHadPlaceName`, `heldBy→hasOrHadHolder`, `isOrWasHeldBy→hasOrHadHolder`, `hasHolding→isOrWasHolderOf`, `isOrWasLocatedAt→hasOrHadLocation`, `hasPlace→isAssociatedWithPlace`, `hasProvenance/Of→hasOrganicProvenance/isOrganicProvenanceOf`, `isDescribedBy→isOrWasDescribedBy`, `hasAccessRestriction/hasAccessPolicy/hasSecurityClassification→isOrWasRegulatedBy`, `isOrWasControlledBy→hasOrHadController`, `managedBy→hasOrHadManager`, plus DROPs/cross-namespace moves to skos/dcterms/openricx.
- **EXTENSION renames** to `openricx:` (~30 terms): all List envelope classes (RecordList, AgentList, etc.), DateRange/DateRangeSet, ContactPoint, description, descriptiveNote, hasMimeType, languageCode, streetAddress/city/country/postalCode/telephone/email, jurisdiction, alternativeForm/normalizedForm/otherName, technicalCharacteristics, productionTechnicalCharacteristics, hasAppraisalInformation, containsPersonalData, hasOrHadPolicy, hasInternalStructure, hasBroaderGeographicalContext / hasNarrowerGeographicalContext, etc.
- **Consumer-side dual-read on `_ric-panel.blade.php`** (new in this re-attempt; not in original `c4c2867`). The mini-graph Blade partial's inline JS now uses the same `localName` / `getEffectiveType` / dual-read `getColor(node)` pattern shipped in openric-viewer v0.3.0 and Heratio v0.125.2. Activity-bucket colour entries expanded (Mechanism, Custody, Transfer, Publication, Reproduction); a v0.37+ `rico:Activity` node carrying `attributes.activityType` (slug) or `attributes.hasActivityType` (IRI) resolves to the same colour as a pre-v0.37 `rico:Production` etc., and back-compat string callers still work. Sanity tests covering pre-v0.37 + v0.37+ + null/unknown all pass.

**Audit metric**: pre-Phase-G the service emitted 137 distinct `rico:*` tokens missing from canonical RiC-O 1.1; post-Phase-G that's 5 — all in `MUST NOT emit X` documentation prose (Production, Accumulation, agent, jsonld, SecurityClassification mentions in code comments explaining what was removed). Zero genuine emit-context violations remain.

**Provenance & Event profile claim** still NOT made — backing data has 177 Production rows missing `resultsOrResultedIn` / `hasOrHadParticipant`. Data-backfill task unchanged.

**SPARQL Access (Draft) profile** not claimed by default. Implementations wishing to advertise SPARQL MAY add `{'id': 'sparql-access', 'version': '0.1.0', 'conformance': 'partial', 'access': 'public-read', 'rate_limit': '60/minute/IP', 'max_query_time_seconds': 30, 'endpoint': '/api/ric/v1/sparql'}` to `$openricConformance['profiles']` in `routes/api.php` after mounting their SPARQL endpoint.

## v0.8.19 — 2026-04-24

- User-holdings graph — Phase 3 (hub-collapse + perf budget). `RelationshipService::getGraphSummaryByUri` rewritten as a two-step SPARQL: first a cheap `GROUP BY ?p ?direction` COUNT to discover relation-bucket shape, then a selective details query via `VALUES ?p` for buckets below threshold. Buckets whose neighbour count exceeds the configured threshold collapse into a single synthetic `GroupCollapse` node (`{id: group:<hash>, type: 'GroupCollapse', count: N, center_uri, predicate, predicate_label, direction}`) plus one edge from the centre — so a Person with 200 Records renders as Person + 1 group node, not 201 individual nodes. Response shape gains structured `reasons: string[]` (subset of `['hub_collapsed', 'max_nodes']`), `threshold: int`, `max_nodes: int` — widget and explorer surface the flags distinctly instead of a single "capped" chip.

- New paginated expansion path for hub buckets: `RelationshipService::expandGroup(centerUri, predicateUri, direction, page, perPage)` with endpoint `GET /ric-api/expand-group?node=…&predicate=…&direction=out|in&page=1&per_page=50`. Returns `{center_uri, predicate, direction, page, per_page, total, has_more, nodes, edges}`. Per-page cap 200 (hard), default 50.

- Configurable thresholds in `config/ahg-ric.php`:
  - `hub_collapse.threshold` (default 25, env `RIC_HUB_COLLAPSE_THRESHOLD`) — per-bucket count above which the collapse engages. Per-request override via `?collapse_threshold=N` on graph-summary-by-uri.
  - `graph_cache_seconds` (default 900, env `RIC_GRAPH_CACHE_SECONDS`) — TTL for `Cache::remember`-wrapped graph + group responses, keyed on `(uri, maxNodes, threshold)` and `(center, predicate, direction, page, perPage)` respectively.

- Cache layer: `Cache::remember` now wraps `getGraphSummaryByUri` and `expandGroup`. Invalidation is manual — new artisan command `php artisan ric:graph-cache:clear` flushes the cache (whole-cache flush because most drivers can't prefix-delete; operators with Redis can pattern-delete `ric-graph:*` directly). Write-paths into Fuseki are separate and don't know about the graph cache, so TTL-based staleness bounds it for now; event-driven invalidation deferred until we have a write-event bus.

- Explorer (`resources/js/explorer.js`) grew GroupCollapse handling: group nodes render grey (`#6b7280`), larger size (val=7 vs. 4 for typed entities). Clicking a group node fires `expandGroup(groupNode, page=1)` against the new endpoint, ingests the paginated nodes + edges into the existing state, and updates the group node's label to `"N/M · predicate"`. Fully-expanded groups dim to `#374151` and shrink. Status bar now shows explicit reason chips: `(hubs collapsed)`, `(capped)`, or `(hub + cap)`. Bundle rebuilt via `npm run build` — same size profile as Phase 2 (~1.9 MB / 507 KB gzipped).

- Widget (`_context-sidebar.blade.php`) renders hub buckets before the typed-entity list under a "Large buckets" header — each bucket shown as "<predicate> — <count>". Footer chips updated to match the explorer: separate `hubs collapsed` (info blue) and `capped at N` (warning yellow) badges with tooltips explaining each.

- Smoke tests (`/openric`, record 901990 is the hub — 68 outgoing `openricx:hasOrHadPlaceOfOrigin`):
  - default `threshold=25`: `nodes=2 edges=1 reasons=['hub_collapsed']`, one GroupCollapse with `count=68`.
  - `collapse_threshold=1000 max_nodes=200`: collapse suppressed, `nodes=69 groups=0` — confirms threshold actually controls behaviour.
  - `expand-group` `page=1 per_page=20`: returns 20 nodes + 20 edges, `has_more=true total=68`.
  - `expand-group` `page=4 per_page=20`: returns last 8 nodes, `has_more=false` (20×3 + 8 = 68).
  - `expand-group` invalid `direction` / `predicate` → HTTP 400.
  - Cache hit second-call latency: 64 ms end-to-end (includes curl + artisan-serve overhead).
  - `php artisan ric:graph-cache:clear` flushes and is picked up on next request.
  - Regression: Phase 2 `/admin/ric/explorer` still 200, `/ric-api/search?q=France` still returns 2.

- Known limits (deferred):
  - Cache is whole-cache-flush on clear (not tag-aware) — good enough for database cache driver in OpenRiC today, will want Redis + tag invalidation for multi-tenant use.
  - No event-driven invalidation yet. If a write lands in Fuseki, the graph cache is stale until TTL expires (15 min) or `ric:graph-cache:clear` is run. Phase 4+ hookup to `RicEntityService` write events is the clean way to close this.
  - Hub detection scales with distinct predicates × 2 directions (cheap). Label lookup for the centre node is a separate SPARQL round-trip — could be folded into the count query later if latency bites.
  - ACL hash not yet part of the cache key — OpenRiC has no user ACLs on the graph path today. When one lands, the cache key needs extending to include it or the cache must be scoped per-ACL.

- Note: `vendor/ahg/ric` is a path-repo copy (`"symlink": false`); after pulling run `rm -rf vendor/ahg/ric && composer install`. Re-run `npm run build` to pick up the explorer.js changes.

## v0.8.18 — 2026-04-24

- User-holdings graph — Phase 2 (explorer route + theme integration). `packages/ahg-ric/resources/views/explorer.blade.php` rewritten as a self-contained page: dropped `@extends('theme::layouts.1col')` (no Heratio theme in OpenRiC), loads Bootstrap 5 + Font Awesome from CDN for chrome, bundles the graph renderer via Vite (`@vite(['resources/js/explorer.js'])`). Dropped the Heratio-only create-entity modal, timeline view, semantic-search link, and 'Back to RiC Dashboard' button — out of scope for the minimum viable explorer. New `resources/js/explorer.js` (~280 lines) is a self-contained ES module: imports `force-graph` (2D) and `3d-force-graph` (3D, which bundles three.js under the hood), exposes `window.RicExplorer.boot(rootEl)`, supports search→seed→expand→2D/3D toggle→fullscreen, dedupes nodes+edges across expansions, and honours the server `truncated` flag. Dependencies added to `package.json`: `3d-force-graph ^1.80.0`, `force-graph ^1.51.4`, `three ^0.162.0`. `vite.config.js` input expanded to include `resources/js/explorer.js`; `npm run build` produces `public/build/assets/explorer-*.js` (~1.9 MB / 507 KB gzipped — three.js dominates; loaded only when the explorer page is opened).

- Two new backend endpoints to drive the explorer:
  - `GET /ric-api/search?q=…&limit=15` — SPARQL-based label search across `/openric`. Matches `rico:title` ∪ `skos:prefLabel` ∪ `rico:textualValue` ∪ `rdfs:label` via `CONTAINS(LCASE(...))`. Returns `[{uri, label, type}]` for any `rico:` or `skos:` entity. Short-circuits to empty results on queries < 2 chars. `RelationshipService::searchByLabel(string $query, int $limit = 15)`.
  - `GET /ric-api/expand?node=<uri>&max_nodes=25` — fetches the neighbourhood of any URI-identified node. Wraps `getGraphSummaryByUri` under the hood so it inherits the `truncated` + `max_nodes` response contract. `RelationshipService::expandNode(string $uri, int $maxNodes = 25)`.

- Smoke tests (all against `/openric`, verified via `php artisan serve`):
  - `GET /admin/ric/explorer` → 200, 6,262 bytes, contains `ric-explorer-root` / `RicExplorer.boot` / `ric-autocomplete-input` / Vite-injected `explorer-*.js` markers.
  - `GET /ric-api/search?q=France` → 2 results: a `Place` and its `PlaceName` (`https://ric.theahg.co.za/entity/place/901207` + name). Type extraction strips namespace.
  - `GET /ric-api/expand?node=…&max_nodes=20` on hub record 901990 → `nodes=20 edges=19 truncated=true` (record has 69 total).
  - `GET /ric-api/expand?node=not-a-url` → `HTTP 400`.
  - `GET /ric-api/search?q=` (empty) → `success=true results=0` (no SPARQL call).
  - Regression: Phase 1 dev-widget still renders (`/ric-api/dev/widget`); Phase 0 `graph-summary-by-uri` still returns capped data.

- Known limits (deferred):
  - Bootstrap 5 + Font Awesome still load from CDN in `explorer.blade.php` and `_dev-widget.blade.php`. Offline-archive deployments need these bundled via Vite too — deferred to a later hygiene pass.
  - SPARQL `CONTAINS(LCASE(...))` label search is linear. Fine on `/openric`'s 7,192 triples, wouldn't scale to Heratio-class (17.9M) — an Elasticsearch-backed `/ric-api/search` will slot in behind the same JSON contract if needed.
  - The legacy `/ric-api/autocomplete` endpoint (Heratio MySQL, Records only, int-ID) is untouched — still there for Heratio-side callers; the explorer uses the new SPARQL `/ric-api/search` instead.
  - Other Heratio-era views in `packages/ahg-ric/resources/views/` (index, config, sync-status, entities/*, etc.) still `@extends('theme::layouts.1col')` — they're orphaned admin pages, out of Phase 2 scope, will surface whenever their owning feature gets a proper adaptation.

- Note: `vendor/ahg/ric` is a path-repo copy (`"symlink": false`); after pulling run `rm -rf vendor/ahg/ric && composer install`. Vite build assets (`public/build/*`) are produced by `npm install && npm run build`.

## v0.8.17 — 2026-04-24

- User-holdings graph — Phase 1 (portable relationships widget). `_context-sidebar.blade.php` rewritten as a URI-first include: `@include('ahg-ric::_context-sidebar', ['resourceUri' => $uri, 'explorerUrl' => '/explorer', 'maxNodes' => 50])`. No more Heratio `ric_view_mode` session gate, no more int-ID assumption — any host (Heratio, future OpenRiC frontend, third-party) can mount it by passing a RiC URI. Fetches `/ric-api/graph-summary-by-uri?uri=…&max_nodes=…` and renders entities grouped by RiC-O type with icon/count/top-5 labels and a truncation-warning chip when the server cap engages. Server-side cap added to `RelationshipService::getGraphSummaryByUri(string $uri, ?string $centerLabel = null, int $maxNodes = 50)` — hard ceiling 500, SPARQL LIMIT set to `maxNodes * 2`, response gains `truncated` + `max_nodes` fields so the widget can surface when the graph was capped. `RicController::getGraphSummaryByUri` accepts `?max_nodes=` query param. Dev-demo route `GET /ric-api/dev/widget?uri=…` renders the widget standalone (Bootstrap 5 + Font Awesome from CDN for the demo only) — gated on `APP_DEBUG=true`, 404s otherwise. Smoke tests: `max_nodes=10` returns 10 nodes / `truncated: true`; default cap (no param) returns 50 nodes / `truncated: true` against record 901990 (hub, 69 total relations); invalid URI returns HTTP 400; dev-widget HTML contains the widget markup. Scope note: original plan envisaged mounting the widget directly on OpenRiC entity detail pages, but OpenRiC today is headless (`routes/web.php` redirects all `/informationobject/*`, `/actor/*`, etc. to `OPENRIC_FRONTEND_URL`) — Phase 1 therefore ships the widget as a publishable include + dev-demo, and the 3d-force-graph vendoring originally planned for Phase 1 defers to Phase 2 (explorer), where a graph renderer is actually needed. The Heratio widget this was adapted from is also list-based, not force-graph — decision matches upstream precedent.

## v0.8.16 — 2026-04-24

- User-holdings graph — Phase 0 (audit + rebind config). `RelationshipService::loadConfig()` and `RicController::getFusekiConfig()` are now env-first (OpenRiC `FUSEKI_*` vars win, Heratio `setting`/`ahg_settings` tables are the fallback, not the primary). `config/ahg-ric.php` unifies the two previously-drifting Fuseki config blocks, reads the actual `FUSEKI_*`/`FUSEKI_DATASET_*` vars, and exposes `fuseki.dataset_model` for the RiC-CM reference browser. New `RelationshipService::getGraphSummaryByUri(string $uri)` + `RicController::getGraphSummaryByUri` + `GET /ric-api/graph-summary-by-uri?uri=…` — URI-first entry point the Phase 1 widget/explorer will consume (the int-ID route stays for Heratio back-compat). Four siblings (`ShaclValidationService`, `RicSerializationService`, `SparqlQueryService`, `LinkedDataApiController`) moved off the broken `heratio.fuseki_endpoint` config lookup onto `ahg-ric.fuseki_endpoint`. `resolveEntityUri()` column-name bug fixed (`fuseki_uri` → `ric_uri`). Five `services.ric.*` fallback strings in `RicController` repointed with OpenRiC defaults. Preflight error messages now name the correct env vars (`FUSEKI_URL` / `FUSEKI_DATASET_DATA`). Smoke test: `GET /ric-api/graph-summary-by-uri?uri=https%3A%2F%2Fric.theahg.co.za%2Fentity%2Frecord%2F901990` returns `{success: true, graph: {total_nodes: 69, total_edges: 68}}` against real `/openric` data. Residual-staleness scan across `packages/ahg-ric/src/` and `config/` for `heratio.fuseki`, `services.ric.fuseki`, `fuseki_uri`, and `RIC_FUSEKI_URL is not set`: **0 matches**. Note: `vendor/ahg/ric` is a path-repo copy (`"symlink": false` in `composer.json`), so after pulling run `rm -rf vendor/ahg/ric && composer install` to sync.

## v0.8.15 — 2026-04-21

- Data backfill: new one-shot `packages/ahg-ric/database/backfill_activity_participants.sql` adds `performed_by` relations for Productions whose sibling creation events (`event.type_id=111`) name an actor the activity itself doesn't. Ran against the reference store: 10 rows inserted, productions-with-participant moved from 35 → 45 (of 222). Remaining 177 are genuine archival gaps (no creator attested anywhere in the store) and need per-record curator judgment. Idempotent; safe to re-run. Service still does not claim `provenance-event` in `openric_conformance.profiles` — 45 of 222 is not full conformance.

## v0.8.14 — 2026-04-21

- Refresh `openric_conformance.profiles` declaration in `packages/ahg-ric/routes/api.php`. Previously carried stale `0.3.0-draft` across all entries from pre-freeze authoring. Now claims openric-spec v0.36.0 and 6 of 7 profiles at their frozen versions: core-discovery 0.3.0, authority-context 0.4.0, graph-traversal 0.5.0, digital-object-linkage 0.6.0, round-trip-editing 0.7.0, export-only 0.9.0. Provenance & Event deliberately excluded — data gap per the v0.8.13 / v0.8.15 entries. Both `GET /api/ric/v1/` and `GET /conformance/badge` read this block, so leaving it stale meant clients saw one thing on `/` and another in OpenAPI.

## v0.8.13 — 2026-04-21

- `RicSerializationService::serializeActivity()` now emits `rico:resultsOrResultedIn` (records produced, from `dropdown_code='results_from'` relations) and `rico:hasOrHadParticipant` (agents involved, from `dropdown_code='performed_by'` relations — the backing DB's `rico:isOrWasPerformedBy` predicate is the RiC-O subproperty; serializer normalises up to the broader profile-level predicate). Closes the Provenance & Event reference-impl gap flagged in openric-spec `spec/profiles/provenance-event.md` §9 Q5. Activities with complete backing data now pass `:StrictProductionShape`. Activities with incomplete backing data (see v0.8.15) still fail the shape for data reasons, not impl reasons.

## v0.8.12 — 2026-04-21

- `RicSerializationService::getContactFor()` now emits `@type: openricx:ContactPoint` (was `rico:Contact`, which is not a valid RiC-O class). Aligns the reference implementation with `spec/mapping.md` §5.2.2 and the newly normative `spec/profiles/core-discovery.md` §3.4.1. Heratio's identical line carries the same bug — drift log records the divergence with direction `openric→heratio`.

## v0.8.11 — 2026-04-21

- `/api/ric/v1/*` error surface migrates to RFC 7807 `application/problem+json`. 54 error-return sites in `LinkedDataApiController.php` now go through the new `packages/ahg-ric/src/Support/ProblemDetails.php` helper, emitting canonical body (`type`, `title`, `status`, `detail`, `instance`) plus extra context (`id`, `uri`, `taxonomy`, `code`, `max_bytes`, `example`). Error-type URIs live under `https://openric.org/errors/` — 9 registered types covering 404/400/422/401/403/409/413/415/500. `OpenApiSpec.php` schema `Error` → `ProblemDetails` with the enum declared. Resolves openric-spec Q6 (RFC 7807 error envelope) ahead of the v0.30.0 profile freeze.
- Legacy `RicController.php` admin endpoints (25× `{success:false}` sites) intentionally NOT migrated — out of spec scope.
- Also bundled: `bin/link-crawl.py` — one-shot broken-link crawler for ric.theahg.co.za + openric.org with SMTP digest email to johan@theahg.co.za.

## v0.8.10 — 2026-04-21

- Add openric.org navigation menu to both the static landing (`public/index.html`) and the RiC-CM reference Blade layout (`packages/ahg-ric-model/resources/views/partials/_layout.blade.php`) — sticky top bar with Start here CTA + openric.org dropdown (Spec, Guides, FAQ, Architecture, Conformance, Governance, Discussions, GitHub). Bootstrap JS bundle added to the reference layout so the dropdown toggle works. Note: `vendor/ahg/ric-model` is a copied path dep (`symlink:false`), so after pulling, run `composer install` or `rm -rf vendor/ahg/ric-model && composer install` to sync.

## v0.8.9 — 2026-04-20

- Fix ErrorException on RiC-R relation detail pages where the OWL does not declare a domain or range — OntologyService normalises all optional fields to null in listRelations() and the
  view model reads them with !empty() guards
## v0.8.8 — 2026-04-20

- OpenAPI profile tags — every /api/ric/v1/* operation now carries both its entity-group tag (Agents, Records, …) and its OpenRiC conformance-profile tag (core-discovery,
  authority-context, …). Swagger UI at /api/ric/v1/docs groups endpoints either way; implementers can see at a glance which profile a given endpoint claim covers. Reads inherit profile from entity tag;
  writes → round-trip-editing; meta endpoints (/, /health, /openapi.json, /docs, /conformance/badge) intentionally profile-free.
## v0.8.7 — 2026-04-20

- Conformance badge endpoint at GET /api/ric/v1/conformance/badge — shields.io-compatible JSON; three modes (summary blue, declared brightgreen, not-declared lightgrey); CORS-open +
  5-min cache; documented in OpenAPI; usable immediately by implementers to embed a live badge in their README
## v0.8.6 — 2026-04-20

- Service description at GET /api/ric/v1/ now emits openric_conformance.profiles declaring the six profiles this server serves; openric-spec --profile probe passes cleanly
## v0.8.5 — 2026-04-20

- Add bin/sync-org-readme helper — one command to copy + commit the landing page into the .github repo (never pushes, matching bin/release policy)
## v0.8.4 — 2026-04-20

- Landing page QC — command-order bug, stack-table honesty, peer-project reframing, hyphenation, dated version header
## v0.8.3 — 2026-04-20

- Landing page: Start here (5m/15m on-ramps) + rebalanced framing of OpenRiC vs peer projects
## v0.8.2 — 2026-04-20

- Refresh org landing page to match v0.8 state — reference browser shipped as feature-complete, clarify what's next vs what's shipped
## v0.8.1 — 2026-04-20

- Refresh org landing page to match v0.8 state — reference browser shipped as feature-complete, clarify what's next vs what's shipped
## v0.8.0 — 2026-04-20

- Phases 4–6 — RiC-CM reference browser feature-complete: detail-view polish (scope notes, broader/narrower, inherited-from anchors), expandable hierarchy tree, user guide, final audit
  against plan (10/10 green)
## v0.7.0 — 2026-04-20

- Phase 4 — detail views now render full declared/inherited UX: scope notes + examples + broader/narrower relations, data-inherited-from portability markers, cross-page anchor jumps,
  attribute inherited-by tree
## v0.6.0 — 2026-04-20

- Phase 4 — detail views now render full declared/inherited UX: scope notes + examples + broader/narrower relations, data-inherited-from portability markers, cross-page anchor jumps,
  attribute inherited-by tree
## v0.5.0 — 2026-04-20

- Phase 4 — detail views now render full declared/inherited UX: scope notes + examples + broader/narrower relations, data-inherited-from portability markers, cross-page anchor jumps,
  attribute inherited-by tree
## v0.4.0 — 2026-04-20

- Phases 2+3 — RiC-CM reference browser is now live: versioned URLs, Bootstrap 5 views, Alpine-driven client-side filter, mobile responsive, print CSS, WCAG focus indicators
## v0.3.0 — 2026-04-20

- Phase 1 — load RiC-O v1.1 into Fuseki /openric-model; ship ahg-ric-model with OntologyService + InheritanceResolver (pure PHP, portable)
## v0.2.0 — 2026-04-20

- Phase 0 — decouple OpenRiC from Heratio; fork ahg-core/api/ric; add bin/release and drift log
All notable changes to OpenRiC are recorded here. Versions follow [semver](https://semver.org/). Releases are produced by `./bin/release` — see `README.md`.

## v0.1.0 — 2026-04-09 — genesis

- Initial Laravel 12 scaffold for the OpenRiC service.
- Entity-path redirect routes (`/informationobject/{slug}`, `/actor/{slug}`, `/repository/{slug}`, etc.) with content negotiation: JSON-LD clients get the API URL, browsers redirect to `OPENRIC_FRONTEND_URL`.
- `/thumbnails/` nginx alias.
- Composer deps on `ahg/core`, `ahg/api`, `ahg/ric` (symlinked from Heratio at this stage).
- Commits: `ac47715` (scaffold), `5b9c53e` (redirects + thumbnails).
