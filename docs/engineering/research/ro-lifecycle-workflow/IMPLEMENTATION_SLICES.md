# Implementation slices

Not authorized until owner approval and independent review. Integrity remediation can ship on the current lifecycle. Estimates workspace, four-state projection, and four-column Shop Board wait until those integrity defects are closed or explicitly accepted. Canned Jobs Phase 1b, PRs #385 and #387, SaaS onboarding, VizyPay, and the hosted pin are excluded. Issue #388 is later and is not a slice of this project.

## Dependency graph

```
Hosted I0 pin (D-21), if shipping hosted
        │
        ▼
Slice I — Integrity on current lifecycle
        │
        ├── I-A first PR: portal doorways, I0, presentation boundary, token/hub revoke
        ├── I-B closeout, retreat, Ready Pickup, menus, posting, refunds, Lost invoice
        ├── I-C permissions, Estimate→WIP authorization, DEF-67–71 application defects
        └── historical import/backfill hazards documented, not used as writers
        │
        ▼
Slice R — Intentional estimate presentation
        │
        ▼
Slice L — Four-state lifecycle
        │
        ├── Slice E — Dedicated Estimates workspace
        ├── Slice B — Four-column production Shop Board
        ├── Slice C — Concern / Repair Action reconciliation
        ├── Slice W — Production readiness and commencement
        └── Slice T — Technician workflow
        │
        ▼
Slice P — Reporting and operational UX
        │
        ▼
Slice O — Reopen / correction (optional, D-14)
        │
        ▼
Issue #388 — Attention, automation consumers, header redesign
```

Ledger void, warranty coverage, and full invoicing redesign stay off this graph.

First implementation PR plan: [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md).

## Slice I — Integrity on the current lifecycle

**Scope:** Fix confirmed security, customer-visibility, and financial-integrity defects without renaming primary states or shipping the new workspaces.

Cover every customer doorway, token/hub revoke, I0, custom terminal closeout, direct lifecycle writers, unauthorized additional scope, invoice issuance and posting, refund limits, Lost unpaid invoice, permission/transaction inconsistencies, reporting `closed_at`, and application-level DEF-67 through DEF-71.

Separate historical import Closed mapping (DEF-68) and catalog backfill `forceFill` (DEF-70) from ordinary application defects. Do not reuse those writers as migration authority.

**Can land before four-state:** yes.

**First PR:** I-A confidentiality / I0 / revoke. Later I-B and I-C remain independently reviewable.

## Slice R — Intentional estimate presentation

Persist concern-level presentation. Every doorway filters unpresented Recommended work. Request Approval and copy-link present before minting a customer URL. Additional recommendations present without RO rewind. Presented-revision check on authorize. Existing customer links must not expose subsequently added unpresented recommendations. Use the migration classification and in-flight recovery in [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).

I-A may include a conservative hide rule. Slice R is the durable presentation authority if I-A ships only doorway/I0/revoke.

## Slice L — Four-state lifecycle

Primary projection. Hide Draft. Map legacy slugs. Dual-write. Authorization does not start In Progress. Ready for Work / Waiting Parts / commencement follow [SHOP_BOARD_ARCHITECTURE.md](SHOP_BOARD_ARCHITECTURE.md). Unanswered recommendations do not block Completed or Closed.

## Slice E — Estimates workspace

Full-width advisor workspace. Reuse Today follow-up, recommendation records, approval forecast, and RO Builder. Shop Board Estimates count and return path. No duplicate records. See [ESTIMATES_WORKSPACE.md](ESTIMATES_WORKSPACE.md).

A slug-based Estimates page could theoretically ship on the current lifecycle after I-A, but presentation-aware queues belong after Slice R.

## Slice B — Four-column production Shop Board

Default columns Waiting Parts, Ready for Work, In Progress, Completed. Derived remaining-work placement. Horizontal single-row overflow. Board/List/Cards. Dual appearance with Estimates. Catalog sync preserves shop lane settings. Fix wrap CSS. No drag.

## Slice C — Concern / Repair Action reconciliation

RA status becomes projection. One disposition write path, or dual-write events, I0, production reset, and `ApprovedWorkScope`. Parts create/update/delete sync concern Waiting Parts. RA `complete` is not concern Completed.

## Slice W — Production readiness and commencement

Derive remaining authorized work, parts readiness, vehicle availability, and commencement timestamps. Receipt is not start. Started-then-fully-blocked preserves history and places Waiting Parts.

## Slice T — Technician workflow

Same assignment unit across My Bay, mobile, and Today. Start/complete authorized production. Clock does not complete or start production. Technicians do not gain closeout, posting, or presentation.

## Slice P — Reporting and operational UX

Metric cutover after Slice I date fixes. Unique-RO counts vs opportunity counts. Dual workspace appearance cannot double-count sales, vehicles, revenue, or production. Header chips on the RO. Accessibility verification. Do not implement the #388 header here.

