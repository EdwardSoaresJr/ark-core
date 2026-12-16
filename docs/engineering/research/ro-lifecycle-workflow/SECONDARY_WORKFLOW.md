# Secondary workflow

## Principle

Secondary statuses are optional labels. They are not lifecycle. They are not authorization. They are not financial documents. They are not Kanban columns. A shop can run with none enabled.

Derived blockers are facts. Optional labels are judgments. Production columns are projections of authorized remaining work, commencement, and vehicle availability.

## Candidate library disposition

### Estimates candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Awaiting Vehicle | Derived / appointment / scheduled visibility | Appointment Arrived, check-in, mobile service window, or fleet release is the availability event. Future appointments are not immediately dispatchable and are not Ready for Work cards. |
| On site / checked in | Derived check-in visibility | Complimentary assessment or waiting decision. Not a mandatory Kanban column. |
| Awaiting Inspection | Derived | Inspection incomplete vs required template. |
| Inspecting | Derived from inspection activity | |
| Diagnosing | Optional label | After commencement, not after approval alone. |
| Building Estimate | Optional default label | Quiet default for unfinished estimates. |
| Waiting Approval | Derived + Estimates workspace queue | Presented work awaits a customer decision. Not a default production column. |
| Waiting Warranty Approval | Optional label | Billing/authorization party. |
| Awaiting Customer Response | Follow-up | Prefer existing follow-up records. |

### Work in Progress candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Ready for Work | Derived + default production column | Authorized, availability condition met, work can begin, not started. Scheduled / Awaiting Vehicle is not this column. |
| Waiting Parts | Derived blocker + default production column | Only when availability is met and remaining authorized work cannot proceed. Parts-blocked future arrivals stay scheduled. |
| Awaiting Technician | Derived | No Repair Action owner and no assigned technician. Solo shops suppress. |
| Awaiting Bay | Optional label | No bay engine in this packet. |
| Repairing / In Progress | Derived from commencement | Default production column In Progress. |
| Waiting Sublet | Optional label | No sublet status engine found. |
| Awaiting Additional Approval | Derived chip + Estimates workspace | RO stays on the production board. |
| On Hold | Optional label | Human pause for a reason other than parts. Production commenced; card stays In Progress. Not Waiting Parts. |
| Quality Control | Optional / shop-configured | Not mandatory for one-person shops. |
| Road Testing | Optional label | |
| Rework Required | Derived from QC fail | |

### Completed candidates

| Candidate | Disposition | Reason |
| --- | --- | --- |
| Ready for Pickup | Derived chip on Completed column | Work complete, vehicle not released. Not a default production column. |
| Awaiting Payment | Derived from balance | |
| Awaiting Delivery | Optional label / appointment | |
| Awaiting Final Review | Optional label | |

### Remove as statuses

- Customer Notified — communication event
- Invoiced — document state
- Paid — payment state
- Draft — internal only
- Approved — authorization fact
- Waiting Approval as a production Kanban column

## Persistence

Nullable `workflow_label_slug` plus catalog rows with stable slugs and mutable display names. System logic keys off stable slugs and derived predicates.

## Defaults

Default enabled labels, shop can disable:

- Building Estimate
- Waiting Approval
- Waiting Parts
- Ready for Work
- Awaiting Vehicle
- Ready for Pickup

Default derived facts always computed:

- Unreleased estimate work
- Released work awaiting authorization
- Approved remaining work blocked by parts
- Authorized work able to start
- Production commenced
- Vehicle present / awaiting vehicle
- QC required and not passed, if enabled
- Balance due
- Unassigned authorized work, if required
- Unanswered follow-up

## Archiving a label assigned to open ROs

Archive: cannot assign to new ROs; existing ROs keep the slug until replaced. Board mapping falls back to the derived production column.

## Manual override of Waiting Parts

Clearing a Waiting Parts label does not mark parts received. Receiving parts clears the derived blocker. Column membership follows remaining authorized work, not the leftover slug. Current concern Waiting Parts updates only after `PartProcurementTransition`.
