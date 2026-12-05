# Phase 1C polish — status for independent review

## Completed implementation (this pass)

- Documented chrome inheritance accurately (`CHROME_INHERITANCE.md`)
- Booking uses Sites published chrome when available (same authority as portal)
- Dark surfaces charcoal `#121212` (not slate navy) via `CustomerTheme`
- Customer composition: distinct page heading vs step title; quieter progress strip; token-based borders/buttons; phone wrap fix
- Local LNP catalog on `lnpbaseline` only
- Builder IA proposal (review only) + original-design recovery limitation stated
- Naming defaults: Request an appointment / identity-verify wording

## Verified locally on lnpbaseline

- Homepage Sites chrome + cerulean/goldenrod/charcoal
- `/book` Sites chrome present (`arksites-chrome-header`)
- Dark booking body/header/aside `#121212`
- No duplicate “What can we help with?” page+step titles
- Catalog shows proposal services + Something else

## Remaining defects / incomplete

- Clean Vite rebuild from candidate source (still using production build artifact locally)
- Committed sites-cms `scopeCss` pin (local patch/history)
- Full integrated regression suite on clean pins (#144 lifecycle, instant/request/mobile/embed) — see `tests/RESULTS_POLISH.md`
- Instant / mobile-address / embed journey screenshots (request path + receipt captured)

## Added this pass

- Step + schedule + receipt screenshots under `journey-steps/`
- Contrast summary (0 AA fails on sampled visible elements)
- Builder IA wireframe PNGs under `admin-proposals/`
- Identity-vs-confirmation Builder alert copy + softer branding labels

## Outstanding owner decisions

- Approve Builder IA before any redesign
- Approve catalog durations/approval flags for production apply
- Merge authorization for #343 / #455 / #456
- Accept clean-runtime cutover plan

## Review URLs

- http://lnpbaseline.ark-demo-local.test/
- http://lnpbaseline.ark-demo-local.test/book
