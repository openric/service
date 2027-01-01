# Handover to heratio-dev and archive: export findings and the old forms (26 November 2026)

Status: sent to heratio-dev on 26 November 2026, at Dr Johan Pieterse's request, from the OpenRiC session. No archive session was running, so the PSIS questions went to the Video series creation session, which works on the PSIS plugins, also at his request. Nothing here changes Heratio or PSIS. heratio-dev owns Heratio's code, and archive owns PSIS. Any production release stays with Dr Johan Pieterse's approval.

Read on heratio-dev at `fe929b902` (v1.167.11), `packages/ahg-ric`, on 26 November 2026. Every finding below comes from reading code. None has been reproduced on a running Heratio or PSIS site.

## 1. The record-set export (daily plan objective 2)

### 1a. The export leaves out a record's restrictions (security; confirm first)

- `LinkedDataApiController.php:242` adds the ISCAP step (`addIscapCompliance`: security classification, access restrictions, personal-data flag) to a single record. Line 147 does the same for an agent.
- `exportRecordSet` (line 262, which calls the serializer at line 288) does not. Neither does `RicSerializationService::exportRecordSet` (line 913).
- **Risk:** if confirmed, a client that exports a record set can't tell that some of its records are classified or restricted.
- **The OpenRiC fix (service v0.18.5, commit `b8cd045`):**
  - `exportRecordSet` runs `addIscapCompliance` on the record set and on each descendant inside `getAllDescendants`;
  - the security-classification query got a `Schema::hasTable` guard, like the other two lookups;
  - the test is `IscapComplianceTest::test_a_record_sets_export_carries_them_on_the_root_and_its_descendants`.
- **To confirm on dev:** pick a published record set whose record, or one of whose descendants, has a classification or an `icip_access_restriction` row. Compare `/api/ric/v1/records/{slug}` with `/api/ric/v1/records/{slug}/export`. If the export lacks `rico:isOrWasRegulatedBy`, the finding stands.

### 1b. The descendants are looked up by slug, not id (defect; openric/service#19)

- `getAllDescendants` (line 1132) reads each child's id back from its `@id` (`extractIdFromUri`). That `@id` ends in the slug, so every child comes out as "Information Object not found". A slug that starts with digits gives another record instead. Heratio fixed this in v1.167.12; advisory GHSA-2q8c-5f88-vghq, published 27 November 2026.
- The same file has the converter defect from #19: Turtle and RDF/XML drop nested nodes and datatypes.
- **The OpenRiC fix (service v0.18.3, commit `0708699`):**
  - take the child ids from `information_object.parent_id`, ordered by `lft`, and skip error nodes;
  - port `JsonLdConverter` from the same commit;
  - tests: `ExportTreeAndRootRepositoryTest`, and `JsonLdConverterTest`, which compares against rdflib.
- **To confirm on dev:** export a record set that has children. If the `@graph` holds error nodes, or no descendants, the finding stands.

### 1c. Fixed in OpenRiC since, not checked in Heratio (look while you are in the file)

- **v0.18.6:** the `/ric-api` graph viewer routes had no visibility filter.
- **v0.18.7:** the `/admin/ric` pages required no sign-in inside the app. Heratio may already sign these in through its own middleware; please say.
- **v0.18.8:** `/id/{kind}/{id}` sent browsers to pages that answer 404, and redirected a draft to a URL naming its slug.

Each is in OpenRiC's `docs/drift-log.md` with its direction, `openric→heratio`.

**PSIS (archive):** say whether the PSIS RiC export (`/ricManage/export/{id}`) carries the record's classification and restrictions, and whether any of 1a to 1c applies to it.

## 2. The old forms before their removal (daily plan objective 3, K-9)

Spec v0.61.0 deprecated three forms, which are removed in v0.63.0 after the freeze. OpenRiC's `docs/plans/2026-11-24-remove-deprecated-forms.md` has the plan. Before then we need to know whether Heratio or PSIS **sends** or **reads** them.

