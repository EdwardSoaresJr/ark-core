# ARK Booking — Production Deployment & Rollback Manifest

**Status:** Prepared for owner **Deploy the approved release** authorization.  
**Production cutover:** NOT performed in this session.  
**Live CMS / catalog:** NOT mutated.

Target shop: `lugsnplugs.arksms.com` on shared SaaS host `ark-saas-prod-1` (`165.22.174.183`), app `/var/www/ark-stancl`, via `deploy/deploy.sh`.  
Shared-code impact covers every tenant on that host when the owner authorizes it.  
Do **not** treat `lnp.arksms.com` or legacy Docker `143.110.199.236` as this target.

---

## Merged revision matrix

| Layer | Role | SHA | Notes |
|--|--|--|--|
| Core approved head | PR #344 tip | `697ee12cf8b68264f6433f9971e9e767df99b52c` | Request Appointment CTA + #343 portal adoption |
| Core merge commit / `main` | Merged | `6aeb564466ec8973be92b85044754f25dd5bab44` | Parents: `0ee53f0c` + `697ee12c` |
| SaaS accepted visual tip | Pre-sync | `690b62bb8c49561a0f4567ab2b173f029b4ba121` | Neutral backdrop + untinted selection |
| SaaS synchronized head | Post Core pin | `6959b9b6e2ae204ba3f2dee4814ed13865780daf` | Pins Core to `6aeb5644` |
| SaaS merge commit / `main` | Merged | `8ff7005544c3e34fba4510d793318d706186a36b` | Parents: `4a475b1b` + `6959b9b6` |
| Sites-CMS pin | Unchanged | `868ebb8633a899462b27d78734eaf440a1166820` | |
| Evidence | Acceptance pack | `070c2aa6edf74b34ea2918e37ff1d54195dc4b7f` (+ this manifest commit) | |

### Package pins (SaaS `main` @ `8ff70055`)

- `ark/core`: `6aeb564466ec8973be92b85044754f25dd5bab44` (git source + zip dist)
- `ark/sites-cms`: `868ebb8633a899462b27d78734eaf440a1166820`

### Superseded PRs

| PR | Disposition |
|--|--|
| Core #343 | Auto-resolved **MERGED** when #344 landed; tip `2603f409` on Core `main`; closeout comment recorded |
| SaaS #456 | Auto-resolved **MERGED** when #460 landed; tip `9d784adc` on SaaS `main`; closeout comment recorded |
| SaaS #455 | **CLOSED** (not independently merged); content present via `21a62089` (patch-id match to `f0dafa8e`) |

Branches and review history retained. Historical checkpoints not deleted.

---

## Current production (re-verify at deploy)

As of this preparation:

- `https://lugsnplugs.arksms.com/up` → HTTP 200 / `OK` (read-only probe 2026-12-05).
- Exact serving application SHAs / image digest: **re-read from Landlord release records and the live container at deploy authorization** before cutover. Do not assume this document’s historical protocol sample (`d926813` / `04f31a7` from 2026-10-20) is still current.

Record at cutover:

- Live SaaS SHA / image digest  
- Live Core pin inside that release  
- Prior verified backup ID  

---

## New application revisions to deploy

1. Build/publish the SaaS release artifact from **`8ff7005544c3e34fba4510d793318d706186a36b`** (or an immutable image digest produced from that commit).  
2. That artifact must install Core pin **`6aeb5644…`** and Sites-CMS **`868ebb86…`**.  
3. Prefer `composer` preferred-install **source** for `ark/core` so `tests/ParallelTestingConfiguration.php` is present in build environments that classmap it (zip archives still export-ignore `/tests` except where `.gitattributes` negation applies).

---

## Migrations

- **No new database migrations** were introduced by Core #344 or SaaS #460 relative to their pre-merge `main` tips.  
- Shop-release must still run its normal migrate step against the named release; apply only migrations the release tooling lists as pending for that shop.  
- Do not invent ad-hoc migrate commands outside Landlord shop-release.

---

## Backup & integrity

Before any production migrate/swap (shop-release `--deploy`):