## Slice O — Reopen / correction

Optional, D-14.

## Issue #388

After lifecycle remediation. Consume the events in [ISSUE_388_COORDINATION.md](ISSUE_388_COORDINATION.md). Do not build a second attention engine during Slice I–P.

## Defect remediation on the current lifecycle

| Defect | Current-lifecycle fix? | Slice | Notes |
| --- | --- | --- | --- |
| DEF-01 visibility not a release | Partial | I-A then R | |
| DEF-02 living links expose later recs | Partial | I-A then R | |
| DEF-03 hub skips I0 | Yes | I-A | |
| DEF-04 pin lacks I0 | Pin, not lifecycle | I / D-21 | Hosted prerequisite. |
| DEF-05 custom terminals skip closeout | Yes | I-B | |
| DEF-06 retreat writer | Yes | I-B | |
| DEF-07 Estimate→In Progress without auth | Yes | I-C | |
| DEF-08 close PATCH without closeout | Yes | I-B | |
| DEF-09 `closedBetween` / `closed_at` | Yes | I-B | |
| DEF-10 Ready Pickup invoice failure | Yes | I-B | |
| DEF-11 token immortality | Yes | I-A | |
| DEF-12 RA status duplicate | Later | C | |
| DEF-13 unused `default_estimate_state` | Yes | I-C or L | |
| DEF-14 `fromSlug` Draft fallback | Yes | I-C | |
| DEF-15 desktop vs mobile lifecycle | Yes | I-C | |
| DEF-16 board hide | Yes | I-C / B | |
| DEF-17 twelve-status mix | No | L | |
| DEF-18 no reopen | Later | O | |
| DEF-19 Lost bypass | Policy | I-B | |
| DEF-20 clock not job-scoped | Document | T | |
| DEF-21 close menus ignore variant | Yes | I-B | |
| DEF-22 on-account skips unfinished ack | Policy | I-B | |
| DEF-23 paid close unposted | Yes | I-B | |
| DEF-24 Lost unpaid invoice | Yes | I-B | |
| DEF-25 catalog close fallbacks | Yes | I-B | |
| DEF-26 waive copy reopen | Yes | I-B | |
| DEF-27 added scope on Approved concern | Yes | I-B | |
| DEF-28 oversized invoice refund | Yes | I-B | |
| DEF-29 invoice void unused | Separate | — | |
| DEF-30 post after close | Keep | I-B | |
| DEF-31 queue chips PATCH | Yes | I-B | |
| DEF-32 lifecycle omits I0 invoice readiness | Yes | I-B | |
| DEF-33 warranty coverage hardcoded 0 | Separate | — | |
| DEF-34–39 portal doorways | Yes | I-A then R | |
| DEF-40 mobile exception HTTP | Yes | I-C | |
| DEF-41 waiting-parts `===` | Yes | I-C | |
| DEF-42 custom cannot close | Yes | I-B | |
| DEF-43–46 scoreboard/inventory/open counts | Yes | I-C / P | |
| DEF-47 status archive missing | Later | L / B | |
| DEF-48 finished-status hardcoded slugs | Yes | I-B | |
| DEF-49 worksheet Approved skips I0 | Yes | I-C / I-A | Authorization integrity. |
| DEF-50 authorization writers skip events | Yes | I-C / C | |
| DEF-51 Record-approval skips later Recommended | Yes | I-C | |
| DEF-52 desktop line create omits I0 columns | Yes | I-C | |
| DEF-53 parts sync only on procurement PATCH | Yes | I-C / C / W | |
| DEF-54 Testing Package vs Recommended | Document | C | |
| DEF-55 RA complete skips coverage | Yes | I-C / C | |
| DEF-56 timeline mapper key | Yes | I-C | |
| DEF-57 flag attribution | Later | T | |
| DEF-58 mobile assignment units | Yes | I-C / T | |
| DEF-59 competing disposition writers | Partial | I-C / C | |
| DEF-60–62 technician membership / tech filter | Yes | I-C / T / B | |
| DEF-63 customer-supplied line edit graph | Yes | I-C | |
| DEF-64 catalog sync restores lanes | Yes | I-C / B | |
| DEF-65 Today Parts received label | Yes | T | |
| DEF-66 technicians lack procurement/RA manage | Policy | T | |
| DEF-67 blade status identity checks | Yes | I-C | Application defect. |
| DEF-68 import unmapped Closed | Document | — | Historical import hazard. |
| DEF-69 shop-floor custom slug drop | Yes | I-C / P | |
| DEF-70 backfill forceFill | Document | — | Do not reuse as migration writer. |
| DEF-71 technician finding Draft→Estimate | Yes | I-C | |

Each later PR is independently reviewable. Integrity PRs must not require Slice L.
