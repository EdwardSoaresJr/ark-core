# Primary lifecycle

## Recommendation

User-facing primary states:

1. **Estimates**
2. **Work in Progress**
3. **Completed**
4. **Closed**

These states are the visit lifecycle. They are not Kanban columns. Shop Board production columns are Waiting Parts, Ready for Work, In Progress, and Completed. The Estimates workspace is the sales projection.

Internal persistence state: **Draft**. Staff do not select it. User-facing surfaces treat Draft as an unfinished estimate.

Do not rename the existing twelve-value enum in place. Introduce a primary-state projection and keep historical slugs.

One lifecycle authority remains `RepairOrderLifecycleTransition`. Authorization, estimate presentation, production progress, procurement, financial position, and vehicle availability stay independently tracked.

## What each current state actually controls

See inventory. Mapping proposal for **new operational projection**, not a data wipe:

| Current slug | Proposed primary | Production / sales projection |
| --- | --- | --- |
| `draft` | Estimates (internal draft) | Estimates workspace unfinished |
| `estimate` | Estimates | Estimates workspace preparing |
| `waiting_approval` | Estimates unless production already started | Estimates workspace awaiting approval. Not presentation proof. |
| `approved` | Work in Progress if authorized work is being managed; else Estimates if nothing authorized can proceed yet | Ready for Work if available and work can start; scheduled / Awaiting Vehicle if not available; Waiting Parts only if available and all remaining authorized work is parts-blocked. Do not invent In Progress. |
| `waiting_parts` | Work in Progress if authorized work is being managed | Waiting Parts only when available and remaining authorized work cannot proceed. Parts-blocked future arrivals stay scheduled. If some authorized work can proceed and the RO is available, Ready for Work or In Progress. |
| `ready_for_work` | Work in Progress | Ready for Work only if available and not commenced. Authorization advance currently writes this slug. Mapping must not invent In Progress. Unavailable cars stay scheduled / Awaiting Vehicle. |
| `in_progress` | Work in Progress | In Progress only with production-commencement evidence |
| `quality_check` | Work in Progress | In Progress with QC label if QC is enabled |
| `completed` | Completed | Completed column |
| `invoiced` | Completed | invoice document event |
| `ready_pickup` | Completed | Completed with pickup chip |
| `closed` | Closed | off the board |

Closed variants stay: Paid, On account, Lost. Owner-accepted reporting distinguishes Completed No Charge, Closed No Sale, and independent Lost opportunity without adding primary states.

## Internal Draft

Keep Draft for RO existence before priced lines, unpresentable empty documents, and accidental-create cleanup. `fromSlug` unknown → Draft remains a migration hazard.

## Estimates

Entry: RO created. Intake, inspection, diagnostics before repair authorization, estimate building, presentation, and customer decision live here as **sales work**.

| Fact | Meaning | Does not imply |
| --- | --- | --- |
| Estimate preparation | Unfinished or being priced | Customer can see it |
| Intentional presentation | Request Approval of eligible scope | Customer decided |
| Customer authorization | Work approved | Production started, vehicle in a bay |
| Vehicle arrival | Appointment Arrived or check-in | Authorization or production |
| Work ready to begin | Authorized, availability condition met, at least one authorized concern can proceed | In Progress |
| Work actively underway | Recorded production commencement | Authorization of later recommendations |

Authorized diagnostic or inspection work may enter the production projection while repair recommendations stay in the Estimates workspace. Complimentary assessments and checked-in vehicles with no authorized billable work stay in Estimates / on-site visibility. Do not fabricate authorization.

All recommendations declined: stay in Estimates until staff close. Do not auto-close. Do not automatically classify every complimentary assessment as Lost. Owner-accepted closeout split is Completed No Charge when a legitimate assessment or service was performed without a customer charge, Closed No Sale when no sale occurred, and Lost opportunity when an actual sales opportunity was not converted. Those are closeout or reporting classifications, not extra primary states. See D-10. The earlier recommended wording is superseded. This split is not implemented yet.

## Work in Progress

Primary Work in Progress means authorized work is under production management. It includes Ready for Work, Waiting Parts, and In Progress columns. Primary WIP does **not** mean the In Progress column.

Additional unreleased or pending recommendations do not return the RO to Estimates. They appear in the Estimates workspace. Production placement stays on the production board.

Exit to Completed: applicable authorized production is complete and required verification is satisfied. Unanswered recommendations do not block Completed. Unauthorized performed work does.

## Completed

Applicable authorized production is complete. Payment, invoicing, customer notification, and pickup remain separately tracked. Completed is not paid, posted, or Closed.

Ready for Pickup is a Completed chip, not a fifth primary state and not a default production column.

## Closed

Commercially finalized according to close variant and closeout authority. Closed does not require zero balance. Closed does not require fabricated Declined or Deferred. Closed ROs leave the active production board. Closed ROs may still own follow-up recommendation opportunities.

No current reopen path. Owner decision D-14.

## Transition rules that must remain system-controlled

- Authorization before finished statuses and before production start on billable repair. Current Estimate→In Progress edge is too loose.
- Authorization still does not equal Start Work or In Progress.
- I0 before presentation and authorization.
- Closeout, invoice, posting, AR.
- Tenant isolation and audit.
- Board or workspace movement cannot skip those checks.

## Solo / mobile mechanic

Primary states still apply. The production board can be a list. Same-day authorization may go to Ready for Work immediately when the mobile availability condition is met: service window and vehicle accessible. Shop-floor presence is the wrong test. Portal approval, payment, and clock-in still do not start In Progress.
