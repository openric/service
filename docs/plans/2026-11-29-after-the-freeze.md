# OpenRiC: work held until the feature freeze is lifted

Dr Johan Pieterse, 29 November 2026. The freeze on Heratio, PSIS and OpenRiC (23 November 2026) allows only defect, security, hardening, conformance and alignment releases. This is the single list of OpenRiC work waiting for it to lift. Each item says where its detail lives. Nothing here is approved for release until Dr Pieterse lifts the freeze and says which comes first.

## Decided, waiting for the freeze

| # | Work | Decided | Detail |
|---|---|---|---|
| 1 | **Persistent identifiers under w3id.org.** New data identifiers minted under `https://w3id.org/openric/`, so they survive a move of the reference service; every `ric.theahg.co.za` identifier already published keeps resolving, by redirect and `owl:sameAs`. Needs: a pull request to `perma-id/w3id.org` registering `/openric/` (a public action, so Dr Pieterse approves it), a rule for which identifiers move, the serializer and graph rebuild changes, a migration note in the spec. | 29 Nov 2026: w3id.org chosen | Prompted by ArCo (Carriero et al., ISWC 2019), whose data identifiers live under w3id.org |
| 2 | **Remove the three deprecated forms.** v0.62.0 warns, v0.63.0 removes `rico:conditionsOfAccess` on a repository, `rico:classification` on a function and the Mandate node on `rico:authorizingMandate`. | 24 Nov 2026 | [2026-11-24-remove-deprecated-forms.md](2026-11-24-remove-deprecated-forms.md) |
| 3 | **openric/spec#79 part 2.** A plain `rico:Agent` accepted as a creator, a CreatorKindShape Info, mapping row 3.2.1 reworded. | Held 25 Nov 2026 | Spec branch `creator-kind-79` |
| 4 | **Record parent by `rico:isOrWasPartOf`: deprecate it.** The service's graph edges and the subgraph fixtures move to `rico:isOrWasIncludedIn`; from v0.18.16 every record already writes `rico:isOrWasIncludedIn` and `rico:isDirectlyIncludedIn`. | Held 25 Nov 2026 | Goes with item 2 |

## Proposed, needing a decision

| # | Work | Decision needed | Detail |
|---|---|---|---|
| 5 | **openric/spec#78.** A domain Warning on `rico:hasDocumentaryFormType` and a mapping note on record set genre. | Whether it fits the freeze at all | Issue #78 |
| 6 | **SPARQL agreeing with the API as a SHOULD.** The probe's advisory check (spec v0.61.6) becomes a requirement of the SPARQL Access profile. | Change control: a new requirement | Spec v0.61.6 status note |
| 7 | **A status on each profile** (alpha, beta, stable), set by how much internal and outside testing it has passed, beside its version. | Yes or no | ArCo's module status |
| 8 | **Testing kept apart from design.** Test data and checks written by someone other than the author of the shapes, with deliberate faults ("error provocation"). The sample data of Kuboyama's *Records in Contexts: An Introduction* found two faults on 29 Nov 2026. | Who | ArCo; Kuboyama test of 29 Nov 2026 |
| 9 | **Workspace assistant: better answers over large collections, one phase.** The assistant (`app/Ai/Chatbot.php`) is simple retrieval-augmented generation: one vector per record (its first 6,000 characters, `app/Search/Meaning.php`), the question searched word for word, and at most 6 sources (public) or 4 plus 2 help guides (staff) of 900 characters each reach the model, so from 10,000 documents on a place it summarises a few, never all. Four parts, built together: (a) **Say how much there is**: each answer says "from 12 of 312 matching records", with links to the full search and facets by decade and series. (b) **Passage RAG**: descriptions and page transcripts indexed as passages of 300 to 500 words, each with its own vector, record and page; the best 50 by words and meaning reranked behind the gateway, the best 12 to 15 given to the model and cited to the page. This replaces the 900-character cut, which today keeps most transcript text from the model, and the skip-word gap ("happened" is searched for). (c) **Query rewriting through the authorities**: the question's names found in authority records and places and searched with their other and historical names (Mandela: Madiba, Rolihlahla; Tanzania: Tanganyika, Zanzibar, Dar es Salaam), building on the vocabulary expansion step. (d) **Graph RAG**: the resolved entities asked of the RiC graph (records with the person as subject, creator or agent and the place as place, with dates), giving a complete, counted set and an answer as a dated timeline with a citation per event; where relations are not catalogued it falls back to (b). Later and separate: a background research brief that reads every match in batches on the local model; a larger model and context (qwen3.6:27b on .76). | Yes or no to the phase; meanwhile, whether to cut transcripts separately now as a defect of openric/workspace#12 (held: the gateway's context for qwen3:8b is unknown) | Worked through for "What happened to Mandela in Tanzania?", 2 Dec 2026; options emailed 3 Dec 2026 |
| 10 | **Workspace: show what is recorded but never shown.** Recorded, with no screen that shows it: the place a requested record now stands; who classified a record, marked it endangered, gave it its disposal class, deprecated it, exported a project or last updated a triage; who received a transfer to the National Archives of Zimbabwe; the copy a published submission file became; the file a reproduction item was ordered from. The form that returns material to storage never asks for its condition on return, though the Workspace can keep it, and the staff member of a request queue can be neither set nor seen. | Yes or no to the rest, after the freeze. Equipment condition on return and who handed material over were approved and built on 14 Dec 2026 | Orphan code audit, 14 Dec 2026 |
| 11 | **Service: a backup of its own data**, once that is separated from Heratio. The 88 empty `ahg:*` commands copied from Heratio were removed on 14 Dec 2026 (approved by Dr Pieterse): archive functions belong to the Workspace, and this service only shows the standard working. | With the split from Heratio (2026-12-05 plan) | openric/service#21 |
| 13 | **Workspace: the three archive functions of Heratio it lacks**: export and import of an institution's own field definitions, and a warning when a community's consent is about to end. | Decided 14 Dec 2026, after the freeze. The Workspace's scope, in his words: "ultimately should be Heratio without the GLAM/DAM and only be Archive" | openric/workspace/issues/19 |
| 14 | **Workspace: condition reports** on a unit of description or an instantiation, after Heratio's `ahg-condition`. | Decided 14 Dec 2026, after the freeze. Loans and the valuation of accessions stay as they are | openric/workspace#20 |
| 12 | **Service: retry failed webhook deliveries.** `WebhookService::processRetries` works but nothing calls it, and `ahg:webhook-retry` is one of the empty commands, so a delivery that fails is never tried again. No webhook is registered today. | **Done** 14 Dec 2026: the command works and runs every minute | Orphan code audit, 14 Dec 2026 |

