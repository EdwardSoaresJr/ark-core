# Shop Board architecture

The former five-column default — Estimates, Waiting Approval, Waiting Parts, Work in Progress, Completed — is superseded.

Factory-default **production** columns, owner-approved:

1. Waiting Parts
2. Ready for Work
3. In Progress
4. Completed

Estimates and Waiting Approval leave the default production Kanban. Advisors use the dedicated Estimates workspace. See [ESTIMATES_WORKSPACE.md](ESTIMATES_WORKSPACE.md).

Primary lifecycle states are not these columns. One RO may appear on Shop Board and in Estimates at the same time.

## Current behavior

Default lanes today (`JobBoardLaneCatalogDefaults.php:23-66`): Estimates, Waiting Approval, Waiting Parts, Work in Progress, Completed. Placement follows `advisor_lane_key`. Waiting Parts membership is the stored `waiting_parts` slug. Parts pressure chips are separate and do not move the card.

There is no Shop Board drag writer. Cards open the RO. Queue status chips PATCH lifecycle and can trigger Ready Pickup invoice side effects.

Current Kanban CSS wraps: two columns from ~520px content, three from ~780px, five from ~1200px (`resources/css/tabler.css` `.ark-job-board-kanban-track`). That wrap is the defect E-15 forbids. Mobile already uses a column select and shows one lane. Keep that mobile pattern. Desktop must stay one horizontal row with independent board overflow and no page-wide horizontal scroll.

Technician `/app/workboard` uses four pressure bands. In Progress membership requires Repair Action ownership (DEF-60). `?tech=` matches only the first Repair Action owner (DEF-62). Catalog sync rewrites system lane active/name/sort (DEF-64).

## Production column rules

Evaluate **authorized remaining work** at concern and Repair Action level. Do not use simplistic any/all part counts as the only rule. Do not invent certainty from a procurement flag.

### Waiting Parts

Authorized remaining work cannot proceed because required parts are unavailable: sourcing, ordering, delivery, or replacement, and no other authorized work can proceed.

A deposit alone does not qualify.

If one concern is parts-blocked and another authorized concern can proceed, do **not** park the whole RO in Waiting Parts.

### Ready for Work

Authorized work is available to begin and has not started.

Examples: labor-only repair; required parts already available or received; at least one authorized concern can proceed despite other concerns awaiting parts.

Vehicle availability is separate. A future appointment or a vehicle not physically at the shop is not immediately dispatchable. Show **Awaiting Vehicle** or the existing arrival-posture chip. Recommended: those cars are not Ready for Work until the vehicle is present.

### In Progress

Authorized production work has actually started.

Do not use In Progress because a customer approved an estimate.

Authoritative commencement evidence, in order of preference:

1. Staff Start Work on authorized work.
2. Concern `production_status = in_progress` on an authorized concern.
3. Repair Action start / `in_progress` on authorized work.

A running technician clock is not required and is not sufficient by itself. Clock-in is attendance. Payment and deposits are not commencement.

An RO can remain In Progress while paused, awaiting additional approval, or experiencing partial parts delays, if aggregate authorized work has started and the whole remaining job is not solely blocked.

Work that started and later becomes entirely parts-blocked: keep the historical commencement timestamp; place the card in Waiting Parts; when parts enable work again, return to In Progress because commencement already happened, unless the shop’s automation mode asks the advisor.

### Completed

Applicable authorized production is complete and required verification or review is satisfied.

Payment, invoicing, customer notification, and pickup are chips, not column authority. Closed leaves the board.

## Simultaneous projections

Example: brakes authorized and started; axle seal recommendation prepared. Shop Board keeps In Progress. Estimates workspace lists the additional recommendation. Approval expands authorized scope without regressing production.

Checked-in vehicles with no authorized billable work, complimentary assessments, and customers occupying space while deciding: Estimates workspace plus an On-site / Awaiting decision strip or filter. Do not add a fifth mandatory Kanban column without owner approval. Do not hide a physically present vehicle that is performing authorized diagnosis merely because repair recommendations are unapproved.

## Count semantics

| Surface | Count |
| --- | --- |
| Shop Board column | Unique repair orders in that production placement |
| Shop Board Estimates badge | Unique repair orders with an advisor estimate action |
| Estimates workspace header | Unique repair orders in the sales query |
| Opportunity expansion | Individual recommendations or estimate opportunities |

A dual-listed RO is one vehicle and one financial record. Sales, posted revenue, and production car counts never add the Estimates appearance.

## Cards, list, and overflow

Preserve Board, List, and Cards. Cards remain a compact production card, not a second worksheet.

Card content, at most:

- Vehicle and customer
- Technician assignment
- Parts availability chip
- Promised completion if present
- Production commencement / Ready for Work distinction
- Vehicle availability
- Additional approval indicator
- Completed: pickup and payment chips

Do not overload every data point. Click opens the RO. No drag in first slices.

Owner-configurable column names, colors, order, and extra mapped columns remain presentation. They are not lifecycle or financial authority. System columns above remain available even if renamed. Catalog sync must not restore a deactivated system lane.

## Manual movement

If drag is later added, drop requests a lifecycle or label change through authority. Dropping never authorizes, posts, or captures payment. Current queue chips must use the same gates as the RO menu, including visible Ready Pickup invoice failure.

## Technician filters

Match every Repair Action owner and Primary Technician according to the documented assignment unit. Do not keep DEF-62’s first-owner-only match.

## Contradiction to avoid

A Waiting Parts column that requires the stored `waiting_parts` slug will disagree with derived remaining-work truth. After migration, column membership follows derived authorized remaining work. Receipt of parts does not establish In Progress. One blocked concern does not block the others. Additional approval does not regress production.
