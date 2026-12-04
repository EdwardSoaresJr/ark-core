title:	Mobile mechanic first-class workflow: field appointments, travel and on-site repair orders
state:	OPEN
author:	EdwardSoaresJr (Edward Soares Jr.)
labels:	
comments:	1
assignees:	
projects:	
milestone:	
number:	95
--
## Context
Mobile mechanics are a first-class ARK SaaS customer type, including an expected early external customer. Use the same ARK Core workflow and configurable shop templates; do not fork a mobile product or create per-tenant custom code.

## Goal
A one-person or multi-technician mobile operation can accept, dispatch, perform and close a job at the customer's location without pretending every visit is a bay drop-off.

## Discovery and proposed requirements
- Shop setup/template for mobile, fixed-location, and hybrid operations; defaults must remain configurable per shop.
- Service location on appointments and ROs (customer address, fleet yard, roadside, or another site), with contact, access notes, and privacy safeguards; distinguish the service address from billing/customer address.
- Visit modes and check-in/check-out adapted to arrival, on-site work and departure while retaining approvals, estimates, invoices, payments, inspections, photos, and authorization history.
- Assign field technicians, appointment windows, travel/buffer times, operating/service areas, and realistic daily capacity; no mandatory bay/lift.
- Technician-friendly mobile UI with day view, next stop, location, customer contact, and status changes; respect existing permissions.
- Communications and reminders use only existing SaaS-managed service infrastructure and entitlements; don't invent Core-hosted messaging dependencies.
- Confirm current schedule/RO/Job Board/Today data models and integration points before implementation.

## Acceptance criteria (to refine after audit)
- A mobile shop can create and complete an on-site RO end to end with the standard financial and approval invariants.
- Scheduling supports address-based visits and technician capacity without requiring a fixed-shop bay.
- Hybrid/fixed-location shops retain today's behavior unchanged.
- Tenant isolation and address privacy hold across the schedule, portals, notifications and API.
- Real mobile-mechanic pilot validates the workflow before declaring complete.

## Scope boundary
Design and gap audit first; sequence small Core vs SaaS PRs with clearly identified owners. Do not implement a new maps provider, tracking system, or separate mobile product in this discovery issue. Route intelligence/optimization is a planned **included SaaS capability**, not a mandatory external paid add-on for the shop; exact MVP algorithm and usage economics still need design. Related: #96.

## Decisions and earlier requirements recovered from prior planning (2026-11-01)

**Ownership / architecture:** Core remains authoritative for its existing appointment calendar, ROs and financial workflow. SaaS owns mobile dispatch decisions, service-area/geographic scheduling, travel/routing intelligence, route optimization and coordination. Do not introduce a second conflicting calendar of record or mutate Core scheduling semantics behind its back. Specify the Core/SaaS contract before coding; use SaaS configuration/entitlements for hosted features. Mobile mechanic, mobile tire, roadside, fleet and hybrid workflows are profiles of the same system.

