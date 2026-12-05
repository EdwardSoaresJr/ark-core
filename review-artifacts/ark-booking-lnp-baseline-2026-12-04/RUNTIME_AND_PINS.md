# Clean reproducible runtime — status

## Accepted archive (unchanged)

`lnp-baseline-revision-website-final-acceptance-20261204T202058Z`  
SHA256 `6b38019758ed839ef3901ff00694508323e7ff35473ff6bf1ecd8c42ba911987`

## Required product pins (committed)

| Layer | Branch / tip | Notes |
|--|--|--|
| Core | `feat/book-apt-portal-144` | Charcoal `CustomerTheme`, `CustomerSurfacePublishedChrome`, shell `headerHtml` |
| SaaS | `feat/book-apt-phase-1c` | Booking layout chrome wiring, composition CSS, naming |
| Sites | package in SaaS | `PublishedWebsiteChrome` binding |

## Local replica accommodations still present (must graduate)

| Accommodation | Status |
|--|--|
| Production Vite `app-f0sAy_zr.css` copied into public/build | **Not clean** — rebuild from candidate source required |
| `sites-cms` `PageDesignRenderer::scopeCss` chrome prefix | Must be committed in sites-cms package / pin |
| Layout migrations on synthetic tenant | Document as required migrate step |
| Media path under tenant storage | Import destination must be serving worktree |
| Vendor Core overlays for shell/theme on demo-comms | Replace by installing Core pin |

## Build instruction (target)

1. Install Core pin that includes charcoal theme + published chrome shell.
2. Install SaaS pin with booking chrome wiring.
3. `npm ci && npm run build` in SaaS — use generated assets, not production copy.
4. Ensure sites-cms with chrome-aware `scopeCss` is the Composer pin.
5. `sites:import-native-cms-archive` into isolated synthetic tenant only.
6. Migrate Sites layout tables before import.

## Not done this pass

Full clean rebuild + full integrated regression (request/instant/mobile/embed/#144 matrix + contrast spreadsheet) remains **pending** and must not be marked complete.