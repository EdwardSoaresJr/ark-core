# Concern and Repair Action architecture

## Actual domain

```
Repair Order
  └── Concern (customer problem / recommendation scope)
        ├── disposition (authorization / customer decision)
        ├── production_status (bay progress of the scope)
        ├── Repair Action / work group (owned production unit)
        │     ├── owner
        │     ├── RepairActionStatus
        │     └── latest_update
        └── Lines (labor, parts, fees, sublet)
```

Customer authorization today is **concern-level**, not Repair Action-level. Invoice totals follow concern disposition. Repair Actions are production ownership and worksheet grouping. Lines may exist without a Repair Action (`repair_order_work_group_id` nullable; destroy nulls the group id and keeps lines).

Disposition is not written by one action. Worksheet/mobile call `UpdateConcernDispositionAction`. Portal authorize and staff Record-approval call `RecordCustomerAuthorizationAction`. Revoke calls `RevokeCustomerAuthorizationAction`. Testing Package and concern create write disposition directly. See DEF-49 through DEF-59.

## Current duplication

| Dimension | Where it lives today | Problem |
| --- | --- | --- |
| Authorization | Concern disposition + ApprovalEvent | Correct unit. RO status `approved` / `waiting_approval` duplicates it. |
| Production | Concern `production_status` **and** RepairActionStatus | Two manuals that can disagree. |
| Parts | PartProcurementState, concern Waiting Parts, RA Waiting Parts, RO waiting_parts | Four representations. |
| Approval wait | Concern Recommended, RA waiting_approval, RO waiting_approval | Three. |
| QC | RO quality_check only | No concern/RA verification field. |
| Staff testing authorization | `WorkAuthorization` Authorized + concern Recommended | Package permission is not customer Approved. |
| Flag hours | Concern Completed + RO `assigned_technician_id` | Repair Action owners are ignored. |

A concern with mixed outcomes cannot be summarized by one authorization status. Current disposition is already one value per concern, so mixed RA outcomes inside one concern are also forced into one disposition. That is acceptable if the concern is the authorization package. If shops split mixed outcomes, they already create additional concerns (recommendations added as new concerns).

## Recommended dimensions

Keep concern as the customer authorization package. Keep Repair Action as the production unit.

### Authorization (persist on concern)

Use existing dispositions. Do not add a parallel enum.

| Proposed language | Current disposition |
| --- | --- |
| Not Requested | Draft |
| Pending | Recommended |
| Approved | Approved |
| Declined | Declined |
| Deferred | Deferred |

Not Requested must remain customer-hidden. Recommended stays the unanswered customer decision until the customer actually Declines or Defers, or the shop later records an explicit customer decision. Close must not rewrite Recommended to Declined or Deferred. Unanswered Recommended after close remains a follow-up opportunity.

### Production (persist on concern today; Repair Action is the better long-term unit)

Current production is concern-scoped. Multiple Repair Actions on one concern can be in different bay states, which concern production cannot express. Recommended direction:

- Short term: concern production remains the advisor summary; Repair Action status should be derived from assignment, parts, and production events rather than a third manual dropdown.
- Later slice: persist production on Repair Action if multi-action concerns are common. Derive concern production as a rollup: any In Progress → In Progress; else any Waiting Parts → Waiting Parts; else all complete → Completed; else Pending.

Do not equate timer start with In Progress. ARK has no job clock. Production In Progress is a recorded production event or staff confirmation.

Paused: current enum has no Paused. Optional later. On Hold at RO label is not the same as pausing one Repair Action.

### Parts readiness (derive from lines)

| Proposed | Current procurement |
| --- | --- |
| Not Required | no part lines, or canceled/installed resolved |
| Needed | none / sourcing |
| Ordered | ordered / backordered |
| Partially Received | partial |
| Ready | received / installed / customer-supplied in hand |

Do not persist a second parts enum on the concern. `ScopeProductionStatusFromPartsSync` already derives Waiting Parts from procurement. Extend that derivation; do not add RA Waiting Parts as authority.

Current sync runs only when a procurement PATCH uses `PartProcurementTransition`. Line create and line edit can change `procurement_state` without updating concern production (DEF-53). Concern Waiting Parts considers every part line on a production-tracked concern. RO Ready-for-Work considers unresolved Approved parts only.

Customer-supplied parts use `PartLineSource::CustomerSupplied` and `awaiting_customer` / received. Customer-supplied create starts `awaiting_customer`, which is unresolved until a procurement move.

### Verification (optional, shop-configured)

No persisted QC result per Repair Action was found. Quality Check is an RO status. If QC is enabled, record a verification event (pending/passed/failed) rather than overloading production Completed. Failed QC reopens production; it does not decline authorization.

## Concern summary without contradictory state

Advisor concern header should show:

1. Authorization disposition (the customer decision).
2. Production rollup (only if the concern tracks production).
3. Parts blocker if approved parts unresolved.
4. Release state if the concern is Recommended but not yet presented (new, see authorization doc).

Do not show Draft as a customer decision. Do not force the concern or the RO onto a Waiting Approval production column because one Repair Action is waiting on a later recommendation. That later recommendation belongs in the Estimates workspace. Aggregate remaining authorized work, availability, and commencement decide Waiting Parts vs Ready for Work vs In Progress.

Slice B production placement depends on those derived facts. Slice W can derive them from current concern authorization, concern production, procurement, arrival/check-in, and recorded commencement. Slice C later may move production rollup onto Repair Actions. Slice B must not wait for Repair Action status deprecation, and must not ship temporary slug placement that contradicts W.

Mixed concern example: one concern can be Approved for diagnosis while a sibling concern is Recommended for repair. That already works if they are separate concerns. If one concern contains both diagnostic labor and a repair recommendation, authorization is package-level; shops that need independent authorization should split concerns. Document that as current product behavior, not a new engine.

## Repair Action status deprecation path

`RepairActionStatus` should become a projection:

- pending → not started
- in_progress → production in progress
- waiting_parts → derived parts blocker
- waiting_approval → parent concern Draft/Recommended and not released or awaiting decision
- complete → production completed

Latest Update remains a communication field. Manual status dropdown can remain during compatibility, but lifecycle and board must not read RA status as authority.

## Authorization records vs disposition

`ApprovalEvent` is the contractual record. Disposition is the current operational projection. Revocation must keep the event and write a revocation, as today. Never rewrite historical approval rows to match a cleaner workflow.

Portal and staff Record-approval currently create the `ApprovalEvent` and `ApprovedWorkScope` without `ConcernDispositionChanged`. Worksheet Approved records the event and scope and skips I0. Staff Record-approval promotes remaining Recommended concerns only when no concern is already Approved. Additional-work authorization during WIP is therefore worksheet disposition or a later explicit present-and-approve path, not the current Record-approval rail.

`WorkAuthorization` Testing Package is staff permission to diagnose. It is not customer authorization. `WorkAuthorizationStatus::InProgress` and `escalates_to_authorization_id` are unused.

Keep one disposition write path. If two writers remain during compatibility, both must enforce I0, emit `ConcernDispositionChanged`, reset production on Deferred/Declined, and snapshot `ApprovedWorkScope`.