| Form | Heratio sends it? (from code) | Question for heratio-dev | Question for archive |
|---|---|---|---|
| `rico:conditionsOfAccess` on a repository (D-1) | Yes: `RicSerializationService.php:519`. Line 197, on a record, is correct and stays | Does any Heratio code read it from OpenRiC output? Will you move the repository to `rico:isOrWasRegulatedBy` a `rico:Rule` of type access-rule, with the text in `rico:generalDescription`? | Does PSIS send or read it? |
| `rico:classification` on a function (D-2) | Not found in `RicSerializationService.php` | Does any Heratio code send or read it? | Does PSIS send or read it? |
| A Mandate node on `rico:authorizingMandate` (D-3) | Heratio sends a Mandate node on `rico:hasMandate` (line 391, built at 1193 and 1200). That property is not in RiC-O 1.1, so it is a separate question from D-3 | Does any code read `rico:authorizingMandate` as a node? Will `rico:hasMandate` move to `rico:authorizedBy`? | Does PSIS send or read either? |

: The three deprecated forms and the open questions

**Also wanted from heratio-dev:** the list of Heratio's RiC write and delete routes, `packages/ahg-ric/routes/api.php` from line 168. Any write path that accepts the old forms must keep accepting them until v0.63.0.

**My own search was incomplete.** A search of all of heratio-dev's packages for readers of these forms timed out. So "no reader found" isn't established, and that's the question.

## 3. Update of 21 December 2026: the old forms are gone from the specification

Spec v0.63.0 (18 December 2026) removed the three forms. A server that still sends one now fails with a Violation, where v0.62.0 only warned. Read again on heratio-dev at `3b1a07efc` (v1.178.1); line numbers are in the serializer named in section 1. This is from reading the code, not from a running site.

### 3a. `rico:conditionsOfAccess` on a repository (still sent)

- **Where:** line 522. Line 200, on a record, is correct and stays.
- **What fails:** `:ConditionsOfAccessDomainShape` in `shapes/openric.shacl.ttl` (v0.63.0, line 574), severity Violation: "rico:conditionsOfAccess applies to a Record Resource or Instantiation".
- **The form to send:** `rico:isOrWasRegulatedBy` a `rico:Rule` of type access-rule, with the text in `rico:generalDescription`. OpenRiC's own `serializeRepository` is the example.

### 3b. A creator's class is never found (still present)

- **Where:** `getCreatorsForRecord`, line 1052. It looks up `$actor->entity_type_id`, a number, in `$actorTypeToRic` (line 72), whose keys are names such as "corporate body". Nothing matches, so every creator goes out as a bare `rico:Agent`.
- **The agent's own page is not affected:** line 344 looks up the type's name.
- **The OpenRiC fix (service v0.18.27):** `agentReference()` gives the class (Person, CorporateBody or Family) and the slug address, and is used for creators, participants and function agents alike.

### 3c. `rico:hasMandate` on an agent (still sent)

Line 394. The property is not in RiC-O 1.1. The question of 26 November stands: will it move to `rico:authorizedBy`?

**Done when:** a repository and a record with a creator from heratio-dev pass the v0.63.0 shapes. heratio-dev owns the change and its release.

### 3d. Heratio's answer, 21 December 2026

All three findings are confirmed; nothing is changed or released yet.

- **3a:** by reading the code only, because no repository on dev has access text.
- **3b:** on dev's API. The agents of a function have the same fault.
- **3c:** on dev's API. The plan is `rico:authorizedBy` with a `rico:Mandate` node.
- **Also found by them with the v0.63.0 shapes:** instantiations without a title or any type, carrier or MIME property, and an agent's place without a name. By comparing text, about 70 `rico:` names in the serializer are not in RiC-O 1.1.

The term list they asked for is `audit/ric-o-1.1-audit.md` in openric/spec; where it differs from `spec/mapping.md`, the mapping wins. Changing the 70 names alters what readers of Heratio's API receive, so it waits for a decision there.

### 3e. Released in Heratio v1.178.3, 21 December 2026

Reported by the Heratio session: 3a, 3b and 3c are released (commit dfeed4c5c) and live on heratio.org. OpenRiC has not checked it separately.

- **Their check:** heratio.org against the v0.63.0 shapes. 24 records and 12 agents sampled gave no Violation; 3 of 4 repositories passed, and the fourth has no name in the data, which Heratio will correct.
- **3b** was seen live: creators go out as `rico:CorporateBody` where the type is known.
- **3a and 3c** rest on a test and on dev, because no sampled repository had access text and no sampled agent had a mandate.
- **Test:** `test_agents_repositories_and_files_use_the_current_forms` in `packages/ahg-ric/tests/Feature/RicShaclConformanceTest.php`. **Help:** a table of old and new names in `docs/help/shacl-validation-howto.md`.

