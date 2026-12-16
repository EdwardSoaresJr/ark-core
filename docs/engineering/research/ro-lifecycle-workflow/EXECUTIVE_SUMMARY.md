# Executive summary

Independent architecture review brief for ARK repair-order lifecycle, authorization, Shop Board, technician workflow, and customer portal.

## Question

How should ARK present and enforce the repair-order visit from estimate through commercial close, for shops ranging from a mobile mechanic to a multi-role facility, without sacrificing financial integrity or historical accuracy?

## Answer

Keep one lifecycle authority. Collapse user-facing RO stages to four primary states. Treat operational progress as optional secondary labels plus derived blockers. Authorize and release work at concern / presented-scope level. Do not make the Shop Board a second status engine.

Recommended architecture: **Alternative C — hybrid lifecycle, optional secondary statuses, independently derived blockers.** Independent review accepts C as the foundation, subject to the corrections in this packet. Owner decisions D-01 through D-22 remain unsigned.

## What the code actually does today

Canonical Core (`4e41b9f8`) stores a catalog-backed slug on `repair_orders.status`. Twelve system statuses mix lifecycle, authorization, parts, bay progress, QC, invoicing, and pickup:

`draft`, `estimate`, `waiting_approval`, `approved`, `waiting_parts`, `ready_for_work`, `in_progress`, `quality_check`, `completed`, `invoiced`, `ready_pickup`, `closed`.

Create paths persist `draft`. The first estimate line auto-moves Draft → Estimate through `RepairOrderLifecycleTransition`. Close requires a variant (`paid`, `on_account`, or `lost`). Paid close posts when the invoice is issued and the balance is zero. On-account close posts the remaining balance to Accounts Receivable. Lost close bypasses standard close rules and requires a lost reason.

Authorization is not an RO status. It is concern disposition (`draft` / `recommended` / `approved` / `deferred` / `declined`) plus `ApprovalEvent` records. Production lives on the concern (`production_status`) and, separately, on Repair Actions (`repair_order_work_groups.status`). Those three facts are written by different actions. Worksheet and mobile disposition go through `UpdateConcernDispositionAction`, which records `ConcernDispositionChanged` and skips I0. Portal and staff Record-approval go through `RecordCustomerAuthorizationAction`, which checks I0 before Approved, then writes disposition without that event and without resetting production. Desktop line create omits I0 readiness columns; null bases do not block. Staff Record-approval will not promote later Recommended concerns once any concern is already Approved.

The Shop Board is a projection of the current status’s `advisor_lane_key`. Default lanes are Estimates, Waiting Approval, Waiting Parts, Work in Progress, and Completed. There is no board drag-and-drop writer. Home board cards open the RO. Mobile Kanban uses a column select. Kanban columns cap visible cards at 40. Queue/workboard status chips POST the same lifecycle PATCH and can move a car to Ready Pickup, which stamps `closed_at` and attempts invoice issue. Close from those chips requires RO confirmation. Technician My Bay In Progress membership requires Repair Action ownership. An In Progress RO with only `assigned_technician_id` does not appear there. Waiting Parts on the advisor board follows the stored `waiting_parts` slug; parts pressure chips are a separate derived fact. Catalog sync rewrites system lane `active`, name, and sort order.

Customer estimate pages resolve a **living** snapshot. Waiting Approval is not the portal gate. Any usable estimate token or `/r/{code}` repair-hub access can show Recommended work. Copying a portal link mints a token without moving status. SMS/email send attempts Draft|Estimate → Waiting Approval **after** the token exists. I0 readiness on Core main blocks unresolved pricing on live estimate pages and authorize posts. The repair hub `/r/{code}` does **not** re-check that readiness and does not gate authorization. Hosted pin `800d0e79` lacks I0 entirely.

## Why four primary states work

Shops already think in visit stages: prepare the estimate, do authorized work, finish the work, close the visit. The current twelve statuses force advisors to maintain several overlapping facts as if they were stages. Waiting Parts, Waiting Approval, Ready for Pickup, and Invoiced are conditions or document events. They should not be the spine of the lifecycle.

Draft remains necessary as an internal create/empty-estimate state. Staff should not see it. `RepairOrderStatus::fromSlug()` currently falls unknown slugs back to Draft — that fallback is a migration hazard and must not be reused as a user-facing default.

