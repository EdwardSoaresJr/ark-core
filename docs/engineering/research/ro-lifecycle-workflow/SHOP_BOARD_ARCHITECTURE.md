# Shop Board architecture

## Current behavior

Default lanes (`JobBoardLaneCatalogDefaults.php:23-66`):

1. Estimates
2. Waiting Approval
3. Waiting Parts
4. Work in Progress
5. Completed

Placement: `JobBoardLaneCatalog::columnKeyForRepairOrder` reads the status definition’s `advisor_lane_key`, skips terminal/inactive/`show_on_advisor_board=false`, and falls back to lane mapping. Draft and Estimate map to Estimates. Quality Check maps to Work in Progress. Closed maps to no column. Unrecognized custom lane keys fall to the first configured lane (`JobBoardListPageBuilder.php:132-134`). Waiting Parts column membership is the stored `waiting_parts` slug. `partsPressure()` is a separate approved-parts chip (`RepairOrder.php:935-958`) and does not move the card. An Approved RO with unresolved parts stays on Work in Progress. Waiting Approval stays on its lane even with unresolved approved parts.

Filters: search, technician, sort, list vs cards (`JobBoardListPageBuilder`). Technician match uses the first owned Repair Action, then `assigned_technician_id` (`:329-339`). A later Repair Action owner is missed (DEF-62).

No Shop Board drag-and-drop writer was found. `ark-job-board-layout.js` switches List/Cards only. Home kanban cards are a read projection: the status badge links to the RO (`home-board-kanban.blade.php`, `home-board-card.blade.php`). Mobile Kanban uses a column select (`home-board-kanban.blade.php:16-22`). Kanban columns cap visible cards at 40; counts stay exact (`JobBoardListPage.php:22`). Cards ignore List lane tabs; search and technician filters still apply.

Technician `/app/workboard` uses four pressure bands, not the advisor five lanes. In Progress membership requires Repair Action ownership (DEF-60). Waiting Parts and Quality Check are visible to every technician. Custom technician-board slugs are queried, then dropped from lanes (DEF-45).

Queue and technician workboard cards, intake qualification cards, and conversation context menus render `lifecycle-status-menu`. That menu POSTs `operations.repair-orders.lifecycle.update` for ordinary moves (`lifecycle-status-menu.blade.php:62-69`). Close choices send the user to the RO for confirmation (`RepairOrderLifecycleSelectProjection::boardMoves`, `:222-241`). A chip can therefore move an RO to Ready Pickup, stamp `closed_at`, and attempt invoice issue without opening the builder. Close still cannot silently post from the chip.

Technician board uses different lane groups (`RepairOrderStatusCatalogDefaults::technicianWorkboardLanes`).

Close options on those menus inherit the select-cache close check, which ignores the close variant (DEF-21). Server PATCH remains the authority.

Settings: lane name, color, sort, active; at least one active lane. Custom statuses can create their own lane. Status-catalog sync rewrites system lane `active`, name, and sort order, preserving only color (DEF-64).

## Recommendation

Keep the five familiar default columns. They are **projections**, not a second status engine.

| Column | Placement rule |
| --- | --- |
| Estimates | Primary Estimates, including presented work still awaiting a decision if the Waiting Approval column is not used, and authorized-not-started cars under the default D-16 recommendation. Waiting Approval column remains the first-estimate queue of presented unapproved work (D-03). |
| Waiting Approval | Primary Estimates or WIP **and** presented work awaiting decision. WIP cars with additional approval stay visible here **or** in WIP with an approval chip — owner decision D-13. Recommended: stay in WIP, Waiting Approval column also lists them as a filter/lane overlay so additional approval is not lost. Simpler default: WIP column with Waiting Approval chip; Waiting Approval column includes Estimates-stage waiting cars only. |
| Waiting Parts | Primary WIP **and** remaining authorized work blocked on parts. If some Repair Actions can proceed, prefer WIP with a parts chip rather than hiding the car in Waiting Parts. |
| Work in Progress | Primary WIP and not solely parked by the Waiting Parts rule above. Authorization without Start Work is not WIP under the default recommendation. |
| Completed | Primary Completed. Closed stays off the board. Recent pickup overflow can remain a Completed subview. |

Configurable: column order, names, colors, enable/disable extra columns, map optional labels to columns. System columns Estimates / WIP / Completed should remain available even if renamed.

## Persisted vs derived

Board column is a **derived projection**. Do not persist `board_column` on the RO. Persist primary state, optional label, and the facts that derivation needs.

Manual movement: if drag-and-drop is later added, drop target requests a lifecycle or label change through `RepairOrderLifecycleTransition` / label writer. Dropping on Completed runs completion gates. Dropping on Closed is forbidden or opens the close dialog. Dropping never authorizes, posts, or captures payment.

Current home board has no drag. Queue status chips are already lifecycle moves, including Ready Pickup side effects. Do not add drag, and do not let chip moves authorize, post, capture payment, or skip invoice-issue failure handling. Chip Ready Pickup must use the same visible invoice-failure rules as the RO menu.

## Multiple simultaneous blockers

Card shows primary state, one operational label, and at most two blocker chips (parts, approval, unpaid, unassigned, authorized-not-started, unanswered follow-up). Overflow in the RO, not a wall of badges.

Unassigned work: filter, not a column, unless the shop adds a custom column mapped from the Awaiting Technician label.

## Completed and closed visibility

Completed remains on the board until Closed or until the shop’s pickup overflow rule. Closed never occupies a default column. Archived labels do not remove the card; they fall back to the primary column.

## Technician and advisor filters

Keep tech filter. Match every Repair Action owner, not only the first owner. Add unassigned filter. Advisor filter only if assignment of advisor exists as a stored field; this review did not treat advisor assignment as a lifecycle status. Technician My Bay must use the same assignment unit as the technician’s RO view and production writes.

## Contradiction to avoid

A Waiting Parts **column** that requires the RO status `waiting_parts` will disagree with derived parts truth. After migration, column membership must follow derived approved-parts blockers, with optional label as a hint.
