# Competitor notes: Mnemian, Garance, docuteam context

Read on 16 December 2026 from public pages only (web search and page fetch, no scraping). Each claim carries its source. Where a page does not say something, this note says so rather than guessing.

## Mnemian (Imagiz, supported by Artefactual)

- State: "In Development". mnemian.net calls it "an open-source software system in active development", moving "from prototype to production-ready". The Artefactual post calls it "a prototype". Source: https://mnemian.net/ and https://www.artefactual.com/post/mnemian-what-s-mnew
- What it does: pulls ISAD-compliant records from AtoM and turns them into connected RiC elements, for archivists to enrich further. It "can publish this to a linked-data endpoint for remote access if needed". Source: same.
- Not stated on either page: a licence, SPARQL, SHACL validation, or a RiC-O version.
- Dates: update session 13 January 2026; mapping workshop 28 January 2026; newest diary entry 2 March 2026. No dated roadmap ("in progress"). The mappings live in github.com/IMAGIZ/mnemian-docs (not read).
- AtoM itself stays on 2.10.2 (24 August 2026, a security release); RiC is not a core AtoM feature. Source: https://groups.google.com/g/ica-atom-users/c/sB9gVPkbegA

How we differ: OpenRiC is released and running in production, publishes a SPARQL endpoint, validates against published SHACL shapes, declares RiC-O 1.1 and a spec version, and passes a scheduled check against production. Mnemian publishes none of that yet. Its strength is the AtoM user base and Artefactual's backing; the AtoM-to-RiC mappings are where we should compare notes when they are public.

## Garance (Archives nationales de France)

- Version 2.0 of the graph "has been available since October 15, 2026", downloadable from GitHub release 2.0 (ArchivesNationalesFR/Referentiels). The same page later says the web version is version 1; the page does not resolve this. Source: https://rdf.archives-nationales.culture.gouv.fr/garance/pages/en/project
- RiC-O 1.1 with a small extension (ArchivesNationalesFR/ontology), plus SKOS.
- Content: authority data, not finding aids. About 16,000 agents (more than 4,000 Wikidata equivalences), places and 13 vocabularies.
- Access: SPARQL (QLever), dereferenceable URIs with content negotiation, per-entity RDF, CSV and EAC-CPF. No other API is described. Source: https://rdf.archives-nationales.culture.gouv.fr/garance/pages/en/sparql
- Software: site source github.com/sparna-git/garance; RiC-O Converter 3.0.0. No licence named on the page.
- Planned "before the end of 2026": SHACL profile documentation and a Sparnatural advanced search. Not stated whether done.

How we differ: Garance is one institution's authority data published as a graph; OpenRiC is a specification plus a reference service any institution can run, covering records as well as agents. Garance is the strongest published RiC-O 1.1 graph and a natural reference for our agent and place modelling. Its SHACL profiles, once published, are worth comparing with ours.

## docuteam context (docuteam AG)

- Data model "based on the RiC standard"; export to RDF (Turtle and N-Triples), EAD and CSV. Source: https://docs.docuteam.ch/context/features
- Not stated: storage as RiC-O RDF, SPARQL, a RiC-O version, or a licence. The site is docuteam AG's and the product has commercial customers.
- Latest release 1.18, "Available since: December 2026". 2026 RiC-related changes: relations that differ only by relator (1.15); a new hasRecord relation and the relators accumulator and accessionDonor (1.17); a locationOfOriginalsNote property (1.18). The release notes do not mention RiC-O, RDF or SPARQL. Source: https://docs.docuteam.ch/context/releases

How we differ: docuteam context is a commercial archive system with RiC as its internal model and RDF as an export. OpenRiC is open and graph-native, with a public query endpoint and a conformance check. docuteam sits on the ICA expert group, which gives it standing that we lack.

### Mnemian's AtoM-to-RiC mapping compared with ours

Read from github.com/IMAGIZ/mnemian-docs (41 field files and an overview; last pushed 4 December 2025; no licence file). It targets RiC-O 1.1, as we do. Compared with our spec's mapping.md:

- **Levels.** Mnemian maps Record group, Class and File to `rico:Record`, yet types them with `rico:RecordSetType` File. A record set type on a Record is a mismatch; RiC treats a file as a record set. Our §6.1 maps file to `rico:RecordSet` and item to `rico:Record`. Its overview also lists Series and Subseries under RecordSet and again under the heading for Record.
- **Hierarchy.** Mnemian writes `rico:hasOrHadPart` / `rico:isOrWasPartOf` between a record set and its records, and `rico:hasOrHadConstituent` below that. We write `rico:isOrWasIncludedIn` with `rico:isDirectlyIncludedIn` (inverse `rico:includesOrIncluded`), the RiC-O 1.1 inclusion family that the RiC-O Converter also uses in its direct form.
- **Instantiations.** Mnemian states that every record resource MUST have at least one instantiation and always creates one for the AtoM description itself. RiC-O 1.1 does not require an instantiation. Treating the catalogue entry as an instantiation of the records mixes up the description with the thing described.
- **Machine guessing.** Mnemian decides physical or digital carrier, and the agent class (person, corporate body, family, group, mechanism), from keywords and a language model reading the title and scope. We take the agent class from the ISAAR type of entity and never guess.
- **Literals.** Mnemian puts titles and names in `rico:Title` / `rico:Name` entities with `rico:textualValue`; we write `rico:title` and `rico:name` literals as the primary form (spec v0.61.10). Both are valid RiC-O 1.1; theirs is heavier to query.
- **Terms not in RiC-O 1.1.** Checked against the RiC-O 1.1 RDF: Mnemian uses `rico:carrierType` (nine field pages; RiC-O has `rico:hasCarrierType`), `rico:AgentToRecordResourceRelation`, `rico:hasOrHadDate` and `rico:value`, none of which exist in 1.1.
- **Where they go further.** Mnemian covers all 41 AtoM fields one by one, including rights, events and identifiers with types. That is a good checklist for us; our §7 tables cover ISAD(G), ISAAR, ISDIAH and ISDF by element instead.

## Gaps for us

- Our mapping §7.1 lacks rows for some AtoM fields (publication status, alternative identifiers, name and place access points, the description's own control fields, rights). PSIS's RiC extractor already covers several of them, partly with non-1.1 terms. Held as item 16 on the after-the-freeze list.
- Nobody of the three publishes a conformance verdict against a declared specification. That remains our clearest difference.
