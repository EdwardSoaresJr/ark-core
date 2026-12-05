# ARK Booking — Final Release Candidate

**Gate date:** 2026-12-05 (final appearance correction + merge preparation)  
**Evidence directory:** `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
**Verification subdirectory:** `verification-2026-12-05/`  
**Evidence branch:** `evidence/book-apt-phase-1c-2026-12-04` @ `10aa8241506176b5194845413362da03fa3a0978`  
**Prior green engineering checkpoint:** Core `2603f409` / SaaS `9d784adc` / #455 `f0dafa8e` (equiv. `21a62089`) / sites `868ebb86` / evidence `20b3677e` → `6dd22513`  
**Production deploy:** not performed  
**PR merges:** not performed  
**Live CMS mutation:** not performed  
**Service catalog publication:** not performed  

---

## Verdict

**AWAITING OWNER VISUAL ACCEPTANCE** (neutral backdrop + untinted selected surfaces corrected; merge still withheld)

Localized dark/light Service-details appearance defects are corrected with measured ≥4.5:1 contrast. Accepted customer experience is preserved. Superseding PRs are verified. No merges, no production deploy, no live CMS mutation in this assignment.

---

## Exact final PR heads

### Preserved green engineering checkpoint (do not lose)

| Artifact | Head SHA |
| --- | --- |
| Core #343 tip | `2603f4096b564f9df9caf69b3787b3ab296d058e` |
| SaaS #456 tip | `9d784adcf738763c406fd5098ecaa10d4987fc18` |
| SaaS #455 harness | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` (content equiv. on #460 as `21a62089`, identical patch-id) |
| sites-cms | `868ebb8633a899462b27d78734eaf440a1166820` |
| Evidence (Leads baseline note) | `6dd22513d003383b09fe940e82b7b119f9732e8e` |

### Final release-candidate heads

| Artifact | Branch | Head SHA | PR |
| --- | --- | --- | --- |
| Core | `feat/book-apt-owner-ux-2026-12-05` | `697ee12cf8b68264f6433f9971e9e767df99b52c` | [#344](https://github.com/EdwardSoaresJr/ark-core/pull/344) |
| SaaS | `feat/book-apt-owner-ux-2026-12-05` | `690b62bb8c49561a0f4567ab2b173f029b4ba121` | [#460](https://github.com/EdwardSoaresJr/ark-stancl/pull/460) |

No force-push of checkpoint tips. No merges. No production deploy.

---

## Appearance correction (this gate)

### Defects corrected

Selected-service summary chips previously rendered as light sheets with near-white ink in dark appearance; “Your visit”, remove controls, and placeholders retained slate/muted values that failed effective contrast.

### Authority used

- CustomerTheme `variables()['light'|'dark']` for surfaces, text, and muted text (not speculative `*-dark` keys on `all`).
- Core `ThemeColor::untilContrast` raises booking `--akb-link` / `--public-link` until ≥4.5:1 on card **and** soft sheets (page-tuned public-link alone was insufficient on `#f7f7f7` / `#202222`).
- No LugsNPlugs-specific hardcoding in generic booking CSS.

### Measured contrast (Service details)

Full tables: `verification-2026-12-05/metrics/DETAILS_CONTRAST_SUMMARY.md`.

All listed controls pass ≥4.5:1 in light and dark, including: basket chips + remove, Your visit label, service headings, question/optional labels, placeholders, Add a service, Remove service, selected/unselected options, progress, Back, Next.

### Screenshots

Captured from restored LugsNPlugs replica `lnpbaseline.ark-demo-local.test` (not the generic demo site):

| Surface | Path |
| --- | --- |
| Dark pop-up multi-service details | `verification-2026-12-05/popup/desktop-dark-details-multi.png` |
| Dark pop-up scrolled (nav visible) | `verification-2026-12-05/popup/desktop-dark-details-multi-scrolled-nav.png` |
| Light pop-up multi-service details | `verification-2026-12-05/popup/desktop-light-details-multi.png` |
| Mobile dark/light pop-up details | `popup/mobile-*-details-multi.png` |
| Full-page dark/light details | `fullpage/desktop-*-details-multi.png` |

Prior owner-UX evidence (services, contact, metrics) retained alongside these updates.

---

## Accepted customer experience (preserved)

- Actual website branding and Sites chrome  
- Shared full-page and pop-up presentation  
- Figtree typography inheritance  
- Parent website appearance propagation (`appearance=` + `html.dark`)  
- Separate Services and Service details stages  
- Existing conditional questions; merged Electrical, starting & charging category  
- Modal sizing/scrolling; Booking Builder IA; ARK Booking naming  
- Booking semantics / scheduling authority unchanged  

---

## Superseding PR ancestry verification

| Claim | Result |
| --- | --- |
| Core #344 contains intended Core #343 changes | **Yes** — `2603f409` is ancestor of `697ee12c` |
| SaaS #460 contains intended SaaS #456 changes | **Yes** — `9d784adc` is ancestor of `7fabd494` |
| SaaS #460 contains verified #455 stabilization | **Yes by content** — `HostedShopMailClientReadinessTest` tip `f0dafa8e` has identical patch-id to `21a62089` on #460 (literal SHA not an ancestor because of cherry-pick lineage) |
| Unrelated implementation changes in appearance commit | **No** — `7fabd494` touches only `booking.css` + `assets.blade.php` |
| Unexpected new booking-only migrations in appearance commit | **None** |
| Branch vs `main` still carries earlier Core/SaaS migrations from the long booking line | Directory/workspace, RO contact overrides, customer identity type, Google listing fields — pre-existing on the candidate line; plan for normal migrate during deploy, not introduced by this appearance fix |

---

## Merge readiness and dependency order

**Do not merge until explicitly authorized.**

1. **Merge Core #344** (`697ee12c`) into Core `main`.  
2. **Synchronize SaaS** Composer Core pin to the **actual merged Core revision** (may differ from `697ee12c` if main advances).  
3. **Re-run required integration tests** against that pin (BookAppointmentProductTest, hosted #144 HTTP suite, Core booking matrix as affected).  
4. **Merge SaaS #460** (`7fabd494` or successor pin commit).  
5. **Close superseded #343, #456, and #455** only after verifying their intended changes are on `main`.  
6. **Production CMS CTA** — separate authorized native CMS operation per `PRODUCTION_CMS_CTA_MANIFEST.md` **after** application deployment authorization (not part of merge).

---

## Production deployment and rollback plan

### Deploy (only when separately authorized)

1. Deploy merged Core to production hosts via Landlord shop-release (`cursor-release` key) — not hand-started containers.  
2. Deploy merged SaaS with synchronized Core pin.  
3. Run required migrations already present on the candidate line.  
4. Health-check `lugsnplugs.arksms.com` booking `/book`, embed launcher, and staff Builder.  
5. Apply CMS CTA manifest as a reversible Sites publish (backup published_html first).

### Rollback

1. Revert SaaS release to prior shop-release artifact; revert Core pin/release if needed.  
2. Restore prior Sites layout/page_designs published HTML from backup/revision.  
3. Do not use freeze/unfreeze or maintenance.php unless separately authorized.

---

## Production CMS wording manifest

Preserved at `verification-2026-12-05/PRODUCTION_CMS_CTA_MANIFEST.md`.

- Request-mode CTA: **Request Appointment**  
- Instant-mode: **Book Appointment**  
- Natural-language headings may retain “Request an appointment.”  
- Covers header, footer, mobile sticky, homepage/service/warranty/financing page buttons, pop-up trigger, Core fallback nav, embed default.  
- **Not applied to live CMS in this assignment.**

---

## Regression results (final revisions)

| Suite | Tip | Result |
| --- | --- | --- |
| Hosted #144 + HttpSecurity | SaaS `7fabd494` | OK 11 tests / 227 assertions |
| BookAppointmentProductTest | SaaS `7fabd494` | OK 17 tests / 423 assertions |
| HostedShopMail + ShopBooking | SaaS `7fabd494` | OK 8 tests / 69 assertions |
| Core Booking + Portal adoption + BookingSurfaceBridge | Core `697ee12c` | OK 43 tests / 312 assertions |

Assertions not weakened. Artifacts: `verification-2026-12-05/REGRESSION_*.txt`, `REGRESSION_SUMMARY.md`.

---

## Outstanding limitations and deferred enhancements

- Production Sites/CMS CTA rewrites require a separate authorized CMS change.  
- True isolated Builder draft preview remains deferred.  
- Discretionary Core Leads suite gaps remain baseline defects outside booking product scope (see `CORE_LEADS_BASELINE_COMPARISON.md`; evidence `6dd22513`).  
- Staff portal-session **HTTP route** on SaaS returned 404 for RO binding in this harness; staff takeover is proven via `SubmitPublicBooking` under `STAFF_ACTOR` (same authorization gate). Customer contact-change remains full HTTP. Do not claim a successful staff portal-session HTTP round-trip.

---

## Clean runtime

**Serving:** Herd `ark-demo-local` → `arkstancl_booking_clean`  
**Tenant:** `lnpbaseline.ark-demo-local.test`  
**Archive:** `lnp-baseline-revision-website-final-acceptance-20261204T202058Z`  

---


## Neutral surfaces correction (post-contrast)

Owner rejected remaining blue surfaces after contrast gate. Fixed in SaaS `690b62bb`:

- Parent `dialog.ark-book-modal::backdrop` → `rgba(0,0,0,0.65)` + blur(4px) (was slate `rgb(15 23 42 / .58)`).
- Selected service/day/recommendation/question surfaces share the same `--public-surface-shop` as unselected; brand on border, checkbox accent, primary button only.
- Evidence: `verification-2026-12-05/metrics/NEUTRAL_SURFACES_SUMMARY.md` + `popup/*-backdrop.png`.

Final merge authorization remains withheld pending owner visual review.

## Disposition

**AWAITING OWNER VISUAL ACCEPTANCE** (neutral backdrop + untinted selected surfaces corrected; merge still withheld)
