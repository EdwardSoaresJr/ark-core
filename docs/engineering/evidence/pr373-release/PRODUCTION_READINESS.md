# Production readiness — Core PR #373 / Stancl pin

**Stop before production cutover.** Explicit owner authorization required to deploy.

## Versions

| Item | SHA |
| --- | --- |
| Owner-accepted Core UI | `500c54251450b8d9f1a070145b53b6ad5920c47a` |
| Merged Core (main) | `800d0e7901f09aaf4c63d9d38bb53750162f670d` |
| Stancl pin tip / staging | `b11435f88201c876a785bf9f5bfb01576328a8a8` |
| Prior Stancl / cert RC (rollback) | `482cbe5aa3706c345e90ac254b3eb5805a00fc32` |
| Prior Core pin / cert RC | `295599dcd44a60e5e82f9c9b8858ea9a54f04822` |
| Immutable VizyPay cert (do not modify) | Core `295599dc` · Stancl `482cbe5a` |

## Staging (verified)

- Host: `staging.arksms.com` / `157.230.172.143`
- Deployed Stancl `b11435f8…` with Core pin `800d0e79…`
- Pre-deploy integrity backup: `/var/backups/ark-stancl/ark-stancl-20261213T063733Z.tar.gz.gpg` (and subsequent deploy backup)
- Drift archived aside: `/var/backups/ark-stancl/pre-373-worktree-drift-20261213T070140Z/`
- Health: `/up` 200 (central + demo); demo `/app/login` 200
- `deploy/verify-ark-core-pin.sh` pass
- Financial dropdown CSS present (`ops-fin-dropdown__trigger` in `tabler-CjlOJxAo.css`)
- Forward env flags on staging were **already** `PROCESSING/BOARDING=true` before this deploy; deploy did not change `.env`. No merchant applications initiated.
- Square env keys remain present (values not logged)

## Production (proposed — not deployed)

| | |
| --- | --- |
| Current production target | `lugsnplugs.arksms.com` on `143.110.199.236` |
| Current production SHA | Probe timed out this session — confirm live HEAD/`deploy/ark-core-lock-sha.py` before cutover |
| Proposed production SHA | Stancl `b11435f88201c876a785bf9f5bfb01576328a8a8` (Core `800d0e79…`) |
| Rollback SHA | Stancl `482cbe5aa3706c345e90ac254b3eb5805a00fc32` (Core `295599dc…`) |

### Backup / rollback

1. Production `deploy/deploy.sh` takes a verified backup before checkout (`ARK_STANCL_BACKUP_VERIFY=integrity` recommended).
2. Rollback: `ARK_STANCL_BACKUP_VERIFY=integrity bash /var/www/ark-stancl/deploy/deploy.sh 482cbe5aa3706c345e90ac254b3eb5805a00fc32`
3. Additive tenant migrations from this Core pin are retained on application rollback (do not destructive `migrate:rollback` unless separately authorized).

### Migration plan

- Core/Shop migrations apply via `tenants:migrate` inside deploy for opened shops.
- No maintenance window required for additive financial-controls schema if deploy completes cleanly; watch Horizon/Reverb restart.

### Post-deploy smoke (production, after owner auth)

- `https://lugsnplugs.arksms.com/up` → 200
- Authenticated RO worksheet: tax/fee dropdowns, deposit/payment timestamps, Square capture path, ARK Pay CTA destinations
- Confirm Forward not newly activated beyond existing production policy
- LugsNPlugs tenant: existing ROs, approved estimates, invoices, deposit/receipt reconciliation

## Genuine notes (not blockers for owner auth decision)

1. Staging shop-asset build required a one-time ownership fix on `packages/ark-shop` / `public/build-saas` after nested drift cleanup — watch the same on production if present.
2. Production SSH probe from this session timed out; confirm live SHA on-box before cutover.
3. Optional Learn more URL remains non-blocking if primary ARK Pay onboarding action works.

## Explicit stop

**No production deployment without a separate owner message naming artifact `b11435f88201c876a785bf9f5bfb01576328a8a8` and target `lugsnplugs.arksms.com`.**
