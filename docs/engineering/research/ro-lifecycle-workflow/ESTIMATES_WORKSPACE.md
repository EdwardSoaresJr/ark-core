# Estimates workspace

The dedicated Estimates workspace is the advisor sales and estimate-preparation view. It is a first-class full-width operational page. It is not a modal, drawer, or secondary Kanban squeezed into the Shop Board.

Shop Board production columns are a separate projection of the same repair order. One repair order may appear in both workspaces. There is one lifecycle authority, one authorization record, and one financial ledger.

This document records the recommended product shape after the owner-approved four-state lifecycle and four-column production board. Implementation is not authorized.

## Existing surfaces to reuse

Canonical Core `4e41b9f8` already has sales and follow-up machinery. The Estimates workspace should consume those authorities instead of creating a second estimate store.

| Existing surface | Current authority | Reuse |
| --- | --- | --- |
| Shop Board Estimates and Waiting Approval lanes | `app/Ark/Operations/Workboard/JobBoardLaneCatalogDefaults.php` maps `draft`/`estimate` to Estimates and `waiting_approval` to Waiting Approval | Replace those production lanes with a link into this workspace. Keep card, list, and RO Builder navigation. |
| Today pipeline | `TodayPipelineProjection` counts `waiting_approval` estimate totals and Approved / Waiting Parts / Ready for Work as approved-not-started | Keep Today as the personal action surface. Do not copy those slug queries as the workspace membership rule after presentation exists. |
| Estimate follow-up | `EstimateFollowUpLifecycle` already builds call/follow-up candidates from viewed estimates and assigned advisor | Reuse candidate identity and RO Builder URLs. Do not invent a second follow-up queue. |
| Recommendations | `Recommendation`, `RecordRecommendationPresentationAction`, present/decision/follow-up/add-to-estimate routes | Durable follow-up for declined, deferred, and unanswered recommendations. Presentation of a recommendation is not customer authorization and is not estimate-concern presentation unless the concern itself is presented. |
| Approval forecast | `ApprovalForecastProjection` separates added/raised approved-scope work from pending recommendations | Authorization progress and estimate value. |
| RO Builder | `/app/repair-orders/{id}` | Direct open from every row. No duplicate RO. |
| Communications | conversation workspace and estimate send | Customer communication context. Native email remains allowed. SMS delivery remains a Shop concern. |
| Arrival posture | `ArrivalPostureProjection` reads linked appointments | Vehicle availability chip. Appointment Arrived is not production start. |
| Staff navigation | `StaffNavigation`: Operations currently has Shop Board, Attention, Schedule, Communications | Do not add a new top-level section. |

There is currently no dedicated `assigned_advisor_id` on the repair order. Advisor assignment in this workspace is a filter over the existing follow-up owner / advisor lens (`TodayOwnerResolver`, estimate follow-up “assigned advisor”), not a new lifecycle field. If a stored advisor assignment is later required, it is a staffing fact, not a status.

Current recommendation presentation (`PresentRecommendationController`) records a `Presented` event on a `Recommendation`. That is follow-up presentation. Concern-level customer estimate presentation persistence and doorway confidentiality belong in Slice I-A. Slice R later owns Estimates-workspace presentation queues. Do not treat a recommendation Presented event as proof that a Recommended concern was released to a customer token.

## Membership

The workspace lists **opportunities** projected from repair orders and recommendations. It does not create estimate records.

A repair order appears when any of these are true:

- Primary Estimates: unfinished, preparing, presented awaiting first decision, follow-up due, declined/deferred still relevant to the open visit.
- Primary Work in Progress or Completed: additional recommendations awaiting presentation, additional presented recommendations awaiting a customer decision, or unanswered/declined/deferred follow-up that the shop still owns.
- Closed: only as a follow-up opportunity row when an unanswered, declined, or deferred recommendation remains a durable shop opportunity. The closed RO itself does not return to Estimates.

Authorized diagnostic or inspection work in production does **not** remove resulting repair recommendations from this workspace. Brake production stays on Shop Board. The leaking axle seal recommendation stays here.

Complimentary assessments and checked-in vehicles with no authorized billable work appear here as unfinished estimates / check-in context. They do not enter a production Kanban column until authorized work exists. See [SHOP_BOARD_ARCHITECTURE.md](SHOP_BOARD_ARCHITECTURE.md). I-A recovery lives on the existing RO. Ambiguous historical Recommended scope shows a staff review / re-present action there. This later workspace may list those estimates. Customer doorways keep that uncertain scope hidden until intentional re-presentation. Recovery is not a substitute for I-A confidentiality.

## Queues and filters

Default full-width list, with optional grouped view. Not a five-lane Kanban.

Recommended default groups:

1. Unfinished / being prepared
2. Awaiting first approval
3. Additional recommendations awaiting presentation
4. Additional recommendations awaiting approval
5. Follow-up due
6. Declined / deferred follow-up

Search by RO number, customer, vehicle, plate, VIN fragment. Sort by age, promised time, estimate total, last customer activity, follow-up due. Filter by advisor, presentation state, authorization progress, vehicle availability, and additional-approval on active ROs.

Each row shows vehicle and customer, RO number, queue reason, estimate value, authorization progress, communication context, vehicle availability, advisor, and an Open RO action. Do not overload the row with every production chip.

## Counts

| Count | Meaning | Must not |
| --- | --- | --- |
| Shop Board Estimates badge | Unique open repair orders with at least one advisor estimate action | Count production vehicles, sales dollars, or recommendation rows |
| Workspace header | Unique repair orders currently matching the workspace query | Double-count the same RO because it has three recommendations |
| Queue / group counts | Unique repair orders in that group | Sum group counts as if groups were disjoint when an RO has both follow-up and additional approval |
| Opportunity counts | Individual estimate or recommendation opportunities | Appear in Shop Board vehicle counts or sales metrics |

Example: one WIP RO with two unpresented additional recommendations is **1** in the Shop Board Estimates badge, **1** in the workspace header, **1** in “awaiting presentation,” and **2** opportunity rows if the list is expanded to opportunities. Shop Board In Progress still counts that same RO once.

## Navigation

Required:

- Shop Board chrome: prominent `Estimates (N)` control with the unique-RO actionable count, keyboard-reachable, not color-only.
- Estimates workspace: obvious `Back to Shop Board` return path.
- Row action: open the existing RO Builder.

Recommended primary navigation, without a new section:

- Advisors and owners (`operations.access`): Operations item `Estimates` immediately after Shop Board. Shop Board remains the production home.
- Technicians without `operations.access`: no Estimates workspace. Their Shop Board stays `/app/workboard`.

Issue #388 later adds Needs Attention to the shared header. That control is not this workspace. The Estimates count is a sales-queue count, not an attention count.

## Permissions

View: `operations.access` plus `repair_orders.view`. Mutating estimate, present, send, authorize, copy-link, re-present, and revoke remain `repair_orders.manage`. Default technicians must not present, send, copy, or authorize through this workspace. Lifecycle permission must not present work.

## Dual appearance example

1. Customer authorizes initial brake repairs.
2. Technician starts those repairs. Shop Board shows In Progress.
3. Technician discovers a leaking axle seal. Advisor prepares the additional recommendation.
4. Brake repairs remain In Progress on Shop Board.
5. The additional recommendation appears in Estimates.
6. Customer approval expands authorized scope. Production does not regress to Estimates or Waiting Approval.

## Non-goals

- No second lifecycle engine.
- No Publish button.
- No copied customer link that bypasses presentation.
- No duplicate RO, revenue, balance, history, or authorization state.
- No Issue #388 attention drawer implementation in this slice.
