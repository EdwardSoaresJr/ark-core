# ARK Booking — Final Release Candidate

**Gate date:** 2026-12-05 (final verification pass)  
**Evidence directory:** `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
**Verification subdirectory:** `verification-2026-12-04/`  
**Evidence branch:** `evidence/book-apt-phase-1c-2026-12-04`  
**Authoritative evidence commit named in brief:** `0a687a5ffda324b552b656784113cda1b977d870` (prior; this file supersedes its gate status)  
**Production deploy:** not performed  
**PR merges:** not performed  

---

## Verdict

**BLOCKED — SPECIFIC REMAINING DEFECTS**

PRs are synchronized to the clean candidate tips. The local Herd runtime serves those tips. Portal adoption Core suite remains green (8/8). This gate is **not** READY FOR MERGE REVIEW because product regressions and incomplete mandatory coverage remain on the clean tips.

Do **not** treat as READY FOR DEPLOYMENT.

---

## Exact revisions (preserve)

| Artifact | Branch / pin | Head SHA | Role |
| --- | --- | --- | --- |
| Core clean tip | `feat/book-apt-portal-144-clean` / PR #343 head | `0168489091f713ae7ba21cc8c6aac48194e93171` | Portal #144 + test boot |
| SaaS clean tip | `feat/book-apt-phase-1c-clean` / PR #456 head | `9f0ffa61cbad9b4f6100b9592d4c771ed124307c` | Phase 1C + Builder IA + Core pin |
| SaaS #455 harness | `fix/book-apt-phase-1a-harness` | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` | Cherry-picked into #456 clean tip; keep reviewable |
| sites-cms | package pin | `868ebb8633a899462b27d78734eaf440a1166820` | No package PR required |

### PR synchronization (this gate)

| PR | Head SHA after sync | Matches clean tip? | Notes |
| --- | --- | --- | --- |
| Core #343 | `0168489091f713ae7ba21cc8c6aac48194e93171` | Yes | Fast-forward; review history preserved |
| SaaS #456 | `9f0ffa61cbad9b4f6100b9592d4c771ed124307c` | Yes | Fast-forward; review history preserved |
| SaaS #455 | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` | Intentional | Stays at harness tip; already contained in #456 |

No force-push. No replacement PRs required.

### Dependency-safe merge order (when authorized; do not merge now)

