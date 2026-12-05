# ARK Booking Phase 1C — acceptance report (lnpbaseline polish)

Replica: http://lnpbaseline.ark-demo-local.test/  
Evidence tree: `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
PRs preserved (unmerged): SaaS #455, Core #343, SaaS #456.

## Completed implementation

| Item | Status |
|--|--|
| LugsNPlugs marketing website as primary visual reference | Accepted; archive preserved |
| Sites published chrome on `/book` (same authority as portal) | Implemented + verified live |
| Charcoal dark surfaces (`#121212`), not slate navy | Implemented via Core `CustomerTheme` |
| Page heading distinct from step title; restrained progress | Implemented |
| Local LNP catalog (proposal cards + Something else) | Applied on synthetic tenant only |
| Identity vs appointment-confirmation Builder wording | Implemented |
| Softened branding-mode owner labels (no factory-navy UI copy) | Implemented |
| Product naming: ARK Booking / Booking Builder / Booking Settings / Appointment Requests | Verified on rendered admin with Core pin |
| Builder IA proposal + visual wireframes | Review-only under `admin-proposals/` |
| Original design recovery | **Not recovered** — see `ORIGINAL_DESIGN_RECOVERY.md` |

## Verified functionality (this pass)

- Homepage + booking + portal access screenshots (light/dark, desktop/phone) with Sites chrome
- Full request journey screenshots through schedule preferences + receipt (`journey-steps/`)
- Contrast sampling across stages: **0 AA fails** (`contrast/CONTRAST_SUMMARY.md`)
- Live DOM: `.arksites-chrome-header` on `/`, `/book`, `/portal/access`
- Dark body background `rgb(18,18,18)`
- Admin shows **Booking Builder** (not “Book Service Builder”) when Core `feat/book-apt-portal-144` is linked

## Remaining defects / incomplete

| Item | Notes |
|--|--|
| Clean Vite rebuild from candidate source | Local replica still serves production-built `app-f0sAy_zr.css` |
| Committed sites-cms `scopeCss` chrome prefix | Must land in package pin; local accommodation still present |
| Full integrated regression re-run | See Tests below — not all suites re-green in this pass |
| Instant confirmation / mobile service-address / external embed journey screenshots | Request path captured; other modes not fully re-shot here |
| Broad Builder redesign | Intentionally **not** implemented |

## Proposed administrative improvements (owner review only)

See `BUILDER_IA_PROPOSAL.md` and `admin-proposals/*.png` + HTML wireframes.

Conceptual groups: Services · Booking form · Appearance · Customer messages · Scheduling (link to Booking Settings) · Templates · Website.

## Outstanding owner decisions

1. Accept Builder IA before any redesign work
2. Approve catalog durations / approval flags for any production apply
3. Authorize merges for #343 / #455 / #456
4. Accept clean-runtime cutover (pins + Vite rebuild + sites-cms)

## Tests (honest)

| Suite | Result this pass |
|--|--|
| Visual journey + contrast on lnpbaseline | Completed (request path) |
| Core `PortalBookingIdentityAdoptionTest` | **Not re-executed successfully** — worktree `vendor` symlink binds Composer `baseDir` to the evidence checkout, so Pest Feature `TestCase` binding fails (`config` / `seed` undefined). Prior evidence at tip `290a9c2d` recorded 8/8; re-run requires a worktree with its own Composer install or checkout of `feat/book-apt-portal-144` with real vendor |
| SaaS `BookAppointmentProductTest` | See `tests/RESULTS_POLISH.md` after run completes |
| Instant / embed / mobile-address matrix | Pending clean pins |

Do not treat prior Phase 1C test notes as a substitute for a clean-pin re-run after polish commits.

## Compatible revisions (candidate)

| Layer | Branch | Tip (at polish commit time) |
|--|--|--|
| Core | `feat/book-apt-portal-144` | `1ef30067` (+ charcoal / chrome already on branch) |
| SaaS | `feat/book-apt-phase-1c` | `6df9d5be` (polish) |
| Evidence | `evidence/book-apt-phase-1c-2026-12-04` | this evidence commit |

## Build notes

See `RUNTIME_AND_PINS.md`. Final acceptance must not rely on manually patched vendor files or copied production Vite output.
