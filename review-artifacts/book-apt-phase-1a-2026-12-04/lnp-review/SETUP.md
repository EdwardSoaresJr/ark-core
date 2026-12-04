# Isolated LugsNPlugs Book APT review — setup

## Review URL (local)

**http://lnpreview.ark-demo-local.test/book**

| Surface | URL |
| --- | --- |
| Book APT | http://lnpreview.ark-demo-local.test/book |
| Embed | http://lnpreview.ark-demo-local.test/book?embed=1 |
| Book Service Builder | http://lnpreview.ark-demo-local.test/app/booking-builder |
| Staff login | http://lnpreview.ark-demo-local.test/app/login |
| Online requests | http://lnpreview.ark-demo-local.test/app/appointments |
| Schedule | http://lnpreview.ark-demo-local.test/app/schedule |

Owner (synthetic): `lnpreview-owner@ark-demo-local.test` / `lnp-phase1a-review-only`  
Verification: **PublicDemo** channel only (codes shown in UI; no SMS/email to real people).

## Prerequisites

1. Herd site `ark-demo-local` → `/Users/edwardsoares/Herd/ark-wt/ark-stancl-demo-comms`
2. Local MySQL with `ark_local_demo_*` central DB + tenant prefix (script refuses otherwise)
3. PHP 8.4 + app bootstraps

## Reproduce

```bash
cd /Users/edwardsoares/Herd/ark-wt/ark-stancl-demo-comms
php /Users/edwardsoares/Herd/ark-core/review-artifacts/book-apt-phase-1a-2026-12-04/lnp-review/prepare-lnp-booking-review.php
```

Idempotent. Writes `SETUP_RESULT.json`.

## What the fixture configures

- Synthetic tenant `lnpreview` / PublicDemo / ShopDataClass synthetic  
- Shop name + cerulean booking header `#007da6` (marketing tokens; **not** hardcoded into ARK Shop app)  
- Appointment-request mode, weekday+Saturday hours, drop-off visit length  
- Diagnostics-first catalog (9 intent cards + review-only mobile battery card) via Builder models  
- Synthetic customer Alex Reviewer + 2016 Honda Civic  
- Simulated verification only  

## Screenshots

```bash
cd /Users/edwardsoares/Herd/ark-core/review-artifacts/book-apt-phase-1a-2026-12-04
node capture-lnp-booking-journey.mjs
```

Outputs under `screenshots/`.
