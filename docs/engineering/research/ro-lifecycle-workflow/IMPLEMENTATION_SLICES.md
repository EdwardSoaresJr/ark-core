# Implementation slices

Not authorized until owner approval. Integrity remediation can ship on the current lifecycle. Four-state projection, Shop Board redesign, and concern/Repair Action reconciliation wait until those integrity defects are closed or explicitly accepted. Canned Jobs Phase 1b and SaaS onboarding remediation are excluded.

## Dependency graph

```
Hosted I0 pin (D-21), if shipping hosted
        │
        ▼
Slice I — Integrity on current lifecycle
        │
        ├── customer doorways + token/hub revoke
        ├── closeout, retreat, Ready Pickup, menus, posting
        ├── Estimate→WIP authorization safety
        ├── refund cap, Lost unpaid invoice, added-scope finish
        └── reporting `closed_at` / `closedBetween`
        │
        ▼
Slice R — Estimate presentation / release
        │
        ▼
Slice L — Four-state projection (owner D-01)
        │
        ├── Slice B — Shop Board projection
        ├── Slice C — Concern / Repair Action reconciliation
        └── Slice T — Technician membership
        │
        ▼
Slice P — Reporting cutover and UX
        │
        ▼
Slice O — Reopen / correction (optional, D-14)
```

Ledger void writers, warranty-coverage redesign, and full invoicing redesign are **not** in this graph. They stay separate unless a later owner decision attaches them.

## Slice I — Integrity on the current lifecycle

**Scope:** Fix confirmed security, customer-visibility, and financial-integrity defects without renaming primary states or migrating shops to four-state UI.

Cover:

- Every customer portal doorway: estimate token page/PDF, `/r/{code}` hub, authenticated home/vehicle, vehicle documents, inspection hub/login/share/print QR, short links, and customer estimate tokens minted by login or copy.
- Staff estimate preview remains tokenless. Inspection and payment staff previews currently mint hour-long customer-usable tokens; stop that minting in this slice.
- Customer token, inspection token, and hub revocation.
- Custom terminal closeout bypass.
- `repair_orders.closeout` on lifecycle PATCH and review-request paid close.
- Authorization-retreat writer through lifecycle authority.
- Estimate / Waiting Approval → In Progress without authorization.
- Ready Pickup invoice errors and transaction behavior, including I0 `ValidationException`.
- Variant-aware Paid versus On account menus.
- Paid close and posting consistency; keep explicit post after Closed.
- Oversized invoice refunds.
- Lost close with an existing unpaid invoice: explicit, audited, not silently collectible.
- Added unapproved scope on Approved concerns (DEF-27).
- Reporting dates and `closed_at` semantics for Ready Pickup.
- Worksheet/mobile Approved I0, desktop line-create readiness columns, hub I0, login 422.
- Mobile authorization-exception HTTP gate.
- Null-actor staff HTTP paths.

**Can land before four-state:** yes. Current slugs remain.

**Dependencies:** I0 on the target Core revision. Hosted shops need I0 pin before customer-surface or posting gates ship hosted.

**Migration:** none required beyond revoke timestamps already present. No presentation backfill in this slice.

**Tests:** custom terminal close rejection; closeout capability; retreat authority; unauthorized Estimate→In Progress rejected; Ready Pickup I0 failure; on-account menu vs PATCH; paid close with posting blocked; oversized refund; Lost unpaid invoice audit; added-scope finish block or explicit accepted temporary policy; hub/login/vehicle PDF I0; token revoke; technician cannot close, post, present, or copy portal link; staff HTTP cannot use null actor; staff inspection/payment preview does not mint a customer-usable token.

**Rollback:** revert application; no destructive schema.

**Acceptance:** Slice I defects in the table below closed or explicitly accepted.

**Exclusions:** four-state UI, presentation columns, board drag, reopen, warranty coverage calculator, invoice-void writer, SaaS pin.

## Slice R — Presentation / estimate release

