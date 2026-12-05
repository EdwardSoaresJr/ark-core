# Production cutover — BLOCKED BEFORE CUTOVER

**Disposition:** `BLOCKED / ROLLED BACK — SPECIFIC REASON`  
**Shop state:** Unchanged. No migrate, checkout, CMS publish, container swap, freeze, or maintenance.

Recorded at cutover authorization attempt: 2026-12-05T18:50Z–19:00Z (UTC).

---

## Authorized request (unchanged)

| Item | Value |
|--|--|
| Command | Deploy the approved release |
| Target | `lugsnplugs.arksms.com` |
| SaaS artifact | `8ff7005544c3e34fba4510d793318d706186a36b` |
| Core pin | `6aeb564466ec8973be92b85044754f25dd5bab44` |
| Sites-CMS pin | `868ebb8633a899462b27d78734eaf440a1166820` |
| Prescribed mechanism | Landlord `host/shop-release` via `cursor-release` |
| Evidence pack | `5dac5d7d` / branch `evidence/book-apt-phase-1c-2026-12-04` |

Authorized artifact verified locally: `8ff70055` is on `origin/main`; `composer.lock` pins Core `6aeb5644…` and Sites-CMS `868ebb86…`.

---

## Live serving identity (re-read; do not trust historical samples)

| Probe | Result |
|--|--|
| DNS `lugsnplugs.arksms.com` | `165.22.174.183` (`ark-saas-prod-1`) |
| Public `/up` | HTTP 200 `OK` |
| Public `/book` | HTTP 200 |
| Public homepage | HTTP 200 |
| App path | `/var/www/ark-stancl` |
| Live SaaS HEAD | `43ceaa6ab4a1e1ef8bab91fa6ab63b05a78c08ac` |
| Live Core pin | `c59e07cc24490c5e289c7650ca54fbf4590d0a7f` |
| Live Sites-CMS pin | `868ebb8633a899462b27d78734eaf440a1166820` (already matches required) |
| Last deploy log | `2026-12-05T17:24:52Z` ref `43ceaa6a…` backup `ark-stancl-20261205T171949Z.tar.gz.gpg` |
| Services | nginx, php8.4-fpm, redis, `ark-stancl-horizon`, `ark-stancl-reverb` active |
| APP_ENV / APP_DEBUG | production / false |

Rollback artifact for current live: redeploy SaaS `43ceaa6a…` (Core `c59e07cc…`) via the same host’s `deploy/deploy.sh`.

Prior verified backup still on host (from last deploy, sha256 match):

- Archive: `/var/backups/ark-stancl/ark-stancl-20261205T171949Z.tar.gz.gpg`
- sha256: `ac22fa2c01df6c42952f7d87486bfce0c600656d274650376583e21e14c4e0a9`
- tenants sidecar: `tenants=5 opened=4 missing_database=0 missing_storage=0` / `tenants_complete=yes`

Authoritative website baseline preserved (untouched):

- `lnp-baseline-revision-website-final-acceptance-20261204T202058Z`

DigitalOcean Docker host `143.110.199.236` (historical Landlord shop-release node): SSH timed out; DNS no longer points the authorized target there. Vultr `149.28.249.13`: SSH timed out. Neither was used.

---

## Stop condition — multi-tenant impact

Authorization §2: if the deployment mechanism affects tenants beyond the authorized scope, stop and report before proceeding.

Live production is shared Stancl on `ark-saas-prod-1`. The established mechanism for this host is:

```bash
bash /var/www/ark-stancl/deploy/deploy.sh <git-ref>
```

That checkout updates **one shared application** for every tenant on the node:

| Tenant id | Domains |
|--|--|
| `09d3a32b-8838-43de-b18f-27ace423d7ca` | `mollyauto.arksms.com` |
| `5a2384d9-0669-46eb-b747-2b851cb46262` | `lugsnplugs.arksms.com`, `lugsnplugs.com`, `www.lugsnplugs.com`, `portal.lugsnplugs.com`, `autorepairkeeper.com`, `www.autorepairkeeper.com` |
| `8adf97fd-dcd5-48b6-8ca8-ce3fd93cd0c7` | `amayaundergroundperformance.arksms.com` |
| `9fa2da23-19e4-42e3-9b7b-f5e5d4a9729a` | `demo.arksms.com` |
| `bb3110d8-6da1-47db-ad56-39448a08a110` | `mvworkshop.arksms.com` |

Authorized scope named only `lugsnplugs.arksms.com`. Cutover was not started.

---

## Additional blockers (any one is sufficient)

1. **Topology mismatch.** Manifest / owner message prescribe Landlord `shop-release` + `cursor-release` against a Docker shop container. Live LugsNPlugs is traditional SaaS (`deploy.sh` on `ark-saas-prod-1`). `docs/ARK-SAAS-PRODUCTION.md` states not to treat `143.110.199.236` as current LugsNPlugs production.
2. **Release key mismatch.** `~/.ssh/ark-ops/cursor-release` receives `Permission denied` on `165.22.174.183`. Root access used for read-only probes was `~/.ssh/id_ed25519`. Using that key for cutover would violate the prescribed `cursor-release` gate.
3. **Shop-release host unreachable.** `root@143.110.199.236` with `cursor-release` / `cursor-comms` times out; it cannot stage or swap for the DNS-serving host.

---

## What was not done

- No `deploy.sh` run
- No Landlord `remote-release.sh` / `shop-release.sh`
- No new production backup for this cutover (existing last-deploy backup left intact)
- No CMS CTA publish
- No catalog publish
- No freeze / `artisan down` / maintenance.php
- No paid GitHub Actions
- No feature development

---

## Unblock requirements (owner)

1. Explicitly authorize the **actual** mechanism: `ark-saas-prod-1` `deploy/deploy.sh` for artifact `8ff70055…`, **or** restore/point DNS and shop-release tooling to a single-shop Docker topology that matches the prescribed path.
2. Explicitly authorize impact on the **other four tenants** listed above (shared code deploy), or provide a tenant-scoped procedure that does not exist on this host today.
3. Provide working `cursor-release` (or separately authorize the operator key) for the chosen host’s release ledger / access model.
4. After those are named in the same deploy message, re-run: verified backup → deploy → app smoke → CMS CTA manifest → evidence commit.

---

## CMS / catalog

- CMS CTA (“Request Appointment”): **not applied** (blocked before application cutover).
- Production service catalog: **unchanged** (no publish).
