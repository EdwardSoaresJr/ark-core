# Reporting impact

A status rename must not silently change historical financial reporting. Metrics that currently key off slugs must be rewritten to events or explicit primary-state definitions **before** slugs stop being written.

## Current status-dependent reports

| Metric / surface | Current dependency | Risk if slugs change |
| --- | --- | --- |
| Waiting approval queue | `status = waiting_approval` (`OperationalReportController.php:80`, `OperationalIntelligence.php:46`, `ShopBehaviorPulse.php:22`, `AdvisorQueuePressure.php:31`) | Under/over count if Waiting Approval becomes a label |
| Approved / ready for work queues | status slugs in operational intelligence | Same |
| Open RO count / car count | operational queue / non-closed | Draft currently on advisor queue fallback |
| Completed / closed window | `OperationalReportDateScope::completedStatuses()` = Closed, ReadyPickup, Invoiced, Completed (`:93-102`); `closedBetween` uses that set (`:149-154`); Ready Pickup stamps `closed_at` | Ready Pickup cars counted in “closed” date windows. `closedAtSql` prefers that pickup `closed_at` over `updated_at`. |
| Days in shop / cycle time | opened_at to closed/completed window | Same blur; pickup date can stand in for close date |
| Sales / ARO / GP | `posted_at` window (`salesPostedBetween`, `:209-221`); Lost excluded | Paid close can leave `posted_at` null even when balance is zero. Payment date is not sales date. Must keep Lost exclusion. |
| AR | issued invoice + remaining balance, not only Closed | Already partly document-based; keep |
| Technician productivity / efficiency / utilization / ELR | flag recognition on Approved production complete; time sessions | Status rename should not change flag rules |
| Estimate close / authorization rate | approval events and dispositions, plus waiting_approval duration if status-timed | Prefer presentation and approval timestamps |
| Declined / deferred work | concern disposition | Stable if dispositions preserved |
| Waiting-parts duration | currently status `waiting_parts` if timed from status | Should become derived blocker intervals |
| Customer approval duration | status waiting_approval duration is a proxy | Prefer presented_at → authorized_at |
| WIP | status family approved/ready/in_progress/qc | Primary WIP |

## Which metrics should use lifecycle vs events

| Use primary lifecycle | Use recorded events |
| --- | --- |
| Open vs Completed vs Closed counts | Authorization rate, decline, defer |
| Cars in Estimates vs WIP | Approval duration |
| | Parts wait duration |
| | Cycle time opened → work completed → released → closed |
| | Posted sales date (Tekmetric posts on posted date; ARK posting is `posted_at`) |

## Compatibility

During dual-write, reports that must not move should keep reading legacy slugs until a versioned metric definition ships. New dashboards may use primary state. Document the cutover date. Do not backfill historical report snapshots if any exist; recompute only live queries with the old definition until cutover.

## Improvement opportunities (not a reporting redesign)

- Stop treating Ready Pickup / Invoiced / Completed as closed-window completions.
- Measure approval duration from presentation, not from Waiting Approval status.
- Measure waiting parts from procurement unresolved intervals.
- Keep Lost out of sales.
- Keep I0 incomplete GP presentation rules from I0; do not relabel partial GP as total.

This packet does not change report code.
