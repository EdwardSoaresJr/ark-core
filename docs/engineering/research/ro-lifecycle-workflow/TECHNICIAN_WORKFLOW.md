# Technician workflow

## Surfaces

- Technician board lanes: Ready to Start, Waiting Parts, My Bay, Quality Check (`RepairOrderStatusCatalogDefaults.php:96-126`). In Progress My Bay requires Repair Action ownership (`WorkboardLens.php:150`). Waiting Parts and Quality Check are shop-wide for technicians (`:154`). Custom technician-board slugs drop from lanes (DEF-45).
- Today technician lens: assigned, blocked, ready, QC (`TodayOperationalComposer.php`). Assigned work starts from the same In Progress lens, then also drops Repair Action owners who are not Primary Technician (`:359-362`). The “Parts received” section is Approved / Ready for Work, copy “Ready to start” (`:108-123`).
- Concern production controls on desktop and mobile.
- Repair Action owner and Latest Update.
- Shop clock in/out (`TechnicianTimeSession`) — attendance, not job completion.
- Inspection capture; DVI queue includes estimate and waiting approval slugs (`RepairOrderStatus::techDviQueueValues`).
- Mobile lifecycle is blocked unless `repair_orders.manage` (`MobileStaffAccess.php:121-127`). Default technicians have `repair_orders.lifecycle` but not manage, so phone status changes are advisor/owner. Desktop lifecycle route allows the lifecycle capability, so a technician with default grants can PATCH desktop lifecycle if the catalog role allows the edge. Desktop show, index, production status, and lifecycle are not assignment-scoped. Mobile view requires RO `assigned_technician_id`. Mobile work list uses Repair Action owner. Mobile authorization-exception HTTP uses view; the action still refuses technicians.

## Assignment

RO `assigned_technician_id` is transitional. Repair Action owner is production ownership. In Progress requires one of them unless the shop has no advisors (`SoloShopOperations`). Sole staff auto-assign exists.

Multiple technicians: different Repair Actions can have different owners. New Repair Actions inherit Primary Technician (`AssignRepairActionOwnerAction.php:118-137`). Today’s RO-level assignee cannot represent that. Flag recognition still credits only the RO assignee. Advisor view should list Repair Action owners and concern production, not only the RO assignee. A technician who owns a Repair Action but is not the RO assignee can appear on the mobile work list and still fail mobile RO view. Shop Board `?tech=` matches only the first owned Repair Action (DEF-62).

Today and dispatch lists must distinguish immediately available Ready for Work from scheduled / Awaiting Vehicle work. A future appointment is not a technician start list item. Mobile dispatch uses the service window and vehicle accessibility, not shop-floor presence. Fleet dispatch uses unit release under fleet policy.

Assignment skip is staff-derived. `SoloShopOperations::isSoloOwnerShop()` is true when no active Advisor exists. Solo Shop / Mobile Mechanic operational profiles do not skip the In Progress assignment gate by themselves. Sole-staff auto-assign runs only when exactly one active staff user exists.

## What should update production automatically

| Event | Production effect |
| --- | --- |
| Technician starts work on a Repair Action / concern | Records production commencement. If authorized, production column In Progress. Does not authorize. Clock and payment do not do this. Ready for Work is authorized, available, and not started. |
| Clock in | None on the RO. |
| Clock out | None. Not complete. |
| Parts unresolved on a production-tracked concern | Waiting Parts via existing sync, but only after a procurement PATCH today. Line create, line edit, and line delete do not sync. |
| Parts received and production was Waiting Parts | Return to Pending, not In Progress. Current sync already does this, after procurement PATCH. Default technicians cannot PATCH procurement. |
| Concern marked Completed | After work-completion authorization check. Flag recognition if Approved, attributed to the RO assignee. |
| Repair Action marked `complete` | Communication/status only. Does not complete the concern and does not run work-completion authorization. |
| QC fail | Reopen production; do not un-approve. |

## Mixed RO

One Repair Action waiting for parts, another in progress: RO primary stays Work in Progress. Production column stays In Progress or Ready for Work if remaining authorized work can proceed. Waiting Parts only when remaining authorized work cannot proceed. Additional recommendations appear in the Estimates workspace.

Diagnosis before authorization: concern production already tracks Draft/Recommended. That is correct for testing packages. Testing Package staff `WorkAuthorization` is not customer Approved. Flag pay still requires Approved.

## Reassignment

Changing Repair Action owner does not change authorization or RO primary state. Clearing technician is currently blocked in In Progress and Waiting Parts (`RepairOrder::allowsTechnicianClear`). Keep a clear rule; do not let unassign silently complete work.

## Completion vs RO Completed

Concern/RA complete is local. RO Completed requires shop completion policy: all authorized production complete, QC if required. Unanswered recommendations do not block Completed (D-08). Current operational closeout acknowledgment is a soft challenge for remaining operational work, not a hard gate (`RepairOrderLifecycleSelectProjection.php:68-71`). D-09 does not require Declined or Deferred before Closed. Unauthorized work actually performed remains a hard integrity block. Clock and payment do not complete work.

## QC and rework

Quality Check is currently an RO status and a finished-status authorization gate. Completing all concerns does not auto-move the RO to Quality Check. QC does not require unfinished-work acknowledgment (`RepairOrderOperationalOutstandingWork.php:24-32`). Rework is Quality Check → In Progress. Recommended: QC is optional shop policy. Fail returns production to In Progress / Rework label. Primary state stays WIP until QC policy is satisfied or waived with permission.

## Advisor visibility without redundant statuses

Show:

- Primary lifecycle
- Derived blockers
- Per Repair Action: owner, production projection, parts readiness
- Latest Update

Do not require advisors to keep RO status, concern production, and Repair Action status aligned by hand.
