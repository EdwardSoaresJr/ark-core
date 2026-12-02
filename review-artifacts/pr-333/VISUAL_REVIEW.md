# Visual review — PR #333 appointment service addresses

Local surface: `http://ark-core-mobile-333.test` (Herd-linked worktree `ark-core-boundary-cleanup`, tip `342139b8`, DB `ark_core_mobile_333`).
Logged in as seeded `advisor@ark.test`.

## Captures

| File | Viewport | Shows |
|------|----------|-------|
| desktop-create-shop-location.png | ~1440 | Create form, Where service happens = At the shop |
| desktop-create-onsite-empty.png / desktop-create-mailing-prefill.png | ~1440 | On-site location + mailing prefill |
| desktop-create-structured-onsite-address.png | ~1440 | Structured on-site service address fields filled |
| desktop-edit-onsite-address.png | ~1440 | Edit appointment with customer_site address |
| desktop-edit-shop-location-unchanged.png | ~1440 | Shop appointment edit path (no address fields) |
| desktop-edit-legacy-no-service-address.png | ~1440 | Existing appointment without service address (shop default) |
| desktop-customer-hub.png | ~1440 | Customer hub (mailing address edit UI not present; API/mobile intake) |
| mobile-create-shop-location.png | ~390 | Create shop path |
| mobile-create-onsite-mailing-prefill.png | ~390 | Create on-site + mailing prefill |
| mobile-edit-onsite-address.png | ~390 | Edit on-site address |
| mobile-edit-legacy-no-service-address.png | ~390 | Legacy/no service address edit |

## Verification notes

- Shop location path hides structured address fields (unchanged behavior).
- On-site (customer_site / fleet_site) reveals Street/Apt/City/State/ZIP/notes.
- "Use customer mailing address" prefills from customer mailing/billing fields.
- Staff customer hub does not expose address edit inputs; mailing is used via appointment prefill. Customer address patch remains on mobile intake API.
