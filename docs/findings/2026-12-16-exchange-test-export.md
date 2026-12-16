# Exchange test export: the published graph against spec v0.61.13

Run on 16 December 2026. The whole published graph of the reference service (dataset `openric`, 35,010 triples, exported with a SPARQL CONSTRUCT from the local store) was validated against the specification's shapes (`openric-spec/shapes/openric.shacl.ttl`, v0.61.13) with Jena SHACL 6.3.0. This is the file another system would receive if it took everything we publish.

## Result

Not conformant: 1,225 Violations, 347 Warnings, 575 Info.

| Severity | Count | Check | Cause | Kind |
|---|---|---|---|---|
| Violation | 1,211 | Instantiation must have a title | Digital files are sent with the file name as `rico:identifier` only (`RicSerializationService::getInstantiationsForRecord`). Instantiations made in the RiC editor already send identifier and title. | **Service defect**, fixed in PR #26 |
| Violation | 1 | Rule must have a title | The access restriction rule built from `icip_access_restriction` has a rule type but no title. | **Service defect**, fixed in PR #26 (title from the restriction type) |
| Violation | 11 | Creator must be a Person, CorporateBody or Family | Six actors (for example "The Star (Johannesburg)", "Engelbrecht Family") have no entity type, so the mapping's fallback types them `rico:Agent`, which the creator shape refuses. | **Data** (record the entity type); also a small spec inconsistency between mapping §6.2's fallback and the creator shape, for after the freeze |
| Violation | 2 | Person needs a name (`sh:or`) | Actors 900147 and 910047 have an empty or missing authorised name. | **Data** |
| Warning | 176, 38, 33 | Production without participant, date or result; accumulation without result | As in `2026-12-16-provenance-event-failures.md`. | **Data** |
| Warning | 61, 26 | Parent should be a RecordSet; record should be included in a record set | Records nested under items, or top-level items. | **Data** (arrangement) |
| Warning | 11 | Repository should have an identifier | Repositories without an institution code. | **Data** |
| Warning | 2 | Digital instantiation MIME type; rule type | One file without a valid MIME type; one rule without a type. | **Data** |
| Info | 575 | Digital or analogue not said; repository place and history; rule jurisdiction; function classification and history | Optional detail not recorded. | **Data**, optional |

## What is lost in the exchange

Beyond the shapes, the export carries only what the mapping emits. Fields with no row in mapping §7.1 (publication status, alternative identifiers, name and place access points, the description's own control fields, rights) do not travel; that is after-the-freeze item 16. Unpublished records are withheld by design: nine activities whose only results are drafts arrive with no result.

## Next

Release the two defect fixes, rebuild the graph, and run this check again: the Violations should fall to the 13 caused by data.

## Rerun, 16 December 2026, after v0.18.27

The graph built (dry run) from the service's own database `openric_reference`, after the demo values were added and v0.18.27 fixed the agent references: **0 Violations**, 138 Warnings, 574 Info, against the spec v0.61.13 shapes (from 1,225 Violations this morning). The 11 creator violations left after the demo values were not data: every creator and participant had been written as a bare `rico:Agent` under `/actor/{id}`, because the class lookup used the numeric entity type id against a map keyed by name. v0.18.27 fixes it.
