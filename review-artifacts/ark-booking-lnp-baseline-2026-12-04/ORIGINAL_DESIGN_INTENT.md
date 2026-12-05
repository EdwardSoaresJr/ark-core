# Original design intent — qualities to restore (recommendations only)

**No administrative redesign in this pass.** Findings for owner / ChatGPT review.

## Sources reviewed

- Discovery screenshots (`historical/original-customer/`, `historical/original-admin/`)
- Phase 1A baseline customer + builder captures
- Landmark history in `historical/HISTORICAL_REFERENCES.md` (Shop #173, verify-first #198, wider desktop #205)

## What made the earlier experience feel premium

| Quality | Historical signal | Current risk |
|--|--|
| Strong service-first hierarchy | Large, scannable service cards; one job per step | Builder/admin chrome can leak into customer perception if inherit fails |
| Natural customer language | “Find your information”, plain step titles | Occasional product/engineering phrasing in staff surfaces |
| Intentional spacing | Wide desktop layout (#205); breathing room around cards | Dense Tabler admin patterns should not dictate customer UI |
| Shop branding continuity | Brand color drives CTAs/chips | Generic navy `#14304d` fallbacks when inherit is unset |
| Mobile clarity | Single-column cards, large hit targets | Must remain primary acceptance surface |
| Light/dark cohesion | Charcoal dark surfaces, not navy panels | Hardcoded slate ink can fight Sites tokens |

## Customer-facing restoration targets (engine stays Booking 2.0)

1. Keep Sites chrome + inherited tokens as the primary LugsNPlugs acceptance path (done on `lnpbaseline`).
2. Soften leftover slate/navy hardcodes so brand/ink CSS variables win (started in `booking.css`).
3. Preserve focused progression; do not expose Builder complexity on `/book`.
4. Prefer photographic/service imagery and shop identity over generic SaaS-blue shells.

## Explicit non-goals this pass

- Do not restore obsolete V1 application code.
- Do not remove Booking 2.0 capabilities.
- Do not redesign Booking Builder without owner approval.
