# Implementation slices

Not authorized until owner approval. Order follows the dependency audit: integrity and release defects first, then lifecycle projection, then UX. Canned Jobs Phase 1b is excluded.

## Slice 0 — Integrity prerequisites

**Scope:** Retreat through lifecycle authority. Forbid or closeout-gate custom terminals. Hub `/r/{code}` I0 readiness and presentation filter. Login portal Draft-summary filter and Review-estimate presentation gate. Catch I0 failure on home/vehicle so unfinished pricing hides Review estimate instead of 422ing. Inspection customer surfaces use the existing publication gate. Vehicle estimate PDFs follow presentation. Token unshare/revoke staff action for estimate, inspection, and hub. Close PATCH requires closeout capability. Do not start WIP from unauthorized billable work without exception. Surface Ready Pickup invoice failure, including I0 `ValidationException`, and do not leave a pickup write committed if issue is refused unless the owner accepts that split. Make close menus use the selected variant. Align paid-close posting so a blocked post is visible. Keep explicit post after Closed as the recovery path. Make worksheet/mobile Approved call the same I0 concern check as Record-approval. Make desktop line create write the same readiness columns as mobile `StoreRepairOrderLine`. Align mobile authorization-exception HTTP with manage; keep the action advisor/admin check.

**Dependencies:** I0 on the target Core revision. Hosted shops need I0 pin before this ships hosted.

**Migration:** none required beyond optional token revoke timestamps already present.

**Tests:** authorization retreat feature tests; custom terminal close rejection; hub unpublished content; permission tests for close and lifecycle; Ready Pickup I0 failure; on-account menu vs PATCH; paid close with posting blocked; chip Ready Pickup; worksheet Approved of unresolved I0 work; desktop-created unresolved line still blocked; mobile exception by technician still refused.

**Rollback:** revert application; no destructive schema.

**Acceptance:** defects DEF-01–DEF-06, DEF-08, DEF-10, DEF-11, DEF-21, DEF-23, DEF-31, DEF-32, DEF-34–DEF-38, DEF-40, DEF-42, DEF-48, DEF-49, DEF-52 in [DEFECTS.md](DEFECTS.md) closed or explicitly accepted.

**Exclusions:** four-state UI, board drag, reporting rewrite.

## Slice 1 — Presentation / estimate release

**Scope:** Persist concern presentation. Every customer doorway filters unpresented Recommended: token page, PDF, hub, login Review estimate, vehicle estimate PDF, short-link destination. Request approval / copy-link present eligible work. SMS/email notify after present. View ≠ send. Additional recommendation present without RO rewind. Presented-revision check on authorize. Login visit summaries omit Draft concerns.

**Dependencies:** Slice 0 hub/token controls.

**Migration:** backfill presented for already customer-visible concerns on open tokens.

**Tests:** scenario 10, 25, 27; I0 still blocks unresolved prices.

**Rollback:** dual-read; unpresented filter off if column missing.

**Acceptance:** unfinished estimates hidden; WIP additional work independent.

**Exclusions:** primary-state rename.

## Slice 2 — Lifecycle authority and primary projection

**Scope:** Primary state projection or field. Hide Draft. Map legacy slugs. Keep dual-write. Contextual actions call lifecycle authority. Auto-advance on authorization remains default.

**Dependencies:** Slices 0–1.

**Migration:** [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md) compatibility window.

**Tests:** transition table; solo shop; close variants; no financial bypass.

**Rollback:** UI can fall back to legacy menu reading slugs.

**Acceptance:** four user-facing states; Draft hidden; Closed still supports on-account.

**Exclusions:** custom label editor beyond existing catalog.

## Slice 3 — Concern / Repair Action reconciliation

**Scope:** RA status becomes projection. Concern header shows disposition + production rollup + parts. Stop requiring advisors to maintain three statuses. Production start from technician action without clocks implying complete. One disposition write path, or dual-write events, I0, production reset, and `ApprovedWorkScope` on every Approved/revoke write. Staff Record-approval of later Recommended work must be explicit, not silently empty. Parts create/update must sync concern Waiting Parts the same way the procurement PATCH does. Repair Action `complete` must not be treated as concern Completed. Flag attribution must document RO assignee versus Repair Action owner. Mobile work list and mobile RO view must use the same assignment unit.

**Dependencies:** Slice 2.

**Migration:** leave stored RA status; stop treating it as authority.

**Tests:** mixed technicians; mixed parts; diagnosis before approval; flag hours still Approved-only; portal authorize emits the same disposition event as worksheet; revoke to Deferred resets production; line-edit procurement change updates concern Waiting Parts; RA complete does not satisfy concern completion.

**Rollback:** restore RA dropdown as informational.

**Exclusions:** new QC persistence unless D-15 requires it in this slice.

## Slice 4 — Shop Board projection

**Scope:** Columns from primary + derived blockers. Keep five defaults. Rename/color/order already exist. No drag. WIP cars with parts/approval chips. Technician filter matches every Repair Action owner. Catalog sync must preserve shop lane active/name/sort. Waiting Parts column follows derived approved-parts blockers, not a leftover `waiting_parts` slug alone.

**Dependencies:** Slices 2–3.

**Migration:** lane mapping from old slugs. Do not let later status-catalog sync restore a deactivated system lane.

**Tests:** scenario 8, 10, 16; archived label fallback; closed off board; `?tech=` matches the second Repair Action owner; deactivated system lane stays inactive after catalog sync.

**Rollback:** previous lane-by-status mapping.

**Exclusions:** drag-and-drop (D-18).

## Slice 5 — Technician integration

**Scope:** Today/technician board read primary + RA owners. Start/complete actions. QC optional setting.

**Dependencies:** Slices 3–4.

**Migration:** none beyond settings default.

**Tests:** technician cannot close; can complete own authorized work. Mobile exception HTTP requires manage and the action still refuses technicians. Mobile work list, mobile RO view, technician My Bay, and Today Assigned work use the same assignment rule. An In Progress RO assigned only through Primary Technician remains visible to that technician. Desktop technician surfaces either keep documented shop-wide discovery or gain assignment scope as a later security slice; do not silently widen the gap. Rename or retitle Today “Parts received” so it is not a receipt claim.

**Rollback:** previous technician lanes by slug.

## Slice 6 — Migration completion and reporting

**Scope:** Report definitions switch to primary + events. `closedBetween` no longer treats Ready Pickup as closed. Fix waiting-parts `===` counts, custom-slug scoreboard/inventory/technician-lane drops, and open-count disagreement. Dual-write can stop for new moves after report cutover.

**Dependencies:** Slices 2–5, metric freeze window.

**Migration:** tenant mapping of custom slugs.

**Tests:** historical report fixtures with old slugs still compute old numbers until cutover flag. Waiting-parts reports count Waiting Parts ROs. Custom-status ROs remain countable and do not crash stalled drilldown.

**Rollback:** report flag back to slug queries.

**Exclusions:** full reporting redesign.

## Slice 7 — UX refinement

**Scope:** Header chips, contextual actions, mobile advisor/technician layouts, settings for labels/QC/auto-advance. Accessibility verification per project standard.

**Dependencies:** Slices 2–5.

**Tests:** desktop/mobile browser checks; keyboard; no hidden-button-only auth.

**Rollback:** previous header.

## Slice 8 — Reopen / correction (optional, D-14)

**Scope:** Controlled reopen with closeout permission and invoice correction rules.

**Dependencies:** Slice 2 close semantics.

**Exclusions:** rewriting historical invoices in place.

Each later PR is independently reviewable. No single enormous workflow PR.
