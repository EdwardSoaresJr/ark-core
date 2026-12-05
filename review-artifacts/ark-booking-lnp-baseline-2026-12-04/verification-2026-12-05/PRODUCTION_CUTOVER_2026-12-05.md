# Production cutover — ARK Booking shared SaaS

**Disposition:** `DEPLOYED — ALL AUTHORIZED TENANTS VERIFIED`  
**Host:** `ark-saas-prod-1` (`165.22.174.183`)  
**Mechanism:** `ARK_STANCL_BACKUP_VERIFY=integrity bash /var/www/ark-stancl/deploy/deploy.sh 8ff7005544c3e34fba4510d793318d706186a36b`  
**Operator access:** designated integration-owner SSH identity (`edwardsoares@Edwards-MBP.localdomain` / `~/.ssh/id_ed25519`), the sole key in root `authorized_keys`. `cursor-release` is not used on this host.

---

## Revision matrix

| Layer | Before | After |
|--|--|--|
| SaaS | `43ceaa6ab4a1e1ef8bab91fa6ab63b05a78c08ac` | `8ff7005544c3e34fba4510d793318d706186a36b` |
| Core | `c59e07cc24490c5e289c7650ca54fbf4590d0a7f` | `6aeb564466ec8973be92b85044754f25dd5bab44` |
| Sites-CMS | `868ebb8633a899462b27d78734eaf440a1166820` | `868ebb8633a899462b27d78734eaf440a1166820` |

Rollback identity: redeploy SaaS `43ceaa6a…` (Core `c59e07cc…`) via the same `deploy/deploy.sh`. Migrations in this release: none pending (central + opened tenants reported nothing to migrate).

Delta live→authorized also included already-merged SaaS founding-100 work from PR #458 ancestry; exact authorized tip `8ff70055` was deployed (not a newer main tip; main == authorized).

---

## Backup

| Item | Value |
|--|--|
| Archive | `/var/backups/ark-stancl/ark-stancl-20261205T192423Z.tar.gz.gpg` |
| sha256 | `56a44270f380181b817b504071c1b1358feb0bab0deb205fe08586d04387c5e8` |
| tenants sidecar | `tenants=5 opened=4 missing_database=0 missing_storage=0` / `tenants_complete=yes` |
| Verify mode | integrity (decrypt + manifest checksums) |
| Deploy log | `2026-12-05T19:29:37Z … ref 8ff70055… backup ark-stancl-20261205T192423Z.tar.gz.gpg` |

Prior authoritative website baseline preserved:  
`lnp-baseline-revision-website-final-acceptance-20261204T202058Z`

---

## Shared tenant verification

| Tenant | Domains | `/up` | Notes |
|--|--|--|--|
| LugsNPlugs | `lugsnplugs.arksms.com` (+ custom) | 200 OK | Booking verified |
| Amaya | `amayaundergroundperformance.arksms.com` | 200 OK | |
| Demo | `demo.arksms.com` | 200 OK | |
| MV Workshop | `mvworkshop.arksms.com` | 200 OK | |
| Molly Auto | `mollyauto.arksms.com` | 503 | **Pre-existing unopened** tenant (`provisioning_status` null); deploy log: not migrated (not opened). Not a cutover regression. |

Services after cutover: nginx, php8.4-fpm, redis, Horizon, Reverb active. Outbound/payment preflight OK (production / unlimited / smtp / provider).

---

## LugsNPlugs booking acceptance

- Homepage healthy; CTA labels **Request Appointment** after CMS step.
- `/book` 200; heading remains “Request an appointment”.
- Website launcher opens booking pop-up.
- Figtree inherited (`Figtree, ui-sans-serif…`).
- Modal `::backdrop` computed `rgba(0, 0, 0, 0.65)` (served `embed.js` contains `rgb(0 0 0/.65)`).
- Selected/unselected service cards use matching `var(--public-surface-shop)` (no brand fill); cerulean on borders/checkbox/Next.
- Services stage + progressive details markup present; Next reachable.
- Served assets: `/book/assets/booking.css?v=7d871ac7df`, `/book/assets/booking.js?v=7d871ac7df`, `/book/embed.js?v=7d871ac7df`.
- Staff routes `/app/booking-builder`, `/app/settings/booking` return 302 to login (no 500). Authenticated UI not exercised (no staff session).
- Portal `/portal` 200.
- Catalog unchanged: 4 `saas_booking_services`, fingerprint `48be5de1a9f60daa391651aed16615404b7f4d3c7013268733e70de8ac234a21`, questions=2. Synthetic review catalog **not** published.

Screenshots under `production-2026-12-05/screenshots/`.

---

## CMS CTA (LugsNPlugs only)

Applied after application health:

1. Label spans → **Request Appointment** (54 page designs + header).
2. Follow-up for plain appointment links (footer + mobile sticky Book Now).

| Check | Result |
|--|--|
| Header/footer | `Book an Appointment` / `Request an Appointment` / `Book Now` = 0; `Request Appointment` present |
| Published homepage HTML | 6× `Request Appointment`; 0 legacy appointment button strings |
| Natural prose | “Requesting an appointment…” retained |
| Other tenants | Not initialized / not mutated |
| CMS backups | `/var/backups/ark-stancl/lnp-cms-cta-request-appointment-20261205T1931Z/` |
| Partial CTA pack | `lnp-cms-cta-baseline-after-20261205T1932Z.tar.gz` sha256 `56a14bdc…` — **HTML fragments only**, not a full website restore |
| Complete post-CTA baseline | `lnp-cms-post-cta-baseline-20261205T193849Z` (60 pages / 36 media) · tarball sha256 `832d169c4de2a1f6af4354e62c06d8381d878c64d2be5f6acb106fa0e384e690` · see [PRODUCTION_CLOSEOUT_2026-12-05.md](./PRODUCTION_CLOSEOUT_2026-12-05.md) |

---

## Documentation corrected

- `docs/engineering/RELEASE_PROTOCOL.md` — shared SaaS `deploy.sh` is current LugsNPlugs path; Landlord Docker shop-release is legacy.
- `PRODUCTION_DEPLOYMENT_MANIFEST.md` — same topology correction.

---

## Limitations

- Authenticated Booking Builder / Settings / Appointment Requests UI not opened (login wall); routes answer 302.
- Mobile viewport popup screenshot not separately captured in this pack (desktop popup + full-page `/book` light/dark captured).
- Molly Auto remains unopened (503), as before this release.
- No end-to-end appointment submission (not authorized).
