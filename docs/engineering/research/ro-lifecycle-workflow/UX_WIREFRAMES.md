# UX wireframes

Concepts only. Existing Tabler operations chrome. Not implemented. WCAG 2.2 AA remains the target; these sketches are not an accessibility claim.

The former five-column Shop Board sketch is superseded.

## Current UX problems (source)

- Lifecycle dropdown lists overlapping statuses.
- Draft appears as a real status on intake/create paths.
- Concern disposition, concern production, and Repair Action status can disagree.
- Customer View / portal link can expose work before presentation.
- Board cards show catalog slug badges.
- Desktop Kanban wraps columns under each other from the current container-grid CSS.
- Hidden Ready for Work and Invoiced still exist in persistence.

## Desktop RO header (proposed)

```
┌──────────────────────────────────────────────────────────────────────────┐
│ RO 1042   Civic 2018   Lee                                                 │
│ [Work in Progress]  In Progress   ·  Approval needed  ·  Balance $420     │
│ Advisor: Sam    Tech: Jordan (brakes)                                      │
│ Vehicle: On site     Promised: 4:30                                        │
│ [Present recommendation] [Complete work] [More ▾]                          │
└──────────────────────────────────────────────────────────────────────────┘
```

Primary state is the first badge. Production placement is a second fact, not a second lifecycle. At most two blocker chips. Contextual actions replace a 12-item status menu.

## Desktop concern card

```
┌ Brakes ──────────────────────────────── Approved · In progress ┐
│ Pads received · Jordan                                          │
│ Labor / parts lines                                             │
└─────────────────────────────────────────────────────────────────┘
┌ Axle seal ──────────────── Recommended · Not presented ─────────┐
│ Internal pricing                                                │
│ [Present recommendation]                                        │
└─────────────────────────────────────────────────────────────────┘
```

The axle seal stays internal until presented. The RO stays Work in Progress / In Progress.

## Desktop Estimates workspace

Full-width page. Not a drawer.

```
┌ Estimates                                              Shop Board → ┐
│ Search ________   Advisor ▾   Queue ▾   Sort ▾                      │
│ 12 repair orders · 19 opportunities                                 │
├─────────────────────────────────────────────────────────────────────┤
│ Awaiting first approval                                             │
│ Civic · Lee    $1,240   Presented 2h ago   On site   [Open RO]      │
│ Additional recommendations                                          │
│ Accord · Ng    Axle seal not presented   WIP In Progress  [Open RO] │
│ Follow-up                                                           │
│ F-150 · Diaz   Cabin filter unanswered  Closed Paid     [Follow-up] │
└─────────────────────────────────────────────────────────────────────┘
```

Shop Board chrome:

```
Shop Board    [Estimates 12]    Board | List | Cards
```

`Estimates 12` is unique repair orders needing advisor estimate action. Return path is explicit.

Navigation: Operations keeps Shop Board. Advisors also get Estimates immediately after Shop Board. No new top-level section.

## Desktop four-column production Shop Board

One horizontal row. Independent board overflow. No wrap. No page-wide horizontal scroll.

```
Shop Board   [Estimates 12]   Board | List | Cards     Tech ▾  Available
┌──────────────┬──────────────┬──────────────┬──────────────┐
│ Waiting      │ Ready for    │ In Progress  │ Completed    │
│ Parts    3   │ Work     4   │          6   │          2   │
│              │              │              │              │
│ F-150        │ Civic        │ Accord       │ RAV4         │
│ pads ordered │ brakes ready │ brakes       │ pickup       │
│ On site      │ On site      │ + approval   │ unpaid       │
│ Jordan       │ not started  │ Jordan       │              │
└──────────────┴──────────────┴──────────────┴──────────────┘
Scheduled / Awaiting Vehicle: 2   On site, no authorized billable work: 2   [View]
```

Four columns give more usable card width than the previous five- or six-column proposals. If a shop adds mapped columns, the board scrolls horizontally inside the board scroller only.

Civic in Ready for Work is on site, authorized, and not started. A tomorrow appointment is scheduled / Awaiting Vehicle visibility. It is not a Ready for Work card.

Accord stays In Progress while the axle seal waits in Estimates.

The scheduled strip and the on-site strip are visibility, not a fifth Kanban column. Ready for Work counts are immediately dispatchable cars only.

## Mobile advisor

```
Shop Board
[Estimates 12]
Column: In Progress ▾
Accord · Ng
In Progress · approval
[Open]

Estimates
Awaiting approval
Civic · Lee  $1,240
[Open RO]
[Back to Shop Board]
```

Mobile uses the existing column select, not squeezed four columns. Estimates is a full page, not a board tab squeezed under production lanes.

## Mobile technician

```
Today
Available now
Civic · brakes
Ready for Work
[Start]
Scheduled
Outback · oil  tomorrow  Awaiting Vehicle

Latest update: …
```

Technician does not see Close, Request approval, or the Estimates sales workspace unless granted. Production actions stay on the concern/RA. Clock is not Start. Dispatch lists separate immediately available work from scheduled work.

## Customer portal

Unpresented: no prices or unpresented Recommended work on any doorway, including customer display and email PDF.
Presented: current authorize UI at the complete presented commercial revision.
Additional work: only presented concerns appear; authorized brakes remain Approved.
Ambiguous historical Recommended scope stays hidden until staff re-present on the existing RO.
Modified presented work shows the last presented revision until re-presented.
Staff preview mints no customer-usable token.
Re-present is distinct from sending another SMS or email.

## Settings

Existing workflow settings behind `settings.manage`. Proposed extras: labels, QC, automation mode Automatic / Ask advisor / Notify only, auto-advance. Default In Progress auto-advance off. Ready for Work and Waiting Parts are projections, not automatic lifecycle transitions. Board lane editor remains. Mandatory safeguards cannot be disabled.

## Terminology

Use Repair Order, Concern, Repair Action, Estimate, Invoice, Estimates, Shop Board. Do not introduce Publish. Issue #388 Needs Attention is a later header control, not this board sketch.
