# ARK Booking — naming and shared customer branding notes

## Product naming (customer/staff visible)

| Prior | Adopt |
|--|--|
| Book APT | **ARK Booking** |
| Book Service Builder | **Booking Builder** |
| Booking Product Settings | **Booking Settings** |
| Online Requests Waiting | **Appointment Requests** |

Website CTAs remain “Book an Appointment” / “Request an Appointment”.

Internal packages, routes (`/book`, `/app/booking-builder`), tables, and API contracts stay unless a functional change requires otherwise.

## Shared branding on the LugsNPlugs replica

Observed on http://lnpbaseline.ark-demo-local.test/book after archive restore:

- Sites published chrome (header/footer/nav) wraps booking.
- Shop logo via `logo_path` → `/shop-files/shop-logos/...`
- Cerulean `#007da6` / Figtree from Sites + booking inherit mode.
- Portal access (`/portal/access`) uses the same customer shell family.

`branding_mode=inherit` is set on the replica booking settings.

## Independence

`lnpreview` / other synthetic tenants remain for non-Sites, embed, and custom branding functional tests. They are not the LugsNPlugs visual acceptance baseline.

## Future consolidation (not Phase 1C rewrite)

Prefer one shop identity source for Sites + Booking + Portal defaults, with surface-specific overrides. Document only — no broad theme-system rewrite in this pass.
