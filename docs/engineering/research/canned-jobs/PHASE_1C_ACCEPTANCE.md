# Phase 1c acceptance criteria

**Status:** Proposed. Not authorized for implementation.  
**Depends on:** owner approval of the recommendations in [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md).

These criteria apply only after those decisions are accepted and implementation is authorized. They describe the recommended contract. They are not an acceptance of those decisions.

## Selection

| ID | Criterion |
| --- | --- |
| C1 | Add Work and concern footers open the Canned Job picker from the current repair order. |
| C2 | Search is paginated. The repair order does not load the full library or every line up front. Search rows are summaries. Preview loads one job. |
| C3 | Search covers title, description, internal note, and line descriptions. |
| C4 | Category filter includes All, Uncategorized, and Phase 1b categories, including archived categories that still exist. |
| C5 | An unknown, invalid, or unavailable category filter returns an explicit filter state and does not return the All result set. |
| C6 | A job in an archived category remains selectable and is labeled with that archived category. Retired jobs do not appear. |
| C7 | Selecting a job does not apply it. |
| C8 | Cancel or close leaves the repair order unchanged. |
| C9 | Catalog-only users cannot open picker search, preview, or apply. |

## Preview and apply

| ID | Criterion |
| --- | --- |
| C10 | Structural preview shows the proposed concern or existing concern, Repair Action title, customer-facing description, labor, hours, parts, quantities, fees, and notes. It does not show resolved repair-order dollars. |
| C11 | Unknown cost is not shown as established zero. Unresolved sell is not shown as a complete price. A null template fee price is not described as unresolved sell, because current apply stores that fee as zero. |
| C12 | Apply creates ordinary repair order records and detaches. Later template edits do not change those records. |
| C13 | Apply to an existing concern adds a Repair Action and does not rewrite that concern’s recommendation status. |
| C14 | Apply without a concern creates a new concern. It does not merge into another concern. |
| C15 | Historical labor remains server-authoritative. |
| C16 | A stale repair order version is rejected with no partial write. |
| C17 | A repeated worksheet idempotency key does not create a second Repair Action. Idempotency replay is not treated as a duplicate-job warning. |
| C18 | Apply rejects a preview whose fingerprint or `lock_version` no longer matches the locked template and lines. The repair order is unchanged. |
| C19 | A line-only edit that does not advance `lock_version` still rejects apply when the fingerprint differs. |
| C20 | Retirement after preview rejects apply even if `lock_version` is unchanged. |
| C21 | If the same Canned Job still has a Repair Action on this repair order, apply without confirmation writes nothing. Explicit confirmation allows a second independent Repair Action. |
| C22 | Removing that Repair Action, or moving its concern to another repair order, clears the duplicate warning on this repair order. |

## Financial and lifecycle

| ID | Criterion |
| --- | --- |
| C23 | Apply continues to use `RepairOrderLinePricing`, `LaborAuthority`, and `EstimateTotalsCalculator`. |
| C24 | I0 unknown-cost, unresolved-sell, and customer-document gates still hold after apply. |
| C25 | Apply does not present work, request approval, authorize work, start production, mint a customer token, or send a communication. |
| C26 | Apply does not rewrite an immutable presented commercial revision. If Slice I-A is on the implementation baseline, newly applied recommended work stays hidden on an existing customer token until the deliberate presentation action. |
| C27 | Draft-to-Estimate behavior follows D1c-7 once that decision is accepted. Until then, implementation does not change the current transition. |
| C28 | Oil Service and Testing Package remain separate Add Work actions. |
| C29 | No fixed-price package allocation is introduced. |

## Performance and access

| ID | Criterion |
| --- | --- |
| C30 | Measured search and preview runs are recorded for libraries of about 100, 1,000, and 5,000 jobs. |
| C31 | Empty, no-match, invalid-filter, loading, error, and stale-preview states are visible and do not apply a job. |
| C32 | Desktop keyboard use can search, move the result selection, preview, confirm a duplicate when required, and apply or cancel. |
| C33 | Mobile uses the same picker with touch targets and no horizontal dependence on the desktop list width. |
| C34 | WCAG 2.2 AA is the target. Do not claim conformance without evidence. |

## Desktop and mobile acceptance matrix

| Check | Desktop | Mobile |
| --- | --- | --- |
| Open from Add Work | Workspace modal, search focused | Same modal, stacked |
| Open from a concern footer | Preview names that concern | Same destination text |
| Search and category filter | Keyboard and pointer | Touch, category select |
| Invalid category filter | Explicit unavailable state, no All results | Same state |
| Select without apply | Preview only, repair order unchanged | Same |
| Structural preview | Labor, parts, fees, notes, incomplete pricing | Same content, single column |
| Historical labor review | Existing confirmation before apply | Same control, usable by touch |
| Duplicate warning | Named existing Repair Action, confirm required | Same warning and confirm |
| Stale preview | Apply rejected, refresh required | Same |
| Cancel | No repair order change | Same |
| Apply | One Repair Action, worksheet edit after | Same |
| Empty, no match, error | Visible, no apply | Same |

## Stop conditions

Stop and do not implement if any of these is true:

- Owner decisions in this packet are not explicitly approved.
- The change replaces `ApplyWorkTemplateAction` or creates a second pricing path.
- Stale-preview rejection depends only on `lock_version`.
- An invalid category filter falls back to All.
- Structural preview promises repair-order dollars.
- Apply presents work, mints a customer token, sends a communication, or rewrites a presented commercial revision.
- The work edits Slice I-A, PR #386, Issue #388, Staff Management, or hosted pins.

## Out of scope

Save-as, package allocation, inventory, procurement redesign, automatic labor overlap deduction, Staff remediation, Shop Board redesign, Needs Attention, and unrelated lifecycle changes.
