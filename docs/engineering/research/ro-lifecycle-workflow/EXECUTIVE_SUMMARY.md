# Executive summary

Final architecture brief for ARK repair-order lifecycle, Estimates workspace, production Shop Board, authorization, and customer portal.

## Question

How should ARK present and enforce the repair-order visit from estimate through commercial close, for shops ranging from a mobile mechanic to a multi-role facility, without sacrificing financial integrity or historical accuracy?

## Answer

Keep one lifecycle authority. Collapse user-facing RO stages to four primary states: Estimates, Work in Progress, Completed, Closed. Those states are not Kanban columns.

Advisors work a dedicated full-width Estimates workspace. Production staff work a four-column Shop Board: Waiting Parts, Ready for Work, In Progress, Completed. Both are projections of the same repair order. An RO may appear in both at once.

Recommended architecture remains **Alternative C**: primary lifecycle, optional secondary labels, independently derived blockers, and customer release at presented concern scope. Owner-approved product direction now includes the Estimates workspace and the four-column production board. The former five-column Shop Board proposal is superseded.

D-01 through D-22 are reconciled in [OWNER_DECISIONS.md](OWNER_DECISIONS.md). They are not all approved.

## What the code actually does today

Canonical Core (`4e41b9f8`) stores a catalog-backed slug on `repair_orders.status`. Twelve system statuses mix lifecycle, authorization, parts, bay progress, QC, invoicing, and pickup.

The Shop Board is a projection of the current status’s `advisor_lane_key`. Default lanes are Estimates, Waiting Approval, Waiting Parts, Work in Progress, and Completed. Desktop Kanban CSS wraps columns into two-, three-, and five-column grids instead of keeping one horizontal row. There is no board drag writer. Queue chips PATCH lifecycle.

Customer estimate pages resolve a living snapshot. Waiting Approval is not the portal gate. Any usable estimate token or hub code can show Recommended work. Hosted pin `800d0e79` lacks I0.

Authorization is concern disposition. Production lives on the concern and, separately, on Repair Actions. Current customer authorization can advance Approved then Ready for Work. That is not production commencement.

## Why this shape works

Shops prepare and sell in one place, then dispatch and finish in another. Waiting Approval as a production column hid cars from technicians and mixed sales with bay work. Four production columns give more usable card width and match authorized remaining-work rules:

- Waiting Parts only when remaining authorized work cannot proceed
- Ready for Work when authorized work can begin and has not started
- In Progress only after recorded production commencement
- Completed when authorized production and required review are done

Payment, invoicing, notification, and pickup stay separate from Completed. Closed leaves the board.

Checked-in vehicles without authorized billable work, complimentary assessments, and customers occupying space while deciding stay visible through Estimates and an on-site strip. They do not become a fifth mandatory Kanban column.

## Customer visibility

Unfinished estimates and unpresented recommendations remain private. Initial Request Approval is intentional presentation of eligible scope. No Publish button. Additional recommendations are independently presentable. Existing links must not expose later unpresented recommendations. Copied links must not bypass presentation. Staff preview must not mint a customer-usable token.

Close must not fabricate Declined or Deferred. Unauthorized performed or invoiced work remains a hard integrity block.

## Financial integrity

A status or board move must not bypass I0, authorization, approved-scope restrictions, invoice integrity, or the payment ledger. Closed is not paid. Integrity defects can be fixed on the current lifecycle before four-state migration. The first bounded integrity PR is customer confidentiality, I0 doorways, and token/hub revocation. See [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md).

## Highest-severity existing defects

See [DEFECTS.md](DEFECTS.md). The inventory is preserved. Leading items remain customer visibility without release, living-link additional work, custom terminal closeout bypass, hub I0 skip, hosted pin without I0, Ready Pickup invoice failure, retreat writer, paid close without posting, and portal doorway leaks.

## Issue #388

The former five-column board note in #388 is superseded by the Estimates workspace, four-column production board, and independent projections. Attention panels, the global drawer, handoffs, automation, inactivity reminders, priorities, snooze, notification channels, and the system-wide header remain #388. Lifecycle work should expose presentation, authorization, arrival, commencement, parts, completion, and financial timestamps. It must not implement #388. See [ISSUE_388_COORDINATION.md](ISSUE_388_COORDINATION.md).

## What this packet does not do

It does not implement the workflow, migrate shops, advance the SaaS pin, deploy, change Canned Jobs Phase 1b, or start Issue #388. Owner approval and independent review are still required before application implementation.
