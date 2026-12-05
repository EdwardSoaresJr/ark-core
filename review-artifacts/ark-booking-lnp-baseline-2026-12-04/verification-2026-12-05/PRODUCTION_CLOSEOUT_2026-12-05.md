# ARK Booking — Production closeout

**Status:** Deployed on shared SaaS; owner-led Booking Builder configuration is the next step.  
**Evidence commit:** [`ca495d92`](https://github.com/EdwardSoaresJr/ark-core/commit/ca495d9258f88c22491993b1be2be114491971f8)  
**Cutover report:** [PRODUCTION_CUTOVER_2026-12-05.md](./PRODUCTION_CUTOVER_2026-12-05.md)  
**Operational handoff:** [OPERATIONAL_CONFIGURATION_HANDOFF.md](./OPERATIONAL_CONFIGURATION_HANDOFF.md)

---

## 1. Live production identity

| Layer | Revision |
|--|--|
| Host | `ark-saas-prod-1` (`165.22.174.183`) · `/var/www/ark-stancl` |
| Mechanism | `deploy/deploy.sh` |
| SaaS | `8ff7005544c3e34fba4510d793318d706186a36b` |
| Core | `6aeb564466ec8973be92b85044754f25dd5bab44` |
| Sites-CMS | `868ebb8633a899462b27d78734eaf440a1166820` |

Authorized shared-code tenants: LugsNPlugs, Molly Auto, Amaya Underground Performance, Public Demo, MV Workshop.

---

## 2. Preserved evidence and rollback

| Artifact | Location / identity |
|--|--|
| Cutover evidence (GitHub) | Core branch `evidence/book-apt-phase-1c-2026-12-04` @ `ca495d92` |
| Screenshots | `production-2026-12-05/screenshots/` |
| Pre-deploy verified backup | `/var/backups/ark-stancl/ark-stancl-20261205T192423Z.tar.gz.gpg` · sha256 `56a44270f380181b817b504071c1b1358feb0bab0deb205fe08586d04387c5e8` · `tenants_complete=yes` |
| Rollback application tip | SaaS `43ceaa6ab4a1e1ef8bab91fa6ab63b05a78c08ac` + Core `c59e07cc24490c5e289c7650ca54fbf4590d0a7f` via the same `deploy/deploy.sh` (no pending migrations in this cutover) |
| Prior website authoritative baseline | `lnp-authoritative-baseline-20261204T173335Z` (preserved; not discarded) |

### Historical design / evidence branches (preserve; do not delete)

| Branch | Role |
|--|--|
| `evidence/book-apt-discovery-2026-12-04` | Discovery |
| `evidence/book-apt-phase-1a-2026-12-04` | Phase 1A |
| `evidence/book-apt-phase-1b-2026-12-04` | Phase 1B |
| `evidence/book-apt-phase-1c-2026-12-04` | Phase 1C + production cutover evidence |
| `feat/book-appointment-popup` | Popup design lineage |
| `feat/book-apt-owner-ux-2026-12-05` | Owner UX lineage |

---

## 3. CMS archives — partial vs complete

### Partial (CTA mutation pack only)

| Item | Value |
|--|--|
| Archive | `/var/backups/ark-stancl/lnp-cms-cta-baseline-after-20261205T1932Z.tar.gz` |
| sha256 | `56a14bdcaced0af07e76bb5363f92a0f331a15018d7467387c08ce1a5276b36b` |
| Pre-mutation HTML dir | `/var/backups/ark-stancl/lnp-cms-cta-request-appointment-20261205T1931Z/` |
| Contents | Mutated `page_design` HTML fragments + header/footer layout parts + apply reports |
| **Not included** | Media binaries, full `data.json` table dump, website settings package, navigation/redirects inventory, restoration runbook suitable for full website recovery |

**Do not treat the CTA pack as a full website restore source.**

### Complete recoverable post-CTA baseline (established 2026-12-05)

| Item | Value |
|--|--|
| Archive ID | `lnp-cms-post-cta-baseline-20261205T193849Z` |
| Directory | `/var/www/ark-stancl/storage/app/cms-archives/lnp-cms-post-cta-baseline-20261205T193849Z/` |
| Tarball | `/var/backups/ark-stancl/lnp-cms-post-cta-baseline-20261205T193849Z.tar.gz` |
| sha256 | `832d169c4de2a1f6af4354e62c06d8381d878c64d2be5f6acb106fa0e384e690` |
| Export | `php artisan sites:export-native-cms-archive 5a2384d9-0669-46eb-b747-2b851cb46262 --all-pages` |
| Counts | 60 pages · 60 designs · 60 slugs · 36 media · `native_cms_website` schema v1 |
| Restore notes | `RESTORATION.md` inside the archive directory |
| Prior complete baseline (pre-CTA wording) | `lnp-authoritative-baseline-20261204T173335Z` — still preserved |

Verify:

```bash
sha256sum -c /var/backups/ark-stancl/lnp-cms-post-cta-baseline-20261205T193849Z.tar.gz.sha256
```

Dry-run import (isolated tenant only; requires separate owner authorization to write):

```bash
php artisan sites:import-native-cms-archive <target-tenant> \
  --archive=/var/www/ark-stancl/storage/app/cms-archives/lnp-cms-post-cta-baseline-20261205T193849Z \
  --replace-native --dry-run
```

---

## 4. Authenticated navigation paths

Sign in as shop staff on the LugsNPlugs tenant, then:

| Surface | URL |
|--|--|
| Booking Builder | https://lugsnplugs.arksms.com/app/booking-builder |
| Booking Settings | https://lugsnplugs.arksms.com/app/settings/booking |
| Appointment Requests | https://lugsnplugs.arksms.com/app/appointments |

Same paths on `https://lugsnplugs.com` when staff session resolves that host. Builder also links “Appointment requests” to the appointments index (`operations.appointments.index`).

---

## 5. Verification limitations (preserved)

- Authenticated Booking Builder and Booking Settings were **not** exercised (login wall only; routes returned 302).
- No production appointment request was submitted.
- Mobile production pop-up screenshots remain outstanding (desktop popup + full-page `/book` light/dark captured).
- Molly Auto remains unopened (`mollyauto.arksms.com` 503); pre-existing, not a cutover regression.

---

## 6. Tracking

- Core evidence: `ca495d92` on `evidence/book-apt-phase-1c-2026-12-04`.
- GitHub issue [#122](https://github.com/EdwardSoaresJr/ark-core/issues/122) updated with production deployed disposition.
- Next step: **owner-led** configuration and acceptance of the live Booking Builder (no further redesign in this closeout).
