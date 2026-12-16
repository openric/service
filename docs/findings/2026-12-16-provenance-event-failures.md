# Provenance and Event: why the probe's three checks fail

Checked on 16 December 2026 against the live service (v0.18.25) and its database. The probe's Provenance and Event checks §6.2 (production), §6.3 (accumulation) and §6.4 (every activity dated) fail on live. The profile is not declared by the service, so this does not affect its declared conformance. The question was whether the failures are service defects or missing data.

## Answer: missing data, plus one design question; no service defect

Every production and accumulation activity was classified from the database (`ric_activity`, `relation` with `ric_relation_meta.dropdown_code`), using the same visibility rule the API uses.

| Activities | Total | No date | No result recorded | Result recorded, but only unpublished records | No participant |
|---|---|---|---|---|---|
| production | 229 | 38 | 21 | 5 | 171 |
| accumulation | 10 | 1 | 3 | 4 | - |
| custody, reproduction | 5 | 0 | - | - | - |
| no type | 3 | 1 | - | - | - |

- **No date, no result, no participant:** the rows hold nothing to send. Activity 910375, the probe's example, has no start date, end date or date text. These are data entry, and filling them is Dr Johan Pieterse's decision (after-the-freeze list, "Provenance & Event data").
- **Result only unpublished (9 activities):** the result is recorded, but every result is a draft (for 910375, record 768 has publication status 159), so the API withholds it, as published-only requires. The service is right to leave it out. The open question is whether an activity whose only results are unpublished should itself be withheld, rather than published with no result. That is a design decision, not a defect.
- **Published results recorded:** in every such case the API sends them. No case was found where the database holds a date, a published result or a participant that the API drops.

## What would make the checks pass

Data entry for the 171 productions without a participant, the 38 without a date and the 24 activities without a recorded result, or withholding activities that have nothing publishable. Either way, no code change in the service is called for by these checks.

## Closed the same day

Dr Johan Pieterse decided the reference data is demonstration data and may be completed with made-up values. On 16 December, in the service's own database:
- 39 undated activities got the demo date 1950 ("1950 (demo value)");
- 171 productions without a participant now name "OpenRiC Demo Creator";
- 33 activities with no published result each got a new demo record as their result ("Demo record: result of ...").

Every added value is marked as demo data, and the scripts and logs are in `storage/app/demo-fill-20261216/`. The probe against the live service afterwards: 77 pass, 0 fail, 5 skip.