1. **Core #343** → Core main (`01684890`).
2. **SaaS pin advance** to Core tip `01684890` (already present on #456 clean tip).
3. **Prefer SaaS #456 only** for product merge (contains #455 cherry-picks). Close #455 as superseded-by-inclusion after #456 lands, **or**
4. Alternate: merge #455 first, then rebase #456 dropping duplicate cherry-picks before merge — required to avoid double-applying harness commits.

Do not merge both #455 and #456 without deduplicating.

### Core pin synchronization requirement

Hosted SaaS Composer zip for `ark/core` omits `/tests`. Local PHPUnit requires `vendor/ark/core` → exact Core checkout `01684890` (ParallelTestingConfiguration). Zip extract alone breaks autoload classmap. Documented under runtime; not a production deploy step.

---

## Clean runtime verification (Herd)

**Serving worktree:** `herd` site `ark-demo-local` → `/Users/edwardsoares/Herd/ark-wt/arkstancl_booking_clean`  
**Tenant:** `lnpbaseline.ark-demo-local.test`  
**Proof file:** `verification-2026-12-04/runtime/pins.txt`

| Check | Result |
| --- | --- |
| SaaS HEAD | `9f0ffa61…` |
| Core via `vendor/ark/core` symlink | `01684890…` (intentional test-support checkout linkage) |
| sites-cms lock reference | `868ebb86…` |
| `/` and `/book` HTTP | 200 / 200 after `InstallationState::markInstalled` for tenant |
| Composer autoload | OK with Core checkout linkage; zip-only extract fails classmap on ParallelTestingConfiguration |
| Candidate frontend assets | SaaS `public/build-saas`; Core Vite build in Core worktree |
| Manually patched vendor | None observed after restoring Core symlink |
| Production asset copies | None |
| Unrelated demo-comms overlays | None intended |
| Website archive | Authoritative LugsNPlugs archive preserved (immutable) |

**Local-only note:** Synthetic Electrical/starting & charging catalog remains review configuration; production catalog untouched.

---

## Regression results (this gate — verified now)

Distinguish from prior “already green” claims: values below were re-run on the clean tips during this gate.

### Preserved green

| Suite | Command | Tests | Assertions | Exit | Notes |
| --- | --- | --- | --- | --- | --- |
| Core `PortalBookingIdentityAdoptionTest` | `./vendor/bin/pest tests/Feature/Operations/Booking/PortalBookingIdentityAdoptionTest.php` @ Core `01684890` | 8 | 70 | 0 | Reconfirmed |

### Failures / incomplete (blocking)

| Suite | Command | Tests | Assertions | Failures | Exit | Defect |
| --- | --- | --- | --- | --- | --- | --- |
| SaaS `BookAppointmentProductTest` | `./vendor/bin/phpunit tests/Feature/BookAppointmentProductTest.php` @ SaaS `9f0ffa61` + Core link | 16 | 363 | **1** | 1 | `Unknown Tabler icon [inbox]` on Builder templates tab (`packages/ark-shop/.../booking/builder/index.blade.php` uses `name="inbox"`; Core `x-tabler.icon` has no `inbox`) |
| Core `OnlineBookingTest` | `./vendor/bin/pest tests/Feature/Booking/OnlineBookingTest.php` | 27 | 202 | **1** | 1 | `staff see the request on the schedule…` — `assertSee('Appointment requests')` fails when suite-ordered after prior cases; **isolated probe of same flow passes** (string present). Treat as unresolved order-dependent / assertion defect — do not suppress |
| Core matrix batch (booking/leads/requests) | pest JUnit multi-file | 60 | 420 | **1** | 1 | Same OnlineBooking case |
| Integrated SaaS portal #144 matrix | `PortalBookingIdentityAdoptionHostedTest` (drafted, uncommitted) | — | — | — | **not completed** | Hosted cases mandatory; Core-only 8/8 is not a substitute |

JUnit artifacts: `verification-2026-12-04/junit/`.

### Not completed this gate (coverage gap — blocking for READY)

Portal auth breadth, customer recognition, instant confirmation/fallback, tenant isolation, mobile service address, Check-In name transfer, branding compatibility, catalog templates, external embed, HostedShopMailClient readiness re-run, contrast refresh on candidate assets, Builder workflow screenshots for all IA groups, preview safety instrumentation beyond static analysis.

---

## Integrated Core #144 (hosted) status

**Required:** SaaS portal adoption matrix (active session, no redundant OTP, post-logout token reject, expiry, contact changes, staff impersonation, cross-tenant reject, sensitive data authz, bounded proof, atomic single-use, concurrency, guest OTP unaffected, embed OTP unaffected).

**Status:** Incomplete. Draft test file exists only as local untracked SaaS file `tests/Feature/PortalBookingIdentityAdoptionHostedTest.php` and was **not** proven green. Core-only suite green ≠ integrated verification.

---

## Booking Builder acceptance

### Preview behavior (accurate description)

Builder primary preview control is:

```blade
<a href="{{ $bookingUrl }}" target="_blank" rel="noopener" class="btn btn-primary">
  <x-tabler.icon name="eye" /> Preview booking page
</a>
```

This opens the **live public booking page** in a new tab. It is **not** an isolated interactive unsaved-draft preview. No new draft-preview architecture was implemented (per scope freeze).

### Blocking Builder defect

Appointment Requests shortcut uses `<x-tabler.icon name="inbox" />`. Core Tabler icon map lacks `inbox` → templates/builder GET can 500 (`BookAppointmentProductTest::test_templates_fill_the_builder_after_a_preview_and_change_rules_only_when_asked`).

**Fix direction (out of this verification-only pass):** add `inbox` path to Core `resources/views/components/tabler/icon.blade.php`, **or** switch SaaS Builder to an existing icon (`mail` / `message`), then re-pin and re-verify. Either change advances the clean tip SHA.

### Workflows / screenshots

Actual implemented Builder group screenshots and full workflow proof (add/edit/reorder service, visibility, conditional options, branding, template confirm, settings shortcuts, tenant setting survival) are **incomplete** for this gate beyond prior IA notes. Do not cite prior mockups as current evidence.

---

## Visual evidence (this gate)

Captured on clean runtime (partial):

| Asset | Path |
| --- | --- |
| Homepage → booking overlay | `verification-2026-12-04/journey/journey-01-home-booking-overlay.png` |
| Services step | `verification-2026-12-04/journey/journey-02-book-services.png` |
| Contact / demo OTP | `verification-2026-12-04/journey/journey-03-contact-step.png` |
| Scheduling preference | `verification-2026-12-04/journey/journey-04-scheduling-preference.png` |

Prior directories under `journey-steps/`, `admin/`, `contrast/` remain historical; refresh incomplete for light/dark × desktop/mobile, instant confirmation, embed, standalone, empty catalog, Call/Text bar clearance, keyboard nav.

---

## Production configuration preservation

- Live LugsNPlugs service catalog: **not modified**  
- Marketing website: **not modified**  
- No deploy, freeze, DNS, or maintenance operations  

---

## Remaining deferred / blocking items

1. **Fix Tabler `inbox` icon mismatch** (SaaS Builder ↔ Core icon map) and re-run `BookAppointmentProductTest` to 16/16.  
2. **Resolve OnlineBooking schedule `assertSee('Appointment requests')` order-dependent failure** (26/27 → 27/27) without weakening assertions.  
3. **Complete integrated SaaS #144 portal adoption matrix** and record green JUnit.  
4. Finish remaining Core/SaaS regression families listed above with exact tip SHAs.  
5. Complete Builder acceptance screenshots + preview-safety proof (live-link preview already identified).  
6. Complete customer journey visual matrix + contrast on candidate-built assets.  
7. Independent code review after defects clear → only then READY FOR MERGE REVIEW.

---

## Proposed deployment / rollback (after merge authorization — not now)

1. Merge per dependency-safe order above.  
2. Hosted shop release via Landlord `host/shop-release/shop-release.sh` with `cursor-release` key only when an explicit deploy message names artifact + `lugsnplugs.arksms.com`.  
3. Rollback: redeploy previous known-good shop artifact via the same Landlord path; do not hand-start containers or use shared root key.

---

## Disposition

**BLOCKED — SPECIFIC REMAINING DEFECTS**

Release: `BLOCKED BEFORE CUTOVER`