**Scope:** Persist concern presentation. Every customer doorway filters unpresented Recommended. Request Approval / copy-link present eligible work before minting a customer URL. Staff preview does not mint a customer token. SMS/email notify after present. View ≠ send. Additional recommendation present without RO rewind. Presented-revision check on authorize. Login visit summaries omit Draft concerns. Implement the migration classification and in-flight customer recovery in [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).

**Dependencies:** Slice I doorway and revoke controls.

**Migration:** classify legacy exposure; do not treat token or hub existence as presentation of all Recommended work; never auto-present newly added work.

**Tests:** scenario 10, 25, 27; copy without presentation refused or presents first; staff preview token absent; in-flight recovery for verified presented and authorized work.

**Rollback:** dual-read; unpresented filter off if presentation column missing, with a documented temporary leak, not a silent one.

**Acceptance:** unfinished estimates hidden; WIP additional work independent; previously valid approvals preserved.

**Exclusions:** primary-state rename.

## Slice L — Lifecycle authority and primary projection

**Scope:** Primary state projection or field. Hide Draft. Map legacy slugs. Keep dual-write. Contextual actions call lifecycle authority. Authorization does **not** auto-move Estimates → WIP unless the shop enables that setting (D-16). Start Work is the default production entry. Diagnostic authorization and future appointments follow D-04 / D-16.

**Dependencies:** Slices I and R.

**Migration:** [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md) compatibility window.

**Tests:** transition table; same-day authorization without Start Work stays Estimates by default; future appointment authorization stays Estimates; solo shop; close variants; no financial bypass; unanswered recommendations do not block Completed or Closed.

**Rollback:** UI can fall back to legacy menu reading slugs.

**Acceptance:** four user-facing states; Draft hidden; Closed still supports on-account; authorization ≠ production.

**Exclusions:** custom label editor beyond existing catalog.

## Slice C — Concern / Repair Action reconciliation

**Scope:** RA status becomes projection. Concern header shows disposition + production rollup + parts. Stop requiring advisors to maintain three statuses. Production start from technician action without clocks implying complete. One disposition write path, or dual-write events, I0, production reset, and `ApprovedWorkScope` on every Approved/revoke write. Staff Record-approval of later Recommended work must be explicit, not silently empty. Parts create/update/delete must sync concern Waiting Parts. Repair Action `complete` must not be treated as concern Completed. Flag attribution must document RO assignee versus Repair Action owner. Mobile work list and mobile RO view must use the same assignment unit.

**Dependencies:** Slice L.

**Migration:** leave stored RA status; stop treating it as authority.

**Tests:** mixed technicians; mixed parts; diagnosis before approval; flag hours still Approved-only; portal authorize emits the same disposition event as worksheet; revoke to Deferred resets production; line-edit procurement change updates concern Waiting Parts; RA complete does not satisfy concern completion.

**Rollback:** restore RA dropdown as informational.

**Exclusions:** new QC persistence unless D-15 requires it in this slice.

## Slice B — Shop Board projection

**Scope:** Columns from primary + derived blockers. Keep five defaults. Rename/color/order already exist. No drag. WIP cars with parts/approval chips. Technician filter matches every Repair Action owner. Catalog sync must preserve shop lane active/name/sort. Waiting Parts column follows derived approved-parts blockers, not a leftover `waiting_parts` slug alone. Authorized-not-started cars stay Estimates or WIP according to D-16, not according to a Repairing label.

**Dependencies:** Slices L and C.

**Migration:** lane mapping from old slugs. Do not let later status-catalog sync restore a deactivated system lane.

**Tests:** scenario 8, 10, 16; archived label fallback; closed off board; `?tech=` matches the second Repair Action owner; deactivated system lane stays inactive after catalog sync; after-hours authorization without Start Work remains in Estimates under the default recommendation.

**Rollback:** previous lane-by-status mapping.

**Exclusions:** drag-and-drop (D-18).

## Slice T — Technician integration

