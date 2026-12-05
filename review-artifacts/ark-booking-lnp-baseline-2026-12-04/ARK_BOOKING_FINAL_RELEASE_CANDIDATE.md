# ARK Booking — Final Release Candidate

**Date:** 2026-12-05  
**Evidence directory:** `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
**Prior evidence tip:** `059828eb` (preserved)  
**Evidence branch:** `evidence/book-apt-phase-1c-2026-12-04` (HEAD after this RC series)  
**Production deploy:** not performed  
**PR merges:** not performed  

---

## Verdict

**Not ready for production cutover.** Runtime stabilization and Builder IA landed on clean review branches; required product suites that were blocking are green on those tips. Remaining work: push/update independent PRs with the clean tips, capture full journey screenshot matrix on the clean Herd runtime, and finish broader suite matrix documentation. Do not treat this as READY FOR DEPLOYMENT.

---

## Exact revisions

| Artifact | Branch | Head SHA | Role |
| --- | --- | --- | --- |
| Core portal adoption + test boot | `feat/book-apt-portal-144-clean` | `0168489091f713ae7ba21cc8c6aac48194e93171` | Core #343 lineage + empty test `.env` + `.gitattributes` note |
| Core product tip (terminology) | (ancestor) | `1ef30067dd6f162435b2435df545431accfed0e2` | Included in clean tip |
| SaaS Phase 1C + harness + Builder IA | `feat/book-apt-phase-1c-clean` | `9f0ffa61cbad9b4f6100b9592d4c771ed124307c` | Presentation, Builder IA, mail harness, Core pin `01684890` |
| Phase 1A harness (landed into 1C clean) | `fix/book-apt-phase-1a-harness` | `f0dafa8e…` (cherry-picked) | HostedShopMailClient readiness + BookAppointmentProductTest fixtures |
| sites-cms | package pin | `868ebb8633a899462b27d78734eaf440a1166820` | `PageDesignRenderer::scopeCss($css, $prefix, $allowFixed)` present — **no package PR required** |
| Authoritative website archive | (immutable) | `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` | Do not modify |

### Independent reviewability (preserve)

| PR | Subject | Notes |
| --- | --- | --- |
| SaaS #455 | Phase 1A harness / mail readiness | Cherry-picked into Phase 1C clean; keep reviewable on its own branch |
| Core #343 | Portal booking identity adoption | Clean tip adds test-boot only; do not loosen adopted-proof lifecycle |
| SaaS #456 | SaaS portal adoption wiring | Keep independent of Builder IA where practical |
| sites-cms | — | **Not needed** at `868ebb86` |

### Proposed merge sequence (when authorized)

1. Core #343 / `feat/book-apt-portal-144*` → Core main  
2. SaaS pin advance to Core tip  
3. SaaS #455 harness (if not already contained) → SaaS main  
4. SaaS #456 portal integration  
5. SaaS Phase 1C presentation + Builder IA  

No production service catalog, CMS, or deploy steps in this sequence until an explicit deploy authorization names the artifact and target.

---

## Clean environment setup

Worktrees used for acceptance:

- Core: `/Users/edwardsoares/Herd/ark-wt/arkcore_booking_clean` @ `01684890`  
- SaaS: `/Users/edwardsoares/Herd/ark-wt/arkstancl_booking_clean` @ `9f0ffa61`  

### Install (reproducible)

```bash
# Core
cd arkcore_booking_clean
composer install
npm ci && npm run build   # produces public/build (e.g. app-BxSB1_Pz.css)

# SaaS
cd arkstancl_booking_clean
composer install          # ark/core pin → 01684890… zip; sites-cms → 868ebb86
# For PHPUnit: symlink or path-repo Core checkout so ParallelTestingConfiguration resolves
# (Composer zip export-ignores /tests). Prefer: vendor/ark/core → arkcore_booking_clean
npm ci --prefix packages/ark-shop && npm run build --prefix packages/ark-shop
# publish-build writes public/build-saas (e.g. commercial-ClUS8Uyd.js)
php artisan migrate       # central + tenant migrations in isolated local only
```

### Forbidden accommodations (cleared on clean tips)

| Anti-pattern | Status on clean tips |
| --- | --- |
| Vendor symlinks into unrelated worktrees | Avoided; Core symlink only to **this** clean Core checkout for tests |
| Manually patched vendor files | None |
| Copied production Vite output | Replaced by `npm ci` + `npm run build` |
| Isolated Core class overlays | None |
| Uncommitted package changes | Committed on clean branches |
| Missing required migrations | Investigate/apply in local only; do not suppress |
| Unrelated demo-comms overlays | Not used for acceptance |

### Autoload / scopeCss verification

- `composer dump-autoload` resolves `App\` from pinned Core.  
- `PageDesignRenderer::scopeCss(string $css, string $prefix = '.arksites-design', bool $allowFixed = false)` present at sites-cms `868ebb86`.  

### Local synthetic tenant

- `http://lnpbaseline.ark-demo-local.test/` and `/book`  
- Catalog: merged **Electrical, starting & charging** (archived separate Starting & charging) — **synthetic only**, not production  
- Communications: simulated / record mode only  

---

## Test results (clean environment)

| Suite | Result | Notes |
| --- | --- | --- |
| Core `PortalBookingIdentityAdoptionTest` | **8/8 PASS** (70 assertions) | Strict adopted-proof lifecycle unchanged |
| SaaS `BookAppointmentProductTest` | **16/16 PASS** (381 assertions) | After harness + presentation assertion alignment |
| SaaS `HostedShopMailClientReadinessTest` | PASS (with product filter run) | Kill switch / silence readiness |