## Customer visibility

Owner intent: unfinished estimates stay hidden until ready for authorization.

Current behavior fails that test in several ways:

- Recommended concerns are customer-visible as soon as a token or hub code exists.
- Living tokens pick up newly Recommended additional work without a new release.
- Portal-link copy does not move Waiting Approval.
- A logged-in vehicle page mints an estimate token when Recommended work exists, including during WIP.
- Login visit summaries can print a Draft concern title.
- Repair hub access can be minted by document/estimate presentation, portal advertisement, or inspection print, independently of estimate send.
- Inspection share links require publication readiness; hub, login, and staff print QR show recorded findings without that gate.
- Vehicle records can list generated estimate PDFs without a send.
- Notification success is not customer view. First portal open records view; SMS delivery does not.

Deliberate presentation of eligible concern scope is the customer-release boundary. Initial Request Approval may place an Estimates RO in Waiting Approval as a consequence of presentation. Additional recommendations during WIP stay on the WIP RO and need their own release. A copied customer link must never bypass presentation. Staff preview must not mint a customer-usable token. Token or hub existence is not proof that all Recommended work was presented. Waiting Approval is not the portal gate.

## Financial integrity

A status change must not bypass I0 pricing readiness, unknown-cost acknowledgement, authorization, approved-scope restrictions, frozen financial authority, tax authority, invoice integrity, or the payment ledger.

Closed is not the same as paid. Fleet and commercial accounts already close On account with a remaining balance. Vehicle release, invoice posting, payment, and close are distinct events. `OperationalReportDateScope::completedStatuses()` currently treats Closed, ReadyPickup, Invoiced, and Completed as “completed” for `closedBetween()`. A rename without a metric rewrite would silently change historical reporting.

Custom catalog statuses may be marked terminal. Closeout authority runs only when the target slug is `closed`. A custom terminal status can therefore skip paid/on-account rules. That is a confirmed integrity defect.

Authorization revocation writes `waiting_approval` directly, skipping `RepairOrderLifecycleTransition`. That is a competing writer.

Close, post, payment, AR, and invoice issue are separate authorities. Payment does not post. Paid close is the automatic sales-post trigger and can no-op. On-account close skips unfinished-work acknowledgment. Added work on an already Approved concern currently does not block finish.

Estimate → In Progress is a default catalog edge for technician, admin, and advisor. Finished-status authorization checks do not run on that move. Lifecycle start of bay work is not the same as customer authorization, but the current graph allows In Progress before approval.

Authorization, payment, technician clocking, and production are distinct. Recommended default: authorization records Work approved; Start Work or actual production start is Work underway. Current Core advances Approved then Ready for Work after authorization. That is not the recommended default (D-16). Approved future appointments and authorized work awaiting vehicle arrival stay Estimates.

Close must not require fabricating Declined or Deferred for unanswered recommendations. Unanswered recommendations remain follow-up opportunities. Unauthorized work actually performed or invoiced remains the mandatory integrity concern.

Integrity, customer-visibility, and financial defects can be remediated on the current lifecycle before four-state migration. Ledger void, warranty coverage, and full invoicing redesign stay separate.

## Highest-severity existing defects

See [DEFECTS.md](DEFECTS.md). Reviewers should treat these as independent of the proposed architecture:

1. Customer can see and, with an estimate token or logged-in Review estimate, authorize Recommended work without a release action (high).
2. Living estimate links expose newly Recommended additional work during WIP (high).
3. Custom terminal statuses skip closeout authority (high).
4. Repair hub `/r/{code}` shows living estimate content without I0 readiness re-check (high on main; worse on pin).
5. Hosted pin/production lack I0 portal and posting gates (high for hosted shops).
6. Ready Pickup writes status and `closed_at` before invoice issue; I0 `ValidationException` is not caught (high on I0 shops).
7. Retreat after authorization revocation bypasses lifecycle authority (medium-high).
8. Paid close can succeed while posting is blocked, leaving a paid Closed RO out of posted sales (medium-high).
9. Close menus evaluate Paid blocking for every non-lost variant, so On account can look blocked or allowed incorrectly (medium).
10. `closedBetween` counts Ready Pickup / Invoiced / Completed as closed-window completions; Ready Pickup also stamps `closed_at` (medium, reporting).
11. Lost close bypasses standard close rules and can abandon an unpaid issued invoice (medium; may be intentional, must stay explicit).
12. Desktop lifecycle route allows `repair_orders.lifecycle` without `repair_orders.closeout`; catalog close fallbacks can also ignore removed close edges (medium, permission).
13. Invoice refunds are not capped to collected money; invoice void is modeled but not written (medium, ledger/correction).
14. Queue status chips PATCH lifecycle, including Ready Pickup invoice side effects (medium, board).
15. Login portal shows Draft visit titles and mints estimate tokens for Recommended work (high, portal).
16. Inspection publication gate is bypassed on hub, login, and staff print QR (high, inspection share).
17. Vehicle records can serve generated estimate PDFs without send or presentation (medium, portal).
18. Portal home/vehicle can 422 when login token mint hits unresolved I0 pricing (medium).
19. Mobile authorization-exception HTTP is view-gated; the action still refuses technicians (medium, defense in depth).
20. Custom statuses cannot close, and custom finished slugs skip the hardcoded finished-status authorization list (medium).
21. Waiting-parts counts are always zero on Operational Intelligence and Advisor Queue Pressure (medium, reporting).
22. Custom slugs drop from scoreboard buckets, inventory filters, and technician lanes; stalled scoreboard drilldown can TypeError (medium).
23. Worksheet and mobile Approved skip I0 concern readiness (high, I0).
24. Desktop line create omits I0 readiness columns; null bases grandfather as ready (high, I0).
25. Portal/staff authorization and revoke skip disposition events and production reset (medium-high, authorization audit).
26. Staff Record-approval will not authorize later Recommended concerns after the first approval (medium; worksheet remains the staff path and skips I0).
27. Parts production sync runs only on the procurement PATCH, not on line create/update (medium).
28. Testing Package records staff WorkAuthorization while the concern stays Recommended (medium).
29. Repair Action `complete` does not check work-completion authorization (medium).
30. Mobile work list uses Repair Action owner; mobile RO view uses the RO assignee (medium).
31. Flag recognition attributes the RO assignee, not Repair Action owners (medium).
32. Technician In Progress board/Today membership requires Repair Action ownership and ignores Primary Technician (medium-high, technician discovery).
33. Today Assigned work then drops Repair Action owners who are not the Primary Technician (medium).
34. Shop Board `?tech=` matches only the first owned Repair Action, then the RO assignee (medium).
35. Customer-supplied line edit can rewrite procurement without the transition graph; line delete does not resync concern Waiting Parts (medium).
36. Status-catalog sync re-enables and renames system Shop Board lanes (medium, configuration).
37. Blade `===` comparisons against `RepairOrderStatus` never match catalog-backed status, hiding Waiting Parts helper copy and the Ready Pickup closeout warning (medium, UI).
38. Legacy import maps unmapped statuses to Closed without closeout (medium, historical writer).
39. Shop-floor open query omits custom statuses (medium, reporting).

## Industry pattern worth keeping

Tekmetric separates immutable workflow columns/statuses from customizable labels. Approval of at least one job currently moves Estimates → Work-in-Progress in Tekmetric. ARK’s recommended default does **not** copy that auto-advance: authorization is Work approved; Start Work or production start is Work underway, unless a shop enables auto-advance (D-16). Completed is Balance due vs Ready to post. Estimate links can be unshared. Customer view is a distinct event from send.

Shopmonkey keeps commercial status as Estimate / Repair Order / Invoice and lets workflow columns convert those commercial states on drop — a pattern ARK should **not** copy, because a card move would then change financial document type.

Mitchell 1 keeps additional work as Sub-Estimates until Sell Revision transfers approved revisions onto the open RO. That matches ARK’s additional-recommendation problem better than rewinding the whole visit.

## What this packet does not do

It does not implement the new workflow, migrate shops, advance the SaaS pin, deploy, or change Canned Jobs Phase 1b. Owner decisions remain unapproved until signed in [OWNER_DECISIONS.md](OWNER_DECISIONS.md).

## Review request

Review has accepted Alternative C as the foundation, subject to these corrections. Owner still signs the register. Implementation starts with Slice I integrity on the current lifecycle, then presentation, then four-state projection. No slice should ship a board move that authorizes or posts. Remaining owner choices are listed at the end of [OWNER_DECISIONS.md](OWNER_DECISIONS.md).
