# Technician workflow

## Surfaces

- Technician board lanes: Ready to Start, Waiting Parts, My Bay, Quality Check (`RepairOrderStatusCatalogDefaults.php:96-126`).
- Today technician lens: assigned, blocked, ready, QC (`TodayOperationalComposer.php`).
- Concern production controls on desktop and mobile.
- Repair Action owner and Latest Update.
- Shop clock in/out (`TechnicianTimeSession`) — attendance, not job completion.
- Inspection capture; DVI queue includes estimate and waiting approval slugs (`RepairOrderStatus::techDviQueueValues`).
- Mobile lifecycle is blocked unless `repair_orders.manage` (`MobileStaffAccess.php:121-127`). Default technicians have `repair_orders.lifecycle` but not manage, so phone status changes are advisor/owner. Desktop lifecycle route allows the lifecycle capability, so a technician with default grants can PATCH desktop lifecycle if the catalog role allows the edge. Desktop show, index, production status, and lifecycle are not assignment-scoped. Mobile view and production are assigned-only. Mobile authorization-exception write currently uses view, not manage.

## Assignment

RO `assigned_technician_id` is transitional. Repair Action owner is production ownership. In Progress requires one of them unless the shop has no advisors (`SoloShopOperations`). Sole staff auto-assign exists.

Multiple technicians: different Repair Actions can have different owners. Today’s RO-level assignee cannot represent that. Advisor view should list Repair Action owners and concern production, not only the RO assignee.

## What should update production automatically

| Event | Production effect |
| --- | --- |
| Technician starts work on a Repair Action / concern | May set In Progress. Does not authorize. |
| Clock in | None on the RO. |
| Clock out | None. Not complete. |
| Parts unresolved on approved scope | Waiting Parts via existing sync. |
| Parts received and production was Waiting Parts | Return to Pending, not In Progress. Current sync already does this. |
| Concern marked Completed | After work-completion authorization check. Flag recognition if Approved. |
| QC fail | Reopen production; do not un-approve. |

## Mixed RO

One Repair Action waiting for parts, another in progress: RO primary stays WIP. Board should not force the whole car into Waiting Parts if other authorized work is active. Advisor sees both chips.

Diagnosis before authorization: concern production already tracks Draft/Recommended. That is correct for testing packages. Flag pay still requires Approved.

## Reassignment

Changing Repair Action owner does not change authorization or RO primary state. Clearing technician is currently blocked in In Progress and Waiting Parts (`RepairOrder::allowsTechnicianClear`). Keep a clear rule; do not let unassign silently complete work.

## Completion vs RO Completed

Concern/RA complete is local. RO Completed requires shop completion policy: all authorized production complete, QC if required, unfinished-work acknowledgment if anything remains. Current operational closeout acknowledgment is a soft challenge, not a hard gate (`RepairOrderLifecycleSelectProjection.php:68-71`). Preserve that distinction unless owner D-09 hardens it.

## QC and rework

Quality Check is currently an RO status and a finished-status authorization gate. Recommended: QC is optional shop policy. Fail returns production to In Progress / Rework label. Primary state stays WIP until QC policy is satisfied or waived with permission.

## Advisor visibility without redundant statuses

Show:

- Primary lifecycle
- Derived blockers
- Per Repair Action: owner, production projection, parts readiness
- Latest Update

Do not require advisors to keep RO status, concern production, and Repair Action status aligned by hand.