**Scope:** Today/technician board read primary + RA owners. Start/complete actions. QC optional setting. Clock and payment do not start production.

**Dependencies:** Slices C and B.

**Migration:** none beyond settings default.

**Tests:** technician cannot close, post, or present; can complete own authorized work. Mobile exception HTTP requires manage and the action still refuses technicians. Mobile work list, mobile RO view, technician My Bay, and Today Assigned work use the same assignment rule. An In Progress RO assigned only through Primary Technician remains visible to that technician. Desktop technician surfaces either keep documented shop-wide discovery or gain assignment scope as a later security slice; do not silently widen the gap. Rename or retitle Today “Parts received” so it is not a receipt claim.

**Rollback:** previous technician lanes by slug.

## Slice P — Reporting cutover and UX

**Scope:** After Slice I has corrected `closedBetween` / `closed_at` on current slugs, switch metric definitions to primary + events under a cutover flag. Fix waiting-parts `===` counts, custom-slug scoreboard/inventory/technician-lane drops, and open-count disagreement if not already done in Slice I. Dual-write can stop for new moves after report cutover. Header chips, contextual actions, mobile layouts, settings for labels/QC/auto-advance. Accessibility verification per project standard.

**Dependencies:** Slices I, L, B, T. Metric freeze window.

**Migration:** tenant mapping of custom slugs.

**Tests:** historical report fixtures with old slugs still compute old numbers until cutover flag. Waiting-parts reports count Waiting Parts ROs. Custom-status ROs remain countable and do not crash stalled drilldown. Desktop/mobile browser checks; keyboard; no hidden-button-only auth.

**Rollback:** report flag back to slug queries; previous header.

**Exclusions:** full reporting redesign; warranty coverage calculator.

## Slice O — Reopen / correction (optional, D-14)

**Scope:** Controlled reopen with closeout permission and invoice correction rules.

**Dependencies:** Slice L close semantics. Slice I unpaid/unposted/refund gates.

**Exclusions:** rewriting historical invoices in place.

## Defect remediation on the current lifecycle

