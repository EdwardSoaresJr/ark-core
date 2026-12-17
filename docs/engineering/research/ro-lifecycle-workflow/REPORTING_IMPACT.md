# Reporting impact

A status rename or a new workspace must not silently change historical financial reporting. Metrics that currently key off slugs must be rewritten to events or explicit primary-state definitions **before** slugs stop being written.

Simultaneous appearance in Estimates and Shop Board cannot double-count sales, vehicles, revenue, or production metrics.

## Count definitions after the new projections

| Metric | Count unit |
| --- | --- |
| Open production cars | Unique ROs on the production board. Scheduled / Awaiting Vehicle cars are not Ready for Work counts |
| Estimates queue | Unique ROs with advisor estimate action |
| Estimate opportunities | Recommendation or estimate-opportunity rows |
| Posted sales / ARO | `posted_at`, not workspace membership |
| Authorization rate | Presented concerns decided, not Waiting Approval slug duration |
| Waiting parts | Derived remaining authorized work blocked, not only `waiting_parts` |
| WIP / In Progress | Commencement evidence after cutover. `approved` and `ready_for_work` are not In Progress. |
| Closed window | Primary Closed / close timestamp, not Ready Pickup |

An RO listed in Estimates and In Progress is one car, one open RO, and one financial record.

## Current status-dependent reports

| Metric / surface | Current dependency | Risk if slugs or boards change |
| --- | --- | --- |
| Waiting approval queue | `status = waiting_approval` | Under/over count if Waiting Approval becomes an Estimates-workspace fact |
| Waiting parts pressure | Some reports use `->is(WaitingParts)`. Two reports compare `=== RepairOrderStatus::WaitingParts` and currently count zero. | A slug rename would not fix the type mismatch. After cutover, use derived remaining-work blockage. |
| Approved / ready for work queues | status slugs | Must not be counted as In Progress |
| Open RO count | Scoreboard, pulse, ops queue, and shop-floor currently disagree. Shop-floor omits custom slugs (DEF-69). | Custom terminals and custom open statuses drop or linger inconsistently. |
| Scoreboard live buckets | `$repairOrder->status->enum()`, null for custom slugs | Custom open ROs inflate open count and miss production buckets. Stalled drilldown can TypeError. |
| Inventory / dashboard drill-down | `tryFrom` drops custom slugs | Custom filters disappear. |
| Technician lanes | `tryFrom` drops custom technician-board slugs. My Bay requires Repair Action ownership. | Assignment-only in-progress cars drop. |
| Today “Parts received” | Approved / Ready for Work | Dispatch queue, not receipt. |
| Today pipeline Awaiting Approval / Approved Not Started | status slugs | After cutover, use presentation and commencement, not those slugs alone. |
| Completed / closed window | `completedStatuses()` includes ReadyPickup, Invoiced, Completed. Ready Pickup stamps `closed_at`. | Pickup cars counted as closed-window completions. |
| Sales / ARO / GP | `posted_at`; Lost excluded | Payment date is not sales date. Dual workspace appearance is not a sale. |
| AR | issued invoice + remaining balance | Keep document-based. |
| Technician productivity | flag recognition on Approved production complete; RO assignee | Status rename should not change flag rules. Attribution defect remains. |
| Estimate close / authorization rate | dispositions and waiting_approval duration | Prefer presentation and approval timestamps. |
| Declined / deferred / unanswered | concern disposition and follow-up | Preserve unanswered as unanswered. |
| Cycle time | opened_at to closed/completed window | Pickup date must not stand in for close date. |

## Which metrics should use lifecycle vs events

| Use primary lifecycle | Use recorded events |
| --- | --- |
| Open vs Completed vs Closed | Authorization, decline, defer, unanswered follow-up |
| Production column occupancy after derivation | Approval duration from presentation |
| | Parts wait intervals |
| | Cycle time opened → commenced → completed → released → closed |
| | Posted sales date |

## Compatibility

During dual-write, reports that must not move keep reading legacy slugs until a versioned metric definition ships. Document the cutover date.

## Improvement opportunities (not a reporting redesign)

- Stop treating Ready Pickup / Invoiced / Completed as closed-window completions.
- Measure approval duration from presentation.
- Measure waiting parts from remaining authorized work, after fixing the `===` mismatch.
- Keep Lost out of sales.
- Distinguish Completed No Charge, Closed No Sale, and Lost opportunity so complimentary assessments do not inflate lost-opportunity counts and unperformed no-sale visits do not inflate production or conversion metrics (D-10, owner-accepted).
- Recognize on-account sales at `posted_at` in the same close transaction that establishes `posted_to_receivables_at`. Later collection must not recognize the same revenue twice.
- Current courtesy/goodwill posted-sales treatment stays until a later reporting slice changes it.
- Count custom slugs by catalog mapping, not `enum()`.
- Unify open-RO counts.
- Keep Estimates opportunity counts out of production car counts.
- Do not treat imported Closed as verified posted sales.
- Do not treat approved future appointments as immediately dispatchable production cars.

This packet does not change report code.
