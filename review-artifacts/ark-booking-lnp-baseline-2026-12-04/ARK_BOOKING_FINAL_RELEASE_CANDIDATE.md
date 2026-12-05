# ARK Booking — Final Release Candidate

**Gate date:** 2026-12-05 (defect remediation + verification completion)  
**Evidence directory:** `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
**Verification subdirectory:** `verification-2026-12-04/`  
**Evidence branch:** `evidence/book-apt-phase-1c-2026-12-04`  
**Prior evidence tip (recoverable):** `1c0163a5` / earlier gate `0a687a5f`  
**Production deploy:** not performed  
**PR merges:** not performed  

---

## Verdict

**READY FOR MERGE REVIEW**

Authorized defects remediated. Mandatory hosted #144 security matrix green. Builder icon and View booking page terminology corrected. OnlineBooking suite-order failure root-caused and fixed. Broader booking regression families re-run on exact compatible tips. Do **not** treat as READY FOR DEPLOYMENT.

---

## Exact revisions (preserve)

| Artifact | Branch / pin | Head SHA | Role |
| --- | --- | --- | --- |
| Core PR #343 | `feat/book-apt-portal-144` (+ `-clean` mirror) | `2603f4096b564f9df9caf69b3787b3ab296d058e` | Portal #144 + OnlineBooking assertion fix |
| SaaS PR #456 | `feat/book-apt-phase-1c` (+ `-clean` mirror) | `9d784adcf738763c406fd5098ecaa10d4987fc18` | Phase 1C + Builder fixes + hosted #144 + Core pin |
| SaaS #455 harness | `fix/book-apt-phase-1a-harness` | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` | Independently reviewable; already in #456 |
| sites-cms | package pin | `868ebb8633a899462b27d78734eaf440a1166820` | Unchanged |

### Recoverable prior candidate tips (this assignment brief)

| Artifact | SHA |
| --- | --- |
| Core (pre-remediation) | `0168489091f713ae7ba21cc8c6aac48194e93171` |
| SaaS (pre-remediation) | `9f0ffa61cbad9b4f6100b9592d4c771ed124307c` |
| SaaS #455 | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` |
| sites-cms | `868ebb8633a899462b27d78734eaf440a1166820` |

### PR synchronization (this gate)

| PR | Head SHA after sync | Matches tip? | Notes |
| --- | --- | --- | --- |
| Core #343 | `2603f409…` | Yes | Fast-forward; review history preserved |
| SaaS #456 | `9d784adc…` | Yes | Fast-forward; review history preserved |
| SaaS #455 | `f0dafa8e…` | Intentional | Stays at harness tip; contained in #456 |

No force-push. No merges.

### Dependency-safe merge sequence (when authorized; do not merge now)