| Defect | Current-lifecycle fix? | Slice | Notes |
| --- | --- | --- | --- |
| DEF-01 visibility not a release | Partial | I then R | I can add I0 and stop incidental minting; R adds presentation. |
| DEF-02 living links expose later recs | Partial | I then R | I can hide newly Recommended work only after presentation exists. |
| DEF-03 hub skips I0 | Yes | I | Re-check I0 on hub now. |
| DEF-04 pin lacks I0 | Pin, not lifecycle | I / D-21 | Hosted prerequisite. |
| DEF-05 custom terminals skip closeout | Yes | I | Forbid or closeout-gate on current `closed` rules. |
| DEF-06 retreat writer | Yes | I | Call lifecycle authority. |
| DEF-07 Estimate→In Progress without auth | Yes | I | Catalog/authority gate on current slugs. |
| DEF-08 close PATCH without closeout | Yes | I | Require `repair_orders.closeout`. |
| DEF-09 `closedBetween` / `closed_at` | Yes | I | Metric definition; no four-state needed. |
| DEF-10 Ready Pickup invoice failure | Yes | I | Transaction / visible failure. |
| DEF-11 token immortality | Yes | I | Staff revoke. |
| DEF-12 RA status duplicate | Later | C | Projection after lifecycle. |
| DEF-13 unused `default_estimate_state` | Yes | I or L | Settings honesty; not blocking. |
| DEF-14 `fromSlug` Draft fallback | Yes | I | Stop using Draft as unknown sink. |
| DEF-15 desktop vs mobile lifecycle | Yes | I | Close still needs closeout; technician Estimate→In Progress is DEF-07. |
| DEF-16 board hide | Yes | I / B | Keep open ROs findable. |
| DEF-17 twelve-status mix | No | L | Product redesign. |
| DEF-18 no reopen | Later | O | Separate from status project start. |
| DEF-19 Lost bypass | Policy | I | Keep explicit; DEF-24 handling. |
| DEF-20 clock not job-scoped | Document | T | Do not automate complete from clock. |
| DEF-21 close menus ignore variant | Yes | I | |
| DEF-22 on-account skips unfinished ack | Policy | I | Integrity still blocks unauthorized performed work. |
| DEF-23 paid close unposted | Yes | I | Visible or transactional. |
| DEF-24 Lost unpaid invoice | Yes | I | Explicit audited Lost handling. |
| DEF-25 catalog close fallbacks | Yes | I | |
| DEF-26 waive copy reopen | Yes | I | Copy fix; reopen is Slice O. |
| DEF-27 added scope on Approved concern | Yes | I | Finish/invoice integrity; not a lifecycle rename. |
| DEF-28 oversized invoice refund | Yes | I | Ledger cap; not four-state. |
| DEF-29 invoice void unused | Separate | — | Ledger/invoicing redesign. Not required for this project. |
| DEF-30 post after close | Keep | I | Recovery path. |
| DEF-31 queue chips PATCH | Yes | I | Same gates as RO menu. |
| DEF-32 lifecycle omits I0 invoice readiness | Yes | I | |
| DEF-33 warranty coverage hardcoded 0 | Separate | — | Warranty redesign. Not this project. |
| DEF-34–39 portal doorways | Yes | I then R | I0/publication/PDF/422 first; presentation in R. |
| DEF-40 mobile exception HTTP | Yes | I | |
| DEF-41 waiting-parts `===` | Yes | I | Reporting. |
| DEF-42 custom cannot close | Yes | I | Closeout path or reject. |
| DEF-43–46 scoreboard/inventory/open counts | Yes | I / P | Current-slug reporting fixes. |
| DEF-47 status archive missing | Later | L / B | |
| DEF-48 finished-status hardcoded slugs | Yes | I | Custom finished slugs must not skip authorization. |
| DEF-49 worksheet Approved skips I0 | Yes | I | |
| DEF-50 authorization writers skip events | Yes | I / C | Event/I0 can start in I; full writer unify in C. |
| DEF-51 Record-approval skips later Recommended | Yes | I | Staff authorization path. |
| DEF-52 desktop line create omits I0 columns | Yes | I | |
| DEF-53 parts sync only on procurement PATCH | Yes | I / C | Sync on current concern production. |
| DEF-54 Testing Package vs Recommended | Document | C | Staff permission ≠ customer Approved. |
| DEF-55 RA complete skips coverage | Yes | I / C | Do not treat RA complete as concern complete. |
| DEF-56 timeline mapper key | Yes | I | Display bug. |
| DEF-57 flag attribution | Later | T | |
| DEF-58 mobile assignment units | Yes | I / T | Can align current mobile gates. |
| DEF-59 competing disposition writers | Partial | I / C | I0 and events first; unify later. |
| DEF-60–62 technician membership / tech filter | Yes | I / T | Current board/Today filters. |
| DEF-63 customer-supplied line edit graph | Yes | I | |
| DEF-64 catalog sync restores lanes | Yes | I / B | |
| DEF-65 Today Parts received label | Yes | T | Copy. |
| DEF-66 technicians lack procurement/RA manage | Policy | T | Current grants; do not widen via lifecycle. |
| DEF-67 blade status identity checks | Yes | I | Use `is()` / slug value. Ready Pickup closeout warning is currently hidden. |
| DEF-68 import unmapped Closed | Document | — | Historical import writer. Do not treat as verified close. |
| DEF-69 shop-floor custom slug drop | Yes | I / P | Current-slug reporting/query fix. |
| DEF-70 backfill forceFill | Document | — | Do not reuse as four-state migration. |
| DEF-71 technician finding Draft→Estimate | Yes | I | Align catalog role with finding-note writer. |

Each later PR is independently reviewable. No single enormous workflow PR. Integrity PRs must not require Slice L.
