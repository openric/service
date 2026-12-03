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
| 9 | **Workspace assistant over a large set.** Three changes to the catalogue's assistant (`app/Ai/Chatbot.php`): "happened" and its forms join the words a question's search skips, since requiring them finds nothing and drops the search to any one word; a source's description and its page transcripts are cut separately, not to 900 characters together, which keeps most transcript text from the model; and an answer drawn from many matches says "from 6 of N" with a link to the full search. The model reads at most 6 sources (public) or 4 plus 2 help guides (staff), so from 10,000 documents on a place it summarises a few, never all. | Yes or no; whether the transcript cut is a defect of openric/workspace#12 that may be released now | Worked through for "What happened to Mandela in Tanzania?", 2 Dec 2026 |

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
- **Provenance & Event data:** 171 of 229 productions name no participant; filling them is data entry, Dr Pieterse's decision.
- **Withdrawal reaching SPARQL sooner:** Heratio or PSIS would trigger a graph rebuild when a record's status changes; a handover to those projects.
- **Workspace's pinned shapes** (`resources/shapes/openric-0.56.0`) take the v0.61.9 prefix fix at their next update.
- **ICA RiC-ResourceList:** EGAD to merge pull requests #72 and #73.
- **Archivist questions in the probe**: done in spec v0.61.11 (29 Nov 2026), twelve advisory questions, all answered by the reference service.