## Released with the freeze waived

- **Three Workspace functions that had no screen** (14 Dec 2026, freeze waived by Dr Pieterse: "fix them now"): a synchronised vocabulary can be changed, another authority record or place is found by name when resolving a name, and an institution gives its own terms for the scan for personal information. Built, waiting for a release.
- **Audit follow-up** (5 Dec 2026, freeze set aside by Dr Pieterse): the service's packages updated (80 advisories to none) with a weekly CI audit, its own shapes given the openric/spec#80 fixes and the missing openricx prefix; openric.org's outside scripts pinned with integrity hashes, a privacy page, dead links fixed; the Workspace's CSP, security.txt, SPARQL at the API address with its dataset description, spec 0.61.13 and its shapes (Workspace v0.0.180).
- **Workspace theme switch** (4 Dec 2026). A Theme menu at the foot of every page: Automatic (as the device), Light, Dark, kept in the browser. Dr Pieterse waived the freeze for this one item on 4 Dec 2026; it goes out as the next Workspace patch with his approval of the release command.

## Feature ideas, not planned

From the daily plan (`~/.local/state/ahg-world-plan/openric/plan.md`), none approved:

- An "implement OpenRiC in your own system" guide.
- A CALM-to-RiC migration path, ahead of Axiell CALM's end-2027 date.
- A receiver's report of data it could not use, as discussed on the RiC users list.
- RDF or Turtle import in the reference service, with the one-way sync limit stated.
- An outside review of the ISAD(G) to RiC-O mapping.
- Moving Heratio onto the OpenRiC HTTP API, so a fix lands once.

## Not blocked by the freeze, but waiting on someone else

- **RiC-O 1.2 readiness** (`rico:hasOrHadActivityOfType`, openric/service#12): when ICA releases it.
- **RiC-O 1.2 language terms** (ICA-EGAD/RiC-O#185, from issue #146; merged into next-version on 4 Dec 2026, approved by Florence Clavaud with French and Spanish labels): 23 terms, among them `rico:hasOrHadMainLanguage` and its record-set forms, a `rico:AgentLanguageRelation` with a role, a `rico:LanguageUsageType` vocabulary, and a language or language usage as the context of a creation, performance or appellation relation. When ICA releases them: the spec's mapping and SHACL, the service, then the Workspace (a main language among a description's languages; a person's or body's languages with how they used them). Agent roles in the same release: a performance relation's role goes out as `rico:performanceWithRole`, a creation's as `rico:creationWithRole`; `openricx:relationHasAgentRole` stays only for relations RiC-O gives no role property (an event relation, say), declared a sub-property of `rico:relationHasContext` as RiC-O's own are, and the `owl:equivalentProperty` binding the extension promised is dropped, since RiC-O 1.2 adds no generic role property; the extension's line making `rico:creationWithRole` a sub-property of ours comes out.
- **Provenance & Event data:** 171 of 229 productions name no participant; filling them is data entry, Dr Pieterse's decision.
- **Withdrawal reaching SPARQL sooner:** Heratio or PSIS would trigger a graph rebuild when a record's status changes; a handover to those projects.
- **Archivist questions in the probe**: done in spec v0.61.11 (29 Nov 2026), twelve advisory questions, all answered by the reference service.
