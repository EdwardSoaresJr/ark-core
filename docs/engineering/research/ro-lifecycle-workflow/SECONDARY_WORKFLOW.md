# Secondary workflow

## Principle

Secondary statuses are optional labels. They are not lifecycle. They are not authorization. They are not financial documents. A shop can run with none enabled.

Derived blockers are facts. Optional labels are judgments. Do not encode the same fact in both a label and a blocker that staff must keep in sync.

## Candidate library disposition

### Estimates candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Awaiting Vehicle | Derived / appointment | Appointment Arrived or intake check-in is the event. Optional label only if the shop wants a pre-arrival estimate queue. |
| Awaiting Inspection | Derived | Inspection incomplete vs required template. Optional label. |
| Inspecting | Derived from inspection activity | Not a required status. |
| Diagnosing | Optional label | Useful in larger shops; diagnosis is often authorized work. |
| Building Estimate | Optional default label | Current `estimate` label. Can be the quiet default for Estimates. |
| Waiting Approval | Derived + optional label + default board column | True when released work awaits customer decision. |
| Waiting Warranty Approval | Optional label | Warranty is a billing/authorization party, not a primary state. |
| Awaiting Customer Response | Communication / follow-up | Prefer decision schedule / follow-up records already in Work/Today. Do not duplicate. |

### Work in Progress candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Ready for Work | Derived | Authorized, parts ready, not started. Current hidden slug. Under the default recommendation this remains Estimates until Start Work. |
| Waiting Parts | Derived blocker + default board column | Must be per approved remaining work, not whole RO unless all remaining authorized work is blocked. Optional manual override label with reason. Current advisor column follows stored `waiting_parts`. Concern sync updates only after a procurement PATCH. Parts pressure chips can appear without moving the card. |
| Awaiting Technician | Derived | No Repair Action owner and no assigned technician. Solo shops suppress. |
| Awaiting Bay | Optional label | Bay scheduling is not in current lifecycle authority. Do not invent bay engine here. |
| Repairing | Derived from production In Progress | Optional label. |
| Waiting Sublet | Optional label / parts-like blocker | Sublet lines exist as work type; no separate sublet status engine found. |
| Awaiting Additional Approval | Derived | Released Recommended concerns while primary is WIP. |
| On Hold | Optional label | Human pause. Not the same as Waiting Parts. |
| Quality Control | Optional / shop-configured | Current `quality_check`. Not mandatory for one-person shops. |
| Road Testing | Optional label | Event, not financial. |
| Rework Required | Derived from QC fail or production reopen | Optional label. |

### Completed candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Ready for Pickup | Derived + default board column | Work complete and vehicle not released. |
| Awaiting Payment | Derived from balance | Already `RepairOrderPaymentStatus`. |
| Awaiting Delivery | Optional label / appointment | |
| Awaiting Final Review | Optional label | |

### Remove as statuses

- Customer Notified — communication event (`EstimateSent`, view, call).
- Invoiced — document state.
- Paid — payment/invoice state.
- Draft — internal only.
- Approved — authorization fact. Work approved stays Estimates until Start Work or production start, unless the shop enables auto-advance (D-16).

## Persistence

Recommended: nullable `workflow_label_slug` (or reuse current status slug as legacy secondary during migration) plus catalog rows with stable slugs and mutable display names.

System logic keys off stable slugs and derived predicates, never display names.

## Defaults

Default enabled labels (optional, shop can disable):

- Building Estimate
- Waiting Approval
- Waiting Parts
- Ready for Pickup

Default derived blockers always computed even if labels are off:

- Unreleased estimate work
- Released work awaiting authorization
- Approved parts unresolved
- Authorized production incomplete
- QC required and not passed (if shop enables QC)
- Balance due
- Unassigned authorized work (if shop requires assignment)

## Archiving a label assigned to open ROs

Do not orphan. Archive means: cannot assign to new ROs; existing ROs keep the slug for history and display a muted “archived label” until staff choose a replacement or clear it. Board mapping for archived labels falls back to the primary-state column.

## Manual override of Waiting Parts

Waiting Parts as a **column** may be a projection. Waiting Parts as a **label** may be set when parts are unresolved or when staff record an explicit hold. Clearing the label does not mark parts received. Receiving parts clears the derived blocker even if the label remains until staff clear it — UI should show the derived blocker independently of the label. Today that derived concern blocker updates only after `PartProcurementTransition`; line create and line edit can leave it stale.
