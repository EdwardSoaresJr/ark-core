# Phase 1C revision matrix

## Production (Phase 1B documented)
- SaaS: `5c01b913`
- Core: `c59e07cc`
- ARK Shop: SaaS path package

## Current main
- SaaS `origin/main`: `5c01b913` (matches production SaaS tip)
- Core `origin/main`: `0ee53f0c` (includes #342; ancestor of production Core)

## Clean implementation branches
| Branch | Base | Tip (at authoring) | Contents |
| --- | --- | --- | --- |
| `feat/book-apt-phase-1c` (SaaS) | `origin/main` `5c01b913` | (see push) | Cherry-picked Phase 1B design `73d0d125` + Phase 1C presentation/branding/#144 Shop wiring |
| `feat/book-apt-portal-144` (Core) | `origin/main` `0ee53f0c` | `290a9c2d` | Portal access proof + adoption service + strict live-session revalidation |
| `fix/book-apt-phase-1a-harness` (SaaS PR #455) | `origin/main` `5c01b913` | (see push) | Harness + HostedShopMailClient readiness (separate from presentation) |

## Core package pin on Phase 1C SaaS branch
- `composer.json` / `composer.lock` → `290a9c2da13fe773f3107e61bd23d1dbc25c2a5c` (`feat/book-apt-portal-144`)

## Design candidate ancestry (excluded from merge base)
- `design/book-apt-phase-1b-candidate` @ `73d0d125` parented on demo-comms `1951906d`
- Carried forward: booking presentation commit only (cherry-pick), not the demo-comms lineage

## Excluded
- Unrelated demo-comms commits
- Marketing CMS / LNP production catalog mutations
- Portal redesign, Sites editor, mobile dispatch
