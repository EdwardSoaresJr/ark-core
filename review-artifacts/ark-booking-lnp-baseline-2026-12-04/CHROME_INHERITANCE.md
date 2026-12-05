# Chrome inheritance — marketing vs booking vs portal

## Precise authority (not “complete website chrome reuse” by default)

| Surface | Chrome source | Brand tokens |
|--|--|--|
| Marketing pages (`/`, services, warranty) | **Sites published layout** (`.arksites-chrome-header` / footer) | CustomerTheme `public-surface` + page design CSS |
| ARK Booking (`/book`) | **Same Sites published chrome** when `CustomerSurfacePublishedChrome` is bound and designed layout resolves | Same `CustomerTheme` charcoal/cerulean tokens |
| Customer portal | Same Sites published chrome via portal `app` shell | Same |
| Booking **without** Sites / designed chrome | Core `customer-header` / `customer-footer` fallback | Still `CustomerTheme` (shop theme), not Sites nav |
| Embed (`?embed=1`) | No site chrome — compact booking document only | Booking brand vars / inherit |

## What was wrong in earlier claims

Earlier evidence described booking as using “the same Sites header/footer” while screenshots showed the **Core customer shell** (`customer-header`). That was **partial brand inheritance** (colors/fonts via `--public-*`), not Sites chrome reuse.

Root causes on the local replica:

1. Served Core lacked `CustomerSurfacePublishedChrome` + shell props `headerHtml`/`footerHtml`.
2. Booking layout did not request published chrome (portal already did).
3. Dark surfaces used old `CustomerTheme` slate navy (`#0f172a`) instead of charcoal (`#121212`).

## After correction

Booking layout resolves published chrome the same way portal does. On `lnpbaseline`, `/book` renders `.arksites-chrome-header` with the accepted LugsNPlugs nav/logo.

Do not describe Core customer-header fallback as Sites chrome.