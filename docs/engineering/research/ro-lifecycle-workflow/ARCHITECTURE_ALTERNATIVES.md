# Architecture alternatives

Three alternatives were evaluated against current code, not against a greenfield shop system.

## A. Primary lifecycle plus persisted secondary operational status

Four primary states stored on the RO, plus one persisted secondary status (Waiting Approval, Waiting Parts, Ready for Pickup, custom labels).

**Strengths:** Closest to today’s catalog. Advisors keep one dropdown. Board can map secondary slug → column. Migration can keep existing slugs as secondary values.

**Weaknesses:** Recreates the current problem: one secondary field cannot represent Waiting Approval on a new recommendation while parts are outstanding on authorized work. Multiple simultaneous blockers collapse to a single misleading slug. Shops that want a minimal workflow still carry a second required-looking field. Historical reports keyed on today’s slugs need a mapping table.

## B. Primary lifecycle plus derived operational conditions and configurable board projections

Primary state is persisted. Waiting Parts, Waiting Approval, Ready for Pickup, QC, unassigned, unpaid are computed from concerns, procurement, authorization release, invoice, and balance. Board columns are projections of primary state + derived conditions + shop column rules. No persisted secondary status.

**Strengths:** No contradictory manual statuses. Mobile mechanic can ignore columns that never light up. Reporting can use events. Concurrency is safer because derived conditions have one source.

**Weaknesses:** Shops that currently use custom catalog statuses as operational language lose a place to put “Waiting Warranty” unless custom labels are added later. Automatic board placement can surprise advisors if derivation is opaque. Some conditions (On Hold, Awaiting Delivery) are human judgments and should not be forced to derive. Migration of custom statuses is awkward if there is nowhere to put them.

## C. Hybrid: primary lifecycle, optional secondary labels, independently derived blockers

Recommended.

- Persist primary lifecycle: Estimates, Work in Progress, Completed, Closed. Internal Draft remains for empty/unreleased persistence.
- Persist optional secondary label, nullable, shop-configurable, never the authority for authorization or finance.
- Derive blockers independently: parts, unreleased recommendations, unpaid balance, QC required, unassigned work, unfinished approved production.
- Board placement is a controlled projection of authorized remaining work, commencement, and vehicle availability. Default production columns are Waiting Parts, Ready for Work, In Progress, Completed. Sales work uses the dedicated Estimates workspace. Primary lifecycle is not the Kanban column set. Manual card move requests a lifecycle/label change and still runs transition authority. It never writes financial records directly.
- Customer release is a presented-work event, not a primary-state implication.

**Strengths:** Matches owner intent. Preserves shop language without forcing it. Handles mixed RO conditions. Reuses catalog, lanes, and `RepairOrderLifecycleTransition`. Mobile mechanic can disable secondary labels and unused columns. Reporting can keep historical slugs while new metrics use primary state + events.

**Weaknesses:** More design work than A. Derivation rules must be documented and tested. Shops that treat today’s Waiting Parts slug as truth need a migration that both maps the slug and starts deriving from parts. Authorization must not be treated as production start. Presentation must not be inferred from token or hub existence.

## Comparison

| Criterion | A | B | C |
| --- | --- | --- | --- |
| User simplicity | Medium — two required-looking fields | High for simple shops; opaque if derivation hidden | High if defaults are quiet and blockers are explicit |
| Implementation complexity | Medium | High derivation | Medium-high, localized |
| Data integrity | Weak under mixed blockers | Strong if derivation is complete | Strong: labels cannot override blockers |
| Financial safety | Same if lifecycle authority is kept | Same | Same, plus labels cannot close/post |
| Customization | High, but labels become pseudo-statuses | Low unless labels added | High, bounded |
| Concurrency | Two persisted fields can race | Derived reads are consistent if transactional | Label races are cosmetic; blockers recompute |
| Reporting accuracy | Depends on mapping old slugs | Best if events recorded | Events for metrics; labels optional |
| Migration complexity | Easier slug keep | Harder for custom statuses | Map primary + optional label + recompute blockers |
| Mobile usability | Another dropdown on a small screen | Best if UI shows only primary + one blocker | Same as B, with optional label |
| Long-term maintainability | Repeats current slug sprawl | Brittle if every shop exception becomes a derived rule | Best split of judgment vs fact |

## Why not the most configurable option

A fully free status engine with shop-defined primary states would let a shop rename Closed or skip authorization. That violates system-controlled integrity. Tekmetric’s useful idea is custom **labels**, not custom commercial states. Shopmonkey’s column-convert pattern is configurable and financially dangerous. Mixed blockers already exist below the RO slug: concern disposition, concern production, Repair Action status, and parts procurement can disagree today. Alternative C still requires those facts to be derived or rolled up; a persisted secondary slug cannot hide that.

## Recommendation

Adopt C as the review-accepted foundation. Owner product direction now establishes four primary states, a dedicated Estimates workspace, and a four-column production board. D-10, D-11, and D-19 are now established by the owner through Slice I-B acceptance on 17 December 2026. Remaining non-I-B D-rows stay recommended defaults pending owner acceptance unless already established. Independent review is not a signed owner decision register. The earlier pending D-10 and D-11 proposals are superseded by the accepted I-B record. Integrity Slice I-A in [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md) can land on the current lifecycle before four-state projection and must include minimum durable presentation persistence. Ledger void, warranty coverage, and full invoicing redesign stay outside this project.