1. Verified backup of the LugsNPlugs tenant database and required storage (shop-release performs this).  
2. Confirm backup restore point ID is recorded in the release log.  
3. Square / payments preflight checks that shop-release already enforces.  
4. Preserve managed texting / live environment variables (shop-release keeps them).

---

## Candidate asset build

1. Install dependencies with the synchronized pins (`composer install` / update as the release image build does).  
2. Ensure booking static assets are the committed `packages/ark-shop/resources/booking/{booking.css,booking.js,embed.js}` served by `PublicBookingController` asset routes (mtime-based `?v=`).  
3. Frontend Vite build for Sites/chrome as required by the current SaaS release image recipe — do **not** copy production CSS from an older host.  
4. Confirm embed backdrop rule contains `rgb(0 0 0/.65)` and selected cards use neutral `--public-surface-shop` (no brand `color-mix` fill).

---

## Deployment procedure (when authorized)

Owner message must be: **Deploy the approved release** naming artifact `8ff70055…` and target `lugsnplugs.arksms.com` / `ark-saas-prod-1`, and must authorize shared-code impact on every tenant on that host.

1. As root on `ark-saas-prod-1` with the designated integration-owner SSH identity:  
   `ARK_STANCL_BACKUP_VERIFY=integrity bash /var/www/ark-stancl/deploy/deploy.sh 8ff7005544c3e34fba4510d793318d706186a36b`  
2. Confirm the fresh backup archive, checksum, and `tenants_complete=yes` before trusting the checkout.  
3. Do **not** use Landlord Docker shop-release, Coolify, freeze/unfreeze, or hand-replace assets.  
4. After shared application healthy: execute **PRODUCTION_CMS_CTA_MANIFEST.md** for the **LugsNPlugs tenant only** (backup `published_html` first).  
5. Do **not** publish the synthetic LugsNPlugs service catalog.

---

## Rollback procedure

1. Redeploy the recorded pre-cutover SaaS git ref with the same `deploy/deploy.sh` (migrations are forward-only — assess schema compatibility before any DB restore).  
2. If CMS CTA was published: restore prior LugsNPlugs `sites_layout_parts` / `page_designs` `published_html` from backup/revision only.  
3. Confirm `/up` for all shops on the host, plus LugsNPlugs `/book` and header Request Appointment launcher.  
4. Do not use maintenance.php / `artisan down` / freeze scripts unless separately authorized.

---

## Production smoke-test checklist

- [ ] `https://lugsnplugs.arksms.com/up` → 200  
- [ ] Desktop header **Request Appointment** opens booking pop-up  
- [ ] Parent modal backdrop is neutral black (`rgba(0,0,0,~0.65)`), not navy  
- [ ] Selected and unselected service cards share the same neutral surface; brand on border/checkbox/Next only  
- [ ] Light and dark appearances  
- [ ] Mobile pop-up  
- [ ] Full-page `/book`  
- [ ] Service details progressive step; modal Back/Next reachable with long content  
- [ ] Demo disclosures absent on production (production is not lnpbaseline)  
- [ ] Staff Booking Builder loads; ARK Booking naming intact  
- [ ] Portal adoption / booking verify smoke (no outbound customer spam — use synthetic/test contacts only if required)  
- [ ] After CMS step: public CTAs read **Request Appointment** per manifest  

---

## Explicit non-goals (this release)

- No live CMS mutation until after application deploy authorization.  
- No production service catalog publication.  
- No Booking Builder redesign.  
- No new ARK Booking product scope.  
- No customer portal/editor development.

---

## Post-merge local verification (already run)

Against synchronized SaaS head with Core `6aeb5644`:

| Suite | Result |
|--|--|
| BookAppointmentProductTest | OK 17 / 423 |
| Hosted portal adoption + HttpSecurity | OK 11 / 227 |
| ShopBookingTest + HostedShopMailClientReadiness | OK (included in 36-test combined run; 719 assertions total with booking suites) |
| Combined required PHPUnit batch | OK 36 / 719 |
| TenantIsolationTest | OK 6 / 91 |
| Core Booking + PortalBookingIdentityAdoption + BookingSurfaceBridge @ Core `main` | OK 43 / 312 |