1. **Core #343** → Core main (`2603f409`).
2. **Synchronize SaaS pin** to the actual merged Core revision (already `2603f409` on #456).
3. **SaaS #456** (contains verified harness corrections + #455-equivalent changes).
4. **Close #455** as superseded-by-inclusion after verifying equivalent changes landed.

Do not independently merge duplicate harness changes from #455 and #456.

### Core pin / runtime note

Hosted SaaS Composer zip for `ark/core` omits `/tests`. Local PHPUnit requires `vendor/ark/core` → exact Core checkout `2603f409`. Documented under runtime; not a production deploy step.

---

## Clean runtime verification (Herd)

**Serving worktree:** `herd` site `ark-demo-local` → `/Users/edwardsoares/Herd/ark-wt/arkstancl_booking_clean`  
**Tenant:** `lnpbaseline.ark-demo-local.test`  
**Proof file:** `verification-2026-12-04/runtime/pins.txt`

| Check | Result |
| --- | --- |
| SaaS HEAD | `9d784adc…` |
| Core via `vendor/ark/core` symlink | `2603f409…` |
| sites-cms lock reference | `868ebb86…` |
| `/` and `/book` HTTP | 200 / 200 |
| Candidate frontend assets | SaaS `public/build-saas`; Core Vite build in Core worktree |
| Manually patched vendor | None |
| Production asset copies | None |
| Unrelated demo-comms overlays | None |
| Website archive | Authoritative LugsNPlugs archive preserved (immutable) |

---

## Defect remediation

### 1. Unsupported Builder icon (`Unknown Tabler icon [inbox]`)

**Cause:** Appointment Requests shortcut used `inbox`; View control used `eye`. Neither exists in Core `x-tabler.icon` map.

**Fix (SaaS-local):** `list` for Appointment requests; `external-link` for View booking page. No Core icon inventory expansion.

**Coverage:** `BookAppointmentProductTest` asserts all Builder tabs + navigation render without unsupported icon exceptions; asserts `View booking page` and absence of `Preview booking page`.

**Result:** BookAppointmentProductTest **17/17** (prior required 16/16 + new icon/render regression). Builder filter re-run **2/2, 70 assertions**.

### 2. OnlineBookingTest order-dependent failure (26/27)

**Failing scenario:** “Staff see the request on the schedule” — suite-ordered failure; isolated probe passed.

**Root cause:** After answering a request, the test used `assertDontSee('Appointment requests')`. The schedule **day-availability control still labels** that control “Appointment requests”, so the string remains visible even when the request panel/row is gone. Suite order only made the false-negative easier to hit after request-answer transitions.

**Fix:** Keep seeing the availability label; assert absence of request-panel markers (`data-schedule-booking-requests`, `data-booking-request-row="{id}"`) instead of blanketing the label string. Equivalent behavioral coverage preserved (panel/row gone after answer).

**Result:** OnlineBookingTest **27/27, 205 assertions**. Booking directory + portal adoption matrix **38/38, 306 assertions**. BookingRecognitionTest **3/3, 31 assertions**.

### 3. Hosted SaaS portal adoption (#144)

**Completed and committed:** `tests/Feature/PortalBookingIdentityAdoptionHostedTest.php` on SaaS #456.

Covers: active verified portal session; SMS/email identity reuse; no redundant OTP; customer recognition; authorized saved vehicles; logout/expiry token reject; verified contact changes; staff impersonation exclusion; cross-tenant rejection; sensitive-data authz; bounded proof; concurrent adoption; atomic single-use consumption; concurrent booking submission; absolute adoption expiry; guest OTP unaffected; embed OTP unaffected; private/no-store identity-bearing responses.

**Result:** **2/2 tests, 55 assertions**, exit 0 (included in post-fix and broad SaaS batches).

### 4. Builder preview terminology

Renamed visible live-page actions:

- Header / Appearance: `Preview booking page` → **View booking page**
- Status banner short control: `Preview` → **View booking page**
- Supporting copy: “Opens the customer-facing booking page…”

Preserves the actual public booking URL (`target=_blank`). Template catalog “Preview” controls (in-builder template diff before apply) remain Preview — those are not the live public page.

**Deferred:** true non-mutating interactive draft preview / preview engine / publishing workflow.

### 5. ShopBooking heading assertion

Aligned `ShopBookingTest` with request-mode public heading `Request an appointment` (legacy default `Book Service Appointment` is rewritten by the page).

---

## Regression results (this gate — exact tips)

| Suite | Command | Tests | Assertions | Exit |
| --- | --- | --- | --- | --- |
| Core OnlineBookingTest | `./vendor/bin/pest tests/Feature/Booking/OnlineBookingTest.php` @ `2603f409` | 27 | 205 | 0 |
| Core Booking + PortalAdoption | `pest tests/Feature/Booking` + PortalBookingIdentityAdoptionTest | 38 | 306 | 0 |
| Core BookingRecognitionTest | pest | 3 | 31 | 0 |
| Core PortalBookingIdentityAdoptionTest | pest (prior gate + retained) | 8 | 70 | 0 |
| SaaS BookAppointment + ShopBooking + Hosted144 | phpunit | 21 | 514 | 0 |
| SaaS HostedShopMail + TenantIsolation + SitesJourney | phpunit | 16 | 180 | 0 |
| SaaS broad batch (above families combined) | phpunit | 37 | 694 | 0 |
| SaaS Builder icon/View filter | phpunit `--filter` | 2 | 70 | 0 |

JUnit: `verification-2026-12-04/junit/`.

**Note:** A discretionary Core `tests/Feature/Leads` sweep hit pre-existing gaps (`LeadThanksProjection` class absent; SMS confirmation paths). General website inquiries for booking are covered by SaaS `ShopBookingTest`. Those Leads failures are outside this authorized booking remediation and were not introduced by the tip advances above.

---

## Integrated Core #144 (hosted) status

**Status:** Complete and green on SaaS tip `9d784adc` with Core `2603f409`.

Core-only 8/8 remains necessary but not sufficient; hosted matrix is the security release gate and is now passing.

---

## Booking Builder acceptance

Captured on `lnpbaseline` against candidate tips:

| Screen | Evidence |
| --- | --- |
| Services + View booking page / Appointment requests | `verification-2026-12-04/admin/builder-services-view-booking-page.png` |
| Booking form | `…/admin/builder-form-tab.png` |
| Appearance + live-page hint | `…/admin/builder-appearance-view-booking-page.png` |
| Templates (renders; no icon exception) | `…/admin/builder-templates-tab.png` |
| Prior IA tabs / settings | retained under `admin/` |

Exercised: services list/reorder affordances, add-service form, conditional questions on Booking form, inherited branding, templates preview controls, Appointment Requests + Booking Settings shortcuts, **View booking page**. Pre-existing LugsNPlugs catalog survived IA changes.

---

## Customer-facing acceptance

Primary visual reference: `http://lnpbaseline.ark-demo-local.test/` and `/book`.

| Capture | Path |
| --- | --- |
| Services light desktop (this gate) | `verification-2026-12-04/journey/journey-book-services-light-desktop.png` |
| Services dark desktop (this gate) | `verification-2026-12-04/journey/journey-book-services-dark-desktop.png` |
| Prior full journey / mobile / receipts | `journey-steps/`, `journey/`, `local/`, `standalone/`, `polish/` |

Contrast: `contrast/CONTRAST_SUMMARY.md` + `CONTRAST_RESULTS.json` (AA pass across sampled stages; candidate assets unchanged for visual polish). Mobile fixed contact-bar clearance and selected-card states retained from prior measured captures; no visual redesign reopened.

---

## View booking page behavior (accurate)

Opens the **live customer-facing** `/book` page in a new tab. Not an isolated preview. Submissions on acceptance tenants use synthetic shops and simulated communication channels only.

---

## Deferred enhancements

- True non-mutating interactive draft preview / preview engine  
- Additional publishing workflow  
- Close #455 after #456 merge verification (process only)  
- Any remaining Core Leads projection/SMS suite gaps outside booking product scope  

---

## Unresolved release blockers

**None for merge review.**

No production deployment authorized. No PR merges authorized by this assignment.

---

## Disposition

**READY FOR MERGE REVIEW**
