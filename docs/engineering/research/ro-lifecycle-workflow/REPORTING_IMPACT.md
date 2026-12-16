# Reporting impact

A status rename must not silently change historical financial reporting. Metrics that currently key off slugs must be rewritten to events or explicit primary-state definitions **before** slugs stop being written.

## Current status-dependent reports

| Metric / surface | Current dependency | Risk if slugs change |
| --- | --- | --- |
| Waiting approval queue | `status = waiting_approval` (`OperationalReportController.php:80`, `OperationalIntelligence.php:46`, `ShopBehaviorPulse.php:22`, `AdvisorQueuePressure.php:31`) | Under/over count if Waiting Approval becomes a label |
| Waiting parts pressure | Some reports use `workboardLaneStatus()->is(WaitingParts)` (`OperationalReportController.php:82`, `ShopBehaviorPulse.php:24`). Two reports compare `workboardLaneStatus() === RepairOrderStatus::WaitingParts` (`OperationalIntelligence.php:322`, `AdvisorQueuePressure.php:33`). `workboardLaneStatus()` returns `RepairOrderWorkflowStatus` (`RepairOrder.php:1001-1004`), so the strict equality never matches. | Those two reports currently under-count waiting parts to zero. A slug rename would not fix the type mismatch. |
| Approved / ready for work queues | status slugs in operational intelligence | Same |
| Open RO count / car count | Scoreboard: not `closed` and not `isTerminal()` (`ShopOperatingScoreboard.php:998-1001`). Shop pulse: `status != closed` only (`ShopTodayPulseProjection.php:30-34`). Ops report open queue: advisor-board slugs (`OperationalReportController.php:34`). Shop-floor open query: system enum slugs that are not terminal (`ShopFloorWorkProjection.php:352-360`). | Custom terminals drop from scoreboard open and stay in pulse open. Custom open statuses drop from the shop-floor query (DEF-69). `operationalQueueValues()` fallback omits `quality_check`, `completed`, `invoiced` when the catalog is not booted (`RepairOrderStatus.php:128-138`). |
| Scoreboard live buckets | `$repairOrder->status->enum()`, null for custom slugs (`RepairOrderWorkflowStatus.php:41-43`, `ShopOperatingScoreboard.php:258-299`) | Custom open ROs inflate open count and miss production/parts/QC/pickup buckets. Stalled drilldown can TypeError: `isActiveProduction(?RepairOrderStatus)` (`:895`, `:1034`) when a stall age is set. |
| Inventory status filter / dashboard drill-down | `RepairOrderStatus::tryFrom` (`RepairOrderIndexController.php:25`, `ShopDashboardProjectionBuilder.php:215`) | Custom slug filters are dropped. Dashboard custom rows still render, but `inventoryUrl(null)` opens the unfiltered open queue. |
| Technician workboard lanes | `RepairOrderStatus::tryFrom` on technician lane slugs (`RepairOrderStatusCatalog.php:213-216`) | Custom technician-board statuses disappear from technician lanes. Advisor lanes keep slug strings (`:145-152`). In Progress My Bay also requires Repair Action ownership, so assignment-only in-progress cars drop from technician queues. |
| Today technician “Parts received” | Approved / Ready for Work (`TodayOperationalComposer.php:108-123`) | Not a parts-receipt metric. A rename must not treat that section as waiting-parts duration. |
| Completed / closed window | `OperationalReportDateScope::completedStatuses()` = Closed, ReadyPickup, Invoiced, Completed (`:93-102`); `closedBetween` uses that set (`:149-154`); Ready Pickup stamps `closed_at` | Ready Pickup cars counted in “closed” date windows. `closedAtSql` prefers that pickup `closed_at` over `updated_at`. |
| Days in shop / cycle time | opened_at to closed/completed window | Same blur; pickup date can stand in for close date |
| Sales / ARO / GP | `posted_at` window (`salesPostedBetween`, `:209-221`); query hardcodes `close_variant_key != lost` | Paid close can leave `posted_at` null even when balance is zero. Payment date is not sales date. `RepairOrder::closeCountsInSalesMetrics()` reads catalog `affects_metrics` (`RepairOrder.php:330-338`), but posted-sales queries do not. Renaming Lost’s metrics flag would not change those queries. |
| AR | issued invoice + remaining balance, not only Closed | Already partly document-based; keep |
| Technician productivity / efficiency / utilization / ELR | flag recognition on Approved production complete; time sessions | Status rename should not change flag rules. Current recognition credits the RO assignee, not Repair Action owners. Multi-tech ROs can mis-attribute hours without a lifecycle rename. |
| Estimate close / authorization rate | approval events and dispositions, plus waiting_approval duration if status-timed | Prefer presentation and approval timestamps. Portal/staff Record-approval does not write `ConcernDispositionChanged`; worksheet Approved does. Duration metrics that depend on that event miss portal authorizations. |
| Declined / deferred work | concern disposition | Stable if dispositions preserved |
| Waiting-parts duration | currently status `waiting_parts` if timed from status | Should become derived blocker intervals |
| Customer approval duration | status waiting_approval duration is a proxy | Prefer presented_at → authorized_at |
| WIP | status family approved/ready/in_progress/qc | Primary WIP after Start Work / production start. `approved` and `ready_for_work` must not be counted as Repairing. Under the default recommendation, authorized-not-started cars remain Estimates. |

## Which metrics should use lifecycle vs events

| Use primary lifecycle | Use recorded events |
| --- | --- |
| Open vs Completed vs Closed counts | Authorization rate, decline, defer, unanswered follow-up |
| Cars in Estimates vs WIP after Start Work | Approval duration from presentation, not from Waiting Approval |
| | Parts wait duration |
| | Cycle time opened → work completed → released → closed |
| | Posted sales date (Tekmetric posts on posted date; ARK posting is `posted_at`) |

## Compatibility

During dual-write, reports that must not move should keep reading legacy slugs until a versioned metric definition ships. New dashboards may use primary state. Document the cutover date. Do not backfill historical report snapshots if any exist; recompute only live queries with the old definition until cutover.

## Improvement opportunities (not a reporting redesign)

- Stop treating Ready Pickup / Invoiced / Completed as closed-window completions.
- Measure approval duration from presentation, not from Waiting Approval status.
- Measure waiting parts from procurement unresolved intervals. Fix the `===` type mismatch before any rename so waiting-parts counts are not already zero.
- Keep Lost out of sales. Align posted-sales queries with the close-variant metrics flag if shops can rename variants.
- Count custom slugs by catalog primary/lane, not by `enum()`.
- Unify open-RO counts: scoreboard, pulse, and ops queue currently disagree.
- Keep I0 incomplete GP presentation rules from I0; do not relabel partial GP as total.

This packet does not change report code.
