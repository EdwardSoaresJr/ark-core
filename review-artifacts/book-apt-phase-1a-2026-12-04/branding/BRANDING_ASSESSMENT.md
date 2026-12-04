# Book APT branding vs accepted LugsNPlugs marketing website

**Website baseline:** `lnp-baseline-revision-website-final-acceptance-20261204T202058Z`  
**Website evidence:** `213c40054f66c16bbf0191bd5bfdd5ce43e5ab93`  
**Booking evidence:** local `lnpreview` screenshots (actual implementation, not mockups)

## Marketing tokens (accepted)

| Token | Value |
| --- | --- |
| Cerulean (primary) | `#007DA6` |
| Goldenrod (accent) | `#E6A000` |
| Charcoal (ink) | `#171717` |
| Surface | `#ffffff` |
| Typography | Figtree (heading + body) on accepted site settings |

## What booking already supports

| Mechanism | Effect |
| --- | --- |
| `BookingProductSettings.header_color` | Drives `--akb-brand` / primary buttons / wizard header |
| Factory `#14304d` left unchanged | Follows customer theme / published Sites `--public-brand` |
| Explicit header color (as on lnpreview `#007da6`) | Booking works **without** Sites publish |
| Shop name in header | Text brand signal |
| Appearance toggle on customer shell | Light/dark around booking |
| Background image option | Optional atmosphere |

## Assessment vs website

| Area | Continuity today | Gap |
| --- | --- | --- |
| Cerulean | Achievable via header_color or Sites brand inherit | Production LNP still on factory `#14304d` (inherits Sites when published) |
| Goldenrod | Not a first-class booking accent | CTAs/progress use brand teal only; goldenrod unused in wizard |
| Charcoal | Body text leans slate system colors | Not charcoal `#171717` |
| Typography | Booking CSS system stack | Does not load Figtree unless shell/Sites provides it |
| Header / logo | Text shop name; calendar icon | No logo mark in booking header (Sites shell may show name only) |
| Button hierarchy | Single primary pill (`akb-btn`) | Matches functional hierarchy; visual weight differs from marketing CTAs |
| Service cards | Clean 2-col / stacked mobile | Functional; less “designed” than marketing service pages |
| Progress | Step N of 6 segments | Clear; utilitarian |
| Mobile | Usable single column | Demo banner + Herd badge clutter review shots only |
| Confirmation | Strong request-vs-confirmed language | Good; brand accent limited to header |

## Recommendations (Phase 1B/1C — not implemented here)

1. Prefer **optional** brand token mapping (primary + accent + ink + font) in Builder branding — still tenant settings, never LNP-hardcoded.  
2. Keep Sites inheritance when header is factory default; keep explicit header for shops without Sites.  
3. Do **not** modify the completed marketing website to “fix” booking.  
4. Production LNP: owner may set header to `#007DA6` and/or rely on published Sites brand — **product decision**.

## Evidence screenshots

See `screenshots/desktop/new-customer/01-services.png`, `…/08-request-confirmation.png`, `mobile/new-customer/01-services.png`, `desktop/01-services-dark.png`, `desktop/embed-mode.png`.
