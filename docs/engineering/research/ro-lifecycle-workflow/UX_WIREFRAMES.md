# UX wireframes

Concepts only. Use existing Tabler operations chrome. No new design system. Not implemented. WCAG 2.2 AA remains the target; these sketches are not an accessibility claim.

## Current UX problems (source)

- Lifecycle dropdown lists many overlapping statuses (`repair-order-lifecycle-select.blade.php`).
- Draft appears as a real status on intake/create paths.
- Concern disposition, concern production, and Repair Action status can all be edited as if they were the same workflow. Repair Action `complete` can be saved without completing the concern.
- Worksheet Approved and Record-approval look like the same customer decision. They are different writers: only Record-approval currently enforces I0.
- Customer View / portal link can expose work before Waiting Approval.
- Board cards show status badges from the catalog slug.
- Hidden Ready for Work and Invoiced still exist in persistence and some boards/reports.
- Mobile lifecycle is advisor-gated; technician production is a separate control. That split is good; the labels are still duplicated.

## Desktop RO header (proposed)

```
┌──────────────────────────────────────────────────────────────────────────┐
│ RO 1042   Civic 2018   Lee                                                 │
│ [Work in Progress]  Waiting Parts   ·  Approval needed  ·  Balance $0     │
│ Advisor: Sam    Tech: Jordan (brakes), Riley (tires)                       │
│ [Request approval] [Complete work] [More ▾]                                │
└──────────────────────────────────────────────────────────────────────────┘
```

Primary state is the first badge. One optional label. At most two blocker chips. Contextual actions replace a 12-item status menu. More contains retreat, On Hold, Close, Lost.

## Desktop concern card

```
┌ Brakes ──────────────────────────────── Approved · In progress ┐
│ Pads ordered · Jordan                                           │
│ Labor / parts lines                                             │
└─────────────────────────────────────────────────────────────────┘
┌ Axle seal ──────────────── Recommended · Not presented ─────────┐
│ Internal pricing                                                │
│ [Present recommendation]                                        │
└─────────────────────────────────────────────────────────────────┘
```

Draft concerns show as internal. Presented Recommended shows Pending for the customer decision, matching current `decisionLabel`.

## Desktop Shop Board

Keep five columns. Cards:

```
Civic · Lee
WIP · parts
Jordan
```

Click opens RO. No drag in first slices. Filters: tech, unassigned, approval, parts. Current `?tech=` can miss a second Repair Action owner. Mobile board uses a column select, not drag.

## Contextual actions

| State | Primary action |
| --- | --- |
| Estimates, unpresented | Request approval |
| Estimates, presented | Record authorization / wait |
| Estimates, authorized, not started | Start work |
| WIP, authorized, production underway | Complete work when authorized production is done |
| WIP, production done | Complete work |
| Completed, unpaid | Take payment |
| Completed, paid or on account | Close. Unanswered recommendations do not require Declined or Deferred. |
| Closed | View invoice / AR |

Names are candidates, not approved copy. Prefer verbs over status maintenance.

## Mobile (technician)

```
Today
Civic · brakes
[Start] [Waiting parts] [Complete]
Latest update: …
```

Technician does not see Close or Request approval unless granted manage. Production actions stay on the concern/RA. Do not add a second status dropdown. Current My Bay In Progress cards require Repair Action ownership, so a Primary Technician with no Repair Action owner can miss the car.

## Mobile (advisor)

```
RO header: WIP · approval needed
[Present] [Call] [Authorize]
Concerns stacked
[Complete] [Close] in overflow
```

## Customer portal

Unpresented: inspection/status only if hub policy allows; no prices.  
Presented: current estimate portal authorize UI.  
Additional work: only presented concerns appear; prior authorized work remains as Approved.  
Staff preview of the estimate page currently does not mint a token. Inspection and payment staff previews currently mint hour-long customer-usable tokens; future preview must not.

## Settings

Workflow settings already exist behind `settings.manage`. Proposed extra: enable secondary labels, QC required, optional auto-advance on authorization for same-day work when the vehicle is present. Default auto-advance off. Board lane editor remains.

## Terminology

Use Repair Order, Concern, Repair Action, Estimate, Invoice. Do not introduce Publish, Job Ticket, or a new board noun. Shop Board stays Shop Board.