Still open there: the roughly 70 older names. OpenRiC's guidance, given the same day: send only the RiC-O 1.1 names and publish the table as a migration note, go on reading the old ones on import, keep `openricx:Function` with `rico:hasActivityType` for functions, and run `conformance/probe.sh` from openric/spec with the profiles Heratio declares.

## What comes back to OpenRiC

For each of 1a, 1b and 1c: confirmed and fixed (the commit, the tests and any help change), or refuted (the evidence). For section 2: an answer per form from each of heratio-dev and archive. OpenRiC records the answers in the drift log and in the removal plan's "Before v0.63.0" section.

### 3f. OpenRiC's own check, 23 December 2026

OpenRiC probed heratio.org read-only with `conformance/probe.sh` from spec main at v0.63.0 (commit 5e21414), with `pyshacl` installed, so the SHACL checks ran rather than being skipped. The run gave 37 passed, 25 failed and 18 skipped.

- **The three findings (3a, 3b, 3c): closed on what the probe can see.** The records, agents and repositories that `GET /records`, `/agents` and `/repositories` list pass the Core Discovery shapes with no violation. As in 3e, access text and mandates did not appear in the sample, so 3a and 3c still rest on Heratio's test.
- **Most failures are not these findings.** `GET /api/ric/v1/` on heratio.org declares no `openric_conformance` block, so it claims no OpenRiC profile and no spec version. The failed checks are the API contract: list envelopes (`openric:total`), the error and record schemas, `@id` dereferencing, the export endpoints, OAI `rico_ld` wrapping, and Provenance and Event shapes. They only count if Heratio decides to claim a profile.
- **New for heratio-dev: graph identifiers use the old host.** Graph nodes name `https://ric.theahg.co.za/ric/...` (for example `/ric/place/912324`, `/ric/recordset/553`). That host only redirects since 17 December. Invariant 7 (the root is the seed's API `@id`) and invariant 5 (node types such as `QubitFeedback` and `QubitRequestToPublish` that are not RiC-O or OpenRiC classes) fail for that reason. This is Heratio's to decide and fix.

Passed to heratio-dev on 23 December 2026. OpenRiC makes no change.

### 3g. OpenRiC's check at specification v0.64.0, 28 December 2026

OpenRiC probed heratio.org again, read-only, with `conformance/probe.sh` from spec main at v0.64.0 (commit f3f6024) and `pyshacl` installed. The run gave 35 passed, 26 failed and 19 skipped ([result](2026-12-28-heratio-probe-v0.64.0.json)), against 37, 25 and 18 on 23 December.

- **The three findings (3a, 3b, 3c) stay closed on what the probe can see.** `shacl core-discovery: the entities above` passes.
- **New for heratio-dev: a listed record that does not resolve.** The first item of `GET /api/ric/v1/records` is `https://heratio.org/informationobject/kc4x-45tz-em84` (identifier `dem001`, `rico:title` null). `GET /api/ric/v1/records/kc4x-45tz-em84` answers 404 `{"error":"Record not found"}`, and so does its page. The list offers what the record route will not serve: a draft or deleted description in the list, or a list that reads differently from the record route. The other records checked (`title-of-object`, `duck-duck-go`) resolve. This is the one check that moved from pass to fail.
- **Unchanged since 23 December:** no `openric_conformance` block in `GET /`, list envelopes in `ric:total` / `ric:items` rather than `openric:total`, the error and record schemas, `@id` dereferencing, the export endpoints (404), OAI `rico_ld` wrapping, the production, accumulation and DateRange checks, and graph identifiers under `https://ric.theahg.co.za/ric/...`, which fail invariants 5 and 7. They count only if Heratio claims a profile.

Passed to Heratio on 28 December 2026. OpenRiC makes no change.

Fixed the same day in Heratio v1.182.36: kc4x-45tz-em84 is the synthetic root description (information_object 1). The record route already refused it, and the list's published filter now leaves it out too. Checked by OpenRiC: `ric:total` 590, first item `title-of-object`.

### 3h. Closing list, 29 December 2026

OpenRiC probed heratio.org again after Heratio v1.182.36, read-only, with spec main at v0.64.0 (commit f3f6024) and `pyshacl`. The run gave 41 passed, 21 failed and 19 skipped ([result](2026-12-29-heratio-probe-v0.64.0.json)), against 35, 26 and 19 on 28 December. The root-record fix cleared five more checks than the one it was made for: the record route, the record schema, OAI GetRecord in both formats (the OAI list no longer starts with the root, `oai:heratio.org:1`) and the export routes. Each remaining failure is listed below with its owner.

**Heratio defects (heratio-dev), whether or not Heratio claims a profile: 7 checks**

- Listed `@id`s do not resolve: `https://heratio.org/informationobject/title-of-object` and `https://heratio.org/actor/pieterse-fonds` answer 404. `https://heratio.org/repository/the-archive-and-heritage-group` answers 200 with a page, but has no JSON with an `@id` (3 checks).
- Graph identifiers are under `https://ric.theahg.co.za/ric/...`, a host that has only redirected since 17 December, so the graph root is not the seed's API `@id` and a node does not dereference to itself (invariant 7, 2 checks).
- The graph carries AtoM's internal classes `QubitFeedback`, `QubitRequestToPublish` and `QubitRights` as node types, which are neither RiC-O nor OpenRiC classes (invariant 5, 1 check).
- `GET /records/{key}/export` gives different triple sets in its three formats: the RDF/XML holds 5 triples, fewer than the JSON-LD and Turtle (1 check, new now the route answers).

**Heratio data, for Dr Johan Pieterse to decide: 3 checks**

- Productions without a participant or a DateRange, accumulations without a DateRange, and activities without a DateRange (§6.2-§6.4, for example activities 910375 and 910441). Whether to supply participants and dates is the open decision in the OpenRiC plan.

**Only if Heratio claims an OpenRiC profile (heratio-dev's choice): 11 checks**

- No `openric_conformance` block in `GET /api/ric/v1/` (1).
- The list envelope uses `ric:total` and `ric:items`, not `openric:total` and `openric:items`, on records, agents, repositories and functions (4 shape and 3 schema checks).
- An unknown record answers `{"error": ...}`, not a problem document with `type` (1); a missing record's export answers 404 without one (1).
- OAI `rico_ld` records are not wrapped as `<metadata><rico:Record><openricx:jsonld>` (Export-Only 3.1, 1).

**OpenRiC's probe or specification: none.** No failure traced back to the probe or the shapes.

Passed to heratio-dev on 29 December 2026. OpenRiC makes no change.

### 3i. State of the 7 defects, 1 January 2027

OpenRiC probed heratio.org again, read-only, with spec main at v0.64.0 (commit 789d4e4, probe unchanged since c24fde8) and `pyshacl`. The run gave 47 passed, 16 failed and 18 skipped ([result](2027-01-01-heratio-probe-v0.64.0.json)), against 41, 21 and 19 on 29 December.

**Of the 7 Heratio defects, 5 are fixed and 2 still fail:**

- Fixed: listed `@id`s now dereference to themselves for a record, an agent and a repository (3 checks), and a record's `@id` opens in a browser.
- Fixed: the graph root is the seed's API `@id` (invariant 7, 1 of 2 checks). Graph identifiers are now under `https://heratio.org/ric/...`, no longer under the redirecting host.
- Fixed: `GET /records/{key}/export` gives one triple set in its three formats.
- Still failing, new cause: a graph node does not dereference to itself (invariant 7). `https://heratio.org/ric/recordset/553` answers 303 to `https://heratio.org/api/ric/v1/records/title-of-object`, whose `@id` is `https://heratio.org/ric/informationobject/title-of-object`: the graph and the record name the same unit by two different IRIs.
- Still failing, new cause: node types (invariant 5). AtoM's `Qubit*` classes are gone, but types are now bare names (`Place`, `RecordSet`, `Activity`, `Instantiation`, `CorporateBody`, `Person`) where Graph Primitives §3.2 requires the `rico:` prefix (`rico:Person`).

**Unchanged:** the 3 data checks for Dr Johan Pieterse (§6.2-§6.4, activities 910375 and 910441), and the 11 that count only if Heratio claims a profile.

**OpenRiC's probe or specification: none.**

Passed to heratio-dev on 1 January 2027. OpenRiC makes no change.