**Daily visit model:** Distinguish a scheduled **field visit/stop** from an RO: a visit needs assigned tech/crew, service location, planned arrival window, estimated service duration, travel buffer, status, actual arrival/departure and optional return visit. A visit can relate to one or more ROs/vehicles (see #96). Start with a usable daily appointment/stop list, assignments and basic travel planning; later consider skills, parts availability and optimized sequencing. Fixed-shop appointments remain intact.

**Pilot acceptance:** Validate with the first one-person mobile mechanic customer (expected at the normal $99/month price) as well as a one-bay shop. The mobile pilot must book a service address, plan travel, perform inspection, estimate, record customer authorization, finish repairs and collect payment onsite. No required physical bay, fixed street address for the job, or separately maintained mobile codebase.

**Calendar integrations:** Earlier planning requested an ARK appointment calendar with optional sync to the shop's shared Google Calendar and individual technicians' Google Calendars. Define authoritative source, sync direction, deduplication, conflict behavior, tenant credentials and opt-in controls; do not silently assume bidirectional sync or make Google a prerequisite for MVP.

**Field staff communications:** An earlier ARK Staff Flutter/mobile-client direction included customer calls, SMS/photos, voicemail and customer history for mobile technicians. This is a related SaaS communications/mobile-app requirement, not authorization to build it in this dispatch PR. Current provider rules are ARK-managed services, with proper entitlements; don't revive unrestricted BYO telephony. Earlier call-flow decision: AI/service advisor first, then human ring group, then mobile mechanic PSTN/softphone fallback when unanswered (not immediate bypass to technician).

**Product/pricing:** Intelligent mobile routing/optimization was intended as a feature of the approximately $99/month SaaS product rather than a separate mandatory add-on. Account for API/meters and any published fair-use/credits policies in later design; manual stop ordering and basic scheduling must keep working when mapping services are unavailable. This issue does not authorize a new charge or provider commitment.

**Future, not MVP:** Marketplace/nearby-provider dispatch and consumer provider matching were previously explored, but are not launch requirements. Keep them separate from shop-owned field dispatch.


---
## Owner priority update — 2026-11-17: SaaS-only mobile-first build

This issue is now part of the **active mobile-mechanic / very-small-shop priority track**. The owner explicitly directs that **all NEW mobile/field-service scheduling UX, My Day, dispatch, routing, travel, service-area and fleet coordination upgrades belong in ark-stancl SaaS, NOT ark-core**. Reuse existing Core appointment/RO APIs as stable dependencies; no Core implementation PRs in this campaign, no competing authoritative calendar. Where Core contract gaps exist, document them rather than mutating Core.

**Owner-approved conceptual My Day mockup and full developer brief:** [Draft PR #282](https://github.com/EdwardSoaresJr/ark-stancl/pull/282) — [SVG mockup](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/my-day-reference.svg) · [SaaS-only implementation direction](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/README.md).

Sequence: one-person mobile mechanic and one-bay shop first; usable daily stops and routing basics before advanced optimization or fleet complexity. Preserve shop-configurable mobile/fixed/hybrid behavior; no paid routing provider or production deployment without approval. This prioritization supersedes this issue's earlier discovery-only sequencing for the next development campaign, but does not authorize unrelated production changes.

---
## Additional owner decisions — weekly operating system (2026-11-17)

The scheduling product must support two modes: fixed confirmed slots **and** a **collect jobs for next week → Sunday draft planning → publish customer day/windows** workflow, inspired by the owner's description of Ben at Three T's Mobile Mechanic in Ocala. Unscheduled accepted work is **not** a confirmed appointment. Draft moves do not notify customers.

**Shop-configurable work-ordering rules:** hard constraints (customer appointment promises, staffing, time windows, travel feasibility) versus soft preferences (known-duration brake jobs before open-ended diagnostics; morning/afternoon blocks; minimize driving; leave emergency buffer; part readiness). Shop sets priorities; human overrides suggestions.

**Drag-and-drop:** My Day order, day timeline/technician assignment, week planner across days; manual reorder, accessible touch/keyboard alternative, undo and conflict/route buffer previews. Moving confirmed/published work requires a confirmation/communication decision, never silent customer notification.

**Scheduled customer communications:** day/week bulk personalized SMS/email, one-tap tomorrow reminders and shop-configured 24h/1h notices; eligibility/consent and delivery tracking. See [#283](https://github.com/EdwardSoaresJr/ark-stancl/issues/283).

**Daily/weekly consolidated parts shopping:** cross-RO requirements, supplier grouping, deduped quantities, existing PartsTech cart integration, readiness/backorder signals **before** publishing schedule; RO financial/source lines never merged. See [#284](https://github.com/EdwardSoaresJr/ark-stancl/issues/284).

**Concept references (not screenshots of implemented app):** [Sunday week planner](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/sunday-week-planner-reference.svg), [appointment messaging](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/appointment-messaging-reference.svg), [parts planner](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/parts-planner-reference.svg), [original My Day](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/my-day-reference.svg). Full [owner feature notes](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/weekly-operations-roadmap.md) and [draft reference PR #282](https://github.com/EdwardSoaresJr/ark-stancl/pull/282).

These are **SaaS-only** new capabilities; preserve existing Core appointment/RO/purchasing authorities via existing interfaces. No Core PR, paid provider or production deploy is authorized by this product-spec update.


---
## Owner correction — capability-based configuration, not permanent shop-type radios (2026-11-17)

**Supersedes previous wording that implies the shop must select one mutually exclusive “full bay shop / solo repair shop / mobile mechanic / hybrid” operating mode.** Those categories should **NOT** gate features or hard-code operational behavior.

- Offer **optional onboarding presets** as suggested default sets only, not business identity. Shops can skip presets and freely toggle or customize individual capabilities later. Changing presets should not silently overwrite an established shop's settings or data.
- Capability examples: service addresses/field visits, navigation/routing, drag-drop day/week planning, bay/lift scheduling, technician assignments, automatic/bulk appointment reminders, fleet multi-vehicle stops, inventory and purchasing views. Show only relevant controls when configured, but make available capabilities discoverable.
- **Parts purchasing example:** Per-RO only, consolidated day/week cross-RO planner, **or both at once**. These are workflow/view preferences over authoritative existing RO purchasing data, not duplicate ledgers. A shop can use consolidated Sunday buying and per-RO midweek exceptions.
- Separate **feature entitlement/availability** (what the subscription permits) from **shop preferences** (what the owner enables) and **operator permissions** (what staff may access). Avoid restricting shop choices based on labels such as “mobile mechanic.”
- Make enabled settings interoperable and support safe combinations. Existing shops must keep current behavior unless an owner explicitly changes settings. Provide configuration migration/defaulting without silent toggles or destructive transitions.
- **SaaS-only** new features/configuration. Existing Core appointment/RO/parts authority remains unchanged; no Core modifications. No implementation/deployment authorized by this issue edit.

Reference design draft: [PR #282](https://github.com/EdwardSoaresJr/ark-stancl/pull/282).


---
## Owner decision — Rolling scheduling is the recommended default (2026-11-17)

**Rolling scheduling** is the primary recommended experience for mobile mechanics and small shops. Work arrives continuously; the shop can queue, prioritize, schedule, move, and confirm it at **any time**. No weekly planning day (including Sunday) is hardcoded or required. Shops may optionally choose a preferred planning day, manage a whole week in one batch, or book fixed appointments as they arrive. These methods can coexist without changing immutable shop type.

**Approved conceptual visual reference:** [Rolling Schedule / Schedule & Dispatch SVG](https://github.com/EdwardSoaresJr/ark-stancl/blob/docs/mobile-field-first-reference-2026-11/docs/product/mobile-field-service/rolling-schedule-reference.svg). This is a real committed SVG illustration, **not an actual ARK app screenshot**. Also see [draft reference PR #282](https://github.com/EdwardSoaresJr/ark-stancl/pull/282).

### Required behaviors
- Persistent **unscheduled work queue** next to rolling calendar/day/week views. Accept customer requests without assigning/promising a day or time; store customer availability, job details, duration uncertainty and parts readiness without manufacturing a confirmed appointment.
- Drag or otherwise assign unscheduled work to tomorrow, next Tuesday, or weeks ahead. Support rolling 7 days, day, week and month views; do not use a mandatory Monday–Sunday batch as the source of truth.
- **Draft scheduling**, **publishing proposed arrival windows**, **customer notification**, and **customer confirmation** are distinct actions/states. Allow publication of a single appointment, selected appointments, or a batch, at arbitrary times; drafts must never silently trigger customer notices.
- Maintain the Core calendar's authority for confirmed appointments; design SaaS-side queue/draft semantics without creating a competing authoritative appointment calendar. Reconcile changes and keep explicit scheduling commitments safe.
- Drag-and-drop (touch-friendly, accessible move alternative, undo) and configurable hard/soft scheduling preferences still apply; check travel/capacity/part conflicts and show consequences before applying confirmed-time changes.
- Make rolling mode a suggested default, **not an enforced operating profile**. Capability toggles remain composable; fixed-location and hybrid shops may use the same queue.

**Acceptance:** A solo mechanic queues a new request Wednesday, assigns an uncommitted slot for next Tuesday, publishes just that appointment Thursday, changes another draft Friday, and continues adding/moving work without a weekly planning ritual or unintended notifications. No Core changes, paid map integrations, or production deployment authorized by this requirements update.