### Failure classification (resolved)

| Symptom | Class | Root cause | Fix |
| --- | --- | --- | --- |
| EMAIL_SEND 422 / “cannot send a code that way” | Fixture / package cutover | After Core #290, `emailReady()` needs `ShopMailClient::isConfigured()`; old `connectBookingEmail()` only mocked Platform gate | Cherry-pick Phase 1A harness (`9387927f`+) |
| `directory_endpoints` missing | Environment / schema drift | Prior demo-comms overlay incomplete migrate | Clean pin + migrate path; absent on clean run |
| assertSee `Request received` | Genuine presentation change | Receipt title is `We've received your request` | Update asserts (not weakened security) |
| Aside `Shop details` / navy dd color | Genuine presentation change | Accepted Sites chrome “Your visit” aside + charcoal tokens | Update asserts |
| `minmax(0, var(--akb-card-max))` | Genuine layout change | Workspace max tokens | Assert `--akb-workspace-max` / `--akb-card-max` |
| Core `.env` file_get_contents warnings | Environment | Isolated test root lacked empty `.env` | `TestEnvironment` creates placeholder |

Broader booking / portal / inquiry / communication / recognition / scheduling / tenant-isolation suites: **re-run still required before READY FOR DEPLOYMENT** (not marked complete here).

### Portal security matrix (#144 / #343 / #456)

Core unit/feature matrix for adoption: **8/8 on clean Core tip**. Integrated SaaS verification against clean candidate revisions remains mandatory before release; prior 8/8 does not substitute for SaaS #456 end-to-end on the pinned tip.

Mandatory cases (must stay green; do not loosen):

- Active verified portal identity  
- No redundant OTP  
- Logout invalidates adopted authorization  
- Session expiration  
- Contact change  
- Staff impersonation  
- Cross-tenant rejection  
- Sensitive-data retrieval authorization  
- Atomic proof issuance and consumption  
- Concurrent requests  
- Ordinary guest verification unaffected  
- External embed OTP unaffected  

---

## Builder IA (implemented on clean SaaS tip)

Administrative groups (Tabler UI; **not** the illustrative navy sidebar):

1. **Services** — default landing; enablement; preview; requests + Booking Settings shortcuts; order up/down; visibility badges; empty-catalog warnings  
2. **Booking form** — intake mode, fields, Something else, recommendations, conditional questions  
3. **Appearance** — inherit / usual / custom; advanced colours/background behind disclosure; no navy hex sentinel copy  
4. **Customer messages** — identity vs appointment confirmation distinguished; receipts; advanced labels behind disclosure  
5. **Scheduling** — link-only to Core Booking Settings + requests inbox (no duplicated policies)  
6. **Templates** — preview / confirm / no silent replace (unchanged behaviour)  
7. **Website** — hosted link copy; embed/domains progressive disclosure  

Service edit: basics first; advanced stages / labor / approval under disclosure. Existing identifiers preserved.

### Preview behaviour

- Full-page preview uses live `/book` renderer (same production booking surface).  
- Unsaved draft preview: **not** implemented as a fake renderer; documented as deferred — save to inspect live page; preview must not create customers/appointments/comms.  

---

## Targeted customer polish

| Item | Status |
| --- | --- |
| Desktop progress-indicator padding | Adjusted in `booking.css` |
| Mobile Call/Text bar clearance | Extra footer / frame padding when `.public-mobile-contact-bar--visible` |
| Keyboard / focus-visible cards | Existing `:focus-visible` / `:checked` card styles retained |
| Selected-card states | `.akb-card:has(input:checked)` retained |
| Request vs instant terminology | Receipt + aside copy preserved (`We've received your request`, `Request — not confirmed yet`, `Confirmed appointment`) |
| LNP Electrical + Starting merge | Applied on **lnpbaseline only** |

---

## Completed / incomplete / deferred

### Completed

- Clean Core + SaaS worktrees with real Composer installs  
- sites-cms `scopeCss` compatibility via committed pin `868ebb86` (no package PR)  
- Core #144 suite green on clean tip  
- SaaS `BookAppointmentProductTest` green after harness + assertion alignment  
- Builder IA reorganization on existing engine  
- Local Electrical/Starting merge on synthetic tenant  
- Core Vite + ark-shop Vite builds from `npm ci`  

### Incomplete (block READY FOR DEPLOYMENT)

- Push clean branches / refresh PR heads for independent review  
- Full journey screenshot matrix on clean runtime (desktop/mobile light/dark, every stage, Builder before/after)  
- Measured contrast report refresh on clean assets  
- Complete broader Core/SaaS suite matrix re-run  
- Integrated SaaS portal adoption matrix on pinned tip  
- Confirm Herd `lnpbaseline` serves clean candidate assets end-to-end after pin bump  

### Deferred

- Unsaved-change contextual preview architecture  
- Production catalog publication (owner decision)  
- Any sites-cms package PR (unnecessary at current pin)  
- Production deploy / PR merges  

---

## Stop conditions honored

- No production deployment  
- No PR merges without explicit authorization  
- No live website changes  
- No production service catalog changes  
- No replacement scheduling engine  
- No portal redesign  
- No ARK Sites editor development  
- No mobile dispatch expansion  
- No paid hosted GitHub Actions  

---

## Release state

**Release: BLOCKED BEFORE CUTOVER** — candidate branches and local suite greens exist; production readiness and full evidence matrix remain open.
