# Phase 1c acceptance criteria

**Status:** Proposed. Not authorized for implementation.  
**Depends on:** owner decisions in [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md).

These criteria apply only after those decisions are accepted and implementation is authorized.

## Selection

| ID | Criterion |
| --- | --- |
| C1 | Add Work and concern footers open the Canned Job picker from the current repair order. |
| C2 | Search is paginated. The repair order does not load the full library or every line up front. |
| C3 | Search covers title, description, internal note, and line descriptions. |
| C4 | Category filter includes All, Uncategorized, and active Phase 1b categories. |
| C5 | A job in an archived category remains selectable and is labeled with that archived category. Retired jobs do not appear. |
| C6 | Selecting a job does not apply it. |
| C7 | Cancel or close leaves the repair order unchanged. |
| C8 | Catalog-only users cannot open picker search or apply. |

## Preview and apply

| ID | Criterion |
| --- | --- |
| C9 | Preview shows the proposed concern or existing concern, Repair Action title, labor, parts, fees, and notes. |
| C10 | If financial preview is accepted, preview money equals apply money for the same repair order and template version. |
| C11 | Unknown cost is not shown as established zero. Unresolved sell is not shown as a complete price. |
| C12 | Apply creates ordinary repair order records and detaches. Later template edits do not change those records. |
| C13 | Apply to an existing concern adds a Repair Action and does not rewrite that concern’s recommendation status. |
| C14 | Apply without a concern creates a new concern. It does not merge into another concern. |
| C15 | Historical labor remains server-authoritative. |
| C16 | A stale repair order version is rejected with no partial write. |
| C17 | A repeated worksheet idempotency key does not create a second Repair Action. |
| C18 | If stale-template detection is accepted, a changed template version rejects apply and asks for a fresh preview. |

## Financial and lifecycle

| ID | Criterion |
| --- | --- |
| C19 | Apply continues to use `RepairOrderLinePricing`, `LaborAuthority`, and `EstimateTotalsCalculator`. |
| C20 | I0 unknown-cost, unresolved-sell, and customer-document gates still hold after apply. |
| C21 | Apply does not present work, request approval, authorize work, start production, mint a customer token, or send a communication. |
| C22 | Apply does not rewrite an immutable presented commercial revision. If Slice I-A is on the implementation baseline, new work stays unpresented until the deliberate presentation action. |
| C23 | Draft-to-Estimate behavior follows D1c-7 once that decision is accepted. |
| C24 | Oil Service and Testing Package remain separate Add Work actions. |
| C25 | No fixed-price package allocation is introduced. |

## Performance and access

| ID | Criterion |
| --- | --- |
| C26 | Measured search and preview runs are recorded for libraries of about 100, 1,000, and 5,000 jobs. |
| C27 | Empty, no-match, loading, error, and stale-preview states are visible and do not apply a job. |
| C28 | Desktop keyboard use can search, move the result selection, preview, and apply or cancel. |
| C29 | Mobile uses the same picker with touch targets and no horizontal dependence on the desktop list width. |
| C30 | WCAG 2.2 AA is the target. Do not claim conformance without evidence. |

## Out of scope

Save-as, package allocation, inventory, procurement redesign, automatic labor overlap deduction, Staff remediation, Shop Board redesign, Needs Attention, and unrelated lifecycle changes.
