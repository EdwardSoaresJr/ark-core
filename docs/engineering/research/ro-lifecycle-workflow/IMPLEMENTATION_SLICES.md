# Implementation slices

Slice I-A is merged. Slice I-B architecture is owner-accepted and not implemented. I-B overlapping lifecycle and financial writer implementation is conditionally authorized and remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. Integrity remediation can ship on the current lifecycle. Estimates workspace, four-state projection, and four-column Shop Board wait until those integrity defects are closed or explicitly accepted. Canned Jobs Phase 1c, SaaS onboarding, VizyPay, Business Planner, and the hosted pin are excluded. Issue #388 is later.

## Dependency graph

```
Hosted I0 pin (D-21), if releasing hosted
        │
        ▼
Slice I-A — Customer confidentiality, complete commercial presentation, authorization revision, doorway permissions, revoke
        │
        ├── Slice I-B — closeout, retreat, Ready Pickup, posting, refunds, Lost invoice
        └── Slice I-C — permissions, Estimate→In Progress authorization, DEF-67–71
        │
        ▼
Slice R — Estimates presentation UX, follow-up records, presentation reporting
        │
        ▼
Slice L — Four-state lifecycle
        │
        ├── Slice E — Dedicated Estimates workspace (after R; presentation-aware queues)
        └── Slice W — Production readiness, availability, and commencement authorities
                │
                ├── Slice C — Concern / Repair Action reconciliation
                └── Slice B — Four-column production Shop Board
                        │
                        ▼
                    Slice T — Technician workflow
        │
        ▼
Slice P — Reporting and operational UX (after L, B, and E)
        │
        ▼
Slice O — Reopen / correction (optional, D-14)
        │
        ▼
Issue #388 — Attention, automation consumers, header redesign
```

Ledger void, warranty coverage, and full invoicing redesign stay off this graph.

## Independent vs shared authorities

| Slice | May proceed independently? | Shared authority required first |
| --- | --- | --- |
| I-A | Yes, on current lifecycle | I0 on the Core revision being changed. Hosted release waits for I0 pin. |
| I-B | After I-A, and only after the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. | Current closeout/invoice authorities plus accepted collection reservation, financial lock, and I0 invoice readiness. Preserve I-A presentation authority. |
| I-C | Yes, after or beside I-A | Current permission and I0 writers. |
| R | No | I-A presentation persistence and doorway filter. |
| L | No | R, or at least I-A if L is limited to staff primary-state mapping with no customer-surface change. Recommended: after R. |
| W | No | L primary state, plus current concern authorization, procurement, arrival/check-in, and commencement evidence. |
| C | After L; may proceed beside W | Must not invent a second production authority. |
| B | No | **W**. Slice B must not ship temporary slug placement that later contradicts derived Ready for Work / Waiting Parts / In Progress. |
| T | No | B and W assignment/availability/dispatch lists. |
| E | After R | Presentation-aware sales queues. A slug-only Estimates page is not the accepted workspace. |
| P | After L/B/E | Unique-RO counts and metric cutover. |
| O | After L close semantics | |
| #388 | After lifecycle remediation | Events from R/L/W. |

Slice B does **not** wait for Repair Action status deprecation. It does wait for Slice W remaining-work, availability, and commencement facts. Slice C may later move production rollup onto Repair Actions; until then W derives from concern authorization, concern production, procurement, and recorded commencement.

Do not implement contradictory temporary board placement.

## Slice I-A

See [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md). Confidentiality, complete commercial presentation persistence, authorization revision integrity, doorway permissions, I-A advisor recovery, and revocation live here. Later lifecycle, label, and commencement migrations stay in later slices.

## Slice I-B / I-C

I-B binding contract: [docs/operations/slice-i-b-implementation-contract.md](../../../operations/slice-i-b-implementation-contract.md). Implementation sequence is in that contract. I-C remains a separate later integrity PR. Historical import Closed mapping (DEF-68) and catalog backfill (DEF-70) stay documented hazards, not writers. I-B does not rewrite historical Lost `diagnostic_only` rows.

## Slice R

After I-A. Presentation queues, follow-up records, notification after presentation, and presentation reporting. Not the first hide rule.

## Slice L

Primary projection. Hide Draft. Authorization does not start In Progress.

## Slice W

Derive remaining authorized work, parts readiness, availability, and commencement. Receipt is not start. Started-then-fully-blocked preserves history and places Waiting Parts only when the vehicle/service condition is available.

## Slice B

Four columns. Uses W facts. Ready for Work is immediately available work only. Scheduled / Awaiting Vehicle is a filter or strip, not Ready for Work. Horizontal overflow. No drag.

## Slice E

Full-width Estimates workspace after presentation-aware queues exist.

## Slice C / T / P / O

As previously scoped, with T dispatch lists distinguishing scheduled work from immediately available Ready for Work.

## Defect remediation on the current lifecycle

| Defect | Current-lifecycle fix? | Slice | Notes |
| --- | --- | --- | --- |
| DEF-01 visibility not a release | Yes | I-A | Durable presentation in I-A. |
| DEF-02 living links expose later recs | Yes | I-A | Existing URLs filter new/modified unpresented work. |
| DEF-03 hub skips I0 | Yes | I-A | |
| DEF-04 pin lacks I0 | Pin | I / D-21 | Hosted release prerequisite. |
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
| DEF-34–39 portal doorways | Yes | I-A | |
| DEF-40 mobile exception HTTP | Yes | I-C | |
| DEF-41 waiting-parts `===` | Yes | I-C | |
| DEF-42 custom cannot close | Yes | I-B | |
| DEF-43–46 scoreboard/inventory/open counts | Yes | I-C / P | |
| DEF-47 status archive missing | Later | L / B | |
| DEF-48 finished-status hardcoded slugs | Yes | I-B | |
| DEF-49 worksheet Approved skips I0 | Yes | I-C | Authorization write integrity. I-A still enforces I0 on customer authorize. |
| DEF-50 authorization writers skip events | Yes | I-C / C | |
| DEF-51 Record-approval skips later Recommended | Yes | I-C | |
| DEF-52 desktop line create omits I0 columns | Yes | I-C | |
| DEF-53 parts sync only on procurement PATCH | Yes | I-C / W | |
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
| DEF-67 blade status identity checks | Yes | I-C | |
| DEF-68 import unmapped Closed | Document | — | Historical import hazard. |
| DEF-69 shop-floor custom slug drop | Yes | I-C / P | |
| DEF-70 backfill forceFill | Document | — | Do not reuse as migration writer. |
| DEF-71 technician finding Draft→Estimate | Yes | I-C | |

Each later PR is independently reviewable. Integrity PRs must not require Slice L.
