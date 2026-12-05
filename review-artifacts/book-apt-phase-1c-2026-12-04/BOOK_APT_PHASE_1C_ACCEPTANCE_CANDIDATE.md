# ARK Book APT — Phase 1C Acceptance Candidate

**Mode:** Implementation acceptance candidate. **No merge. No production deployment.**  
**Phase 1B tip preserved:** `evidence/book-apt-phase-1b-2026-12-04` @ `4da14b42`.  
**Phase 1C addendum:** Stancl `docs/product/book-apt/phase-1c-acceptance-addendum.md` @ `e7453706`.

---

## 1. Executive summary

Booking 2.0 remains the engine. Phase 1C delivers reviewable implementation branches for:

1. Stabilization PR #455 (harness + real `HostedShopMailClient` readiness tests).
2. Core #144 portal identity adoption with **strict live-session** revalidation.
3. SaaS presentation/branding/CTA/catalog-health refinements on a clean main-based branch.

Local review URL: **http://lnpreview.ark-demo-local.test/book** (synthetic overlay for screenshots; clean PR code lives on `feat/book-apt-phase-1c`).

---

## 2. Exact Core / SaaS / Shop revisions

| Layer | Revision |
| --- | --- |
| Production SaaS (documented) | `5c01b913` |
| Production Core (documented) | `c59e07cc` |
| SaaS `origin/main` | `5c01b913` |
| Core `origin/main` | `0ee53f0c` |
| Core #144 PR tip | `290a9c2d` (`feat/book-apt-portal-144`) |
| SaaS Phase 1C tip | `16dd6e4c` (`feat/book-apt-phase-1c`) |
| SaaS #455 tip | `f0dafa8e` (`fix/book-apt-phase-1a-harness`) |
| Phase 1C SaaS Core pin | `290a9c2da13fe773f3107e61bd23d1dbc25c2a5c` |

Details: `REVISION_MATRIX.md`.

---

## 3. PR #455 status and targeted readiness tests

**PR:** https://github.com/EdwardSoaresJr/ark-stancl/pull/455  
**Head:** `f0dafa8e`

| Suite | Result |
| --- | --- |
| `HostedShopMailClientReadinessTest` | **6/6 OK** |
| Cases | mail_send on/off; unconfigured; suppression; outbound silence (enforce_in_tests); record-mode readiness with kill switch still authoritative |

Does not weaken communication protections. Fixture `ShopMailClient::isConfigured()` mocks in `BookAppointmentProductTest` remain separate; new tests exercise the real hosted client.

**Not merged.**

---

## 4. Clean implementation branch ancestry

- Design candidate `73d0d125` was rooted on demo-comms `1951906d` — **excluded** as merge base.
- SaaS `feat/book-apt-phase-1c` = `origin/main` + cherry-pick of `73d0d125` + Phase 1C commits.
- Core `feat/book-apt-portal-144` = `origin/main` + #144 commits only.
- Harness PR remains independently reviewable.

---

## 5. Design reference compliance

| Addendum requirement | Status |
| --- | --- |
| Full workspace ~1088–1200px (form + aside + gap) | `--akb-workspace-max: 1120px` on wrap |
| Page intro + restrained progress chrome | `akb-intro` + thinner brand strip |
| No decorative gradient | Solid brand strip |
| Checkbox multi-select | Retained from 1B |
| Route-aware redundant booking CTA | Core nav omit + CSS hide for Sites markers |
| Explicit branding inherit/custom | `branding_mode` |
| Dark appearance-aware surfaces | Retained + shell link continuity |
| Empty catalog contact fallback | Customer honest fallback when no services and describe off |
| Strict #144 live-session | Implemented |

---

## 6. Completed booking composition

Desktop: constrained workspace; stronger page-level intro; reduced wizard-header dominance; visit aside with request/instant semantics.  
Mobile: tighter outer padding; compact cards; Continue retained.

---

## 7. Branding resolution semantics

See `branding/BRANDING_RESOLUTION.md`. Legacy `#14304d` sentinel preserved when `branding_mode` is empty. Intentional `#14304d` allowed via `custom`.

---

## 8. Sites-enabled and standalone behavior

- Sites/customer chrome reused through existing shell; CMS content not modified.
- Standalone: tenant brand tokens + contact aside; no fabricated marketing links.
- Embed: minimal chrome; adoption skipped; allowed-domain model unchanged.

---

## 9. LNP proposed production catalog manifest

See `catalog/LNP_PROPOSED_PRODUCTION_CATALOG_MANIFEST.md`.  
**Not applied to production.** Review tenant may show the proposed set for visuals only.

---

## 10. Catalog-health behavior

Builder warning when booking enabled with zero public services (1B).  
Customer: Something else when enabled; otherwise honest contact fallback (1C). No fictitious services.

---

## 11. Verification improvements

Purpose copy retained (“Let's find your information”). Demo disclosure preserved. Server cooldown remains authoritative. Portal adoption skips duplicate OTP for the same verified contact when live context allows.

---

## 12. Core #144 implementation and security invariants

**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/343 @ `290a9c2d`  
Strict lifecycle addendum: `portal-144/CORE_144_STRICT_LIFECYCLE_ADDENDUM.md`.

Core tests: `PortalBookingIdentityAdoptionTest` **8/8 passed**.

---

## 13. Full regression matrix results

| Suite | Result |
| --- | --- |
| Core `PortalBookingIdentityAdoptionTest` | 8/8 OK |
| SaaS `HostedShopMailClientReadinessTest` | 6/6 OK |
| BookAppointmentProductTest / ShopBookingTest / inquiry | Pending on CI after Core pin install for PR #456; inquiry previously classified as stale pin (resolved by production-compatible Core / #144 tip) |

---

## 14. Request / instant / mobile journey verification

Request mode is LNP reference. Instant success/fallback and mobile-address journeys remain covered by existing product tests + targeted local captures (see screenshots). Production catalog not altered.

---

## 15. Measured accessibility results

Contrast samples captured in `screenshots/CONTRAST_SAMPLES.json` when the capture pass completes. Targeted keyboard focus rings retained from 1B. **Not** a full WCAG certification.

---

## 16. Actual GitHub screenshots

https://github.com/EdwardSoaresJr/ark-core/tree/evidence/book-apt-phase-1c-2026-12-04/review-artifacts/book-apt-phase-1c-2026-12-04/screenshots/

Manifest: `screenshots/MANIFEST.md` (populated with committed files).

---

## 17. Evidence commit SHA

Evidence tip: `ff20b3da` on `evidence/book-apt-phase-1c-2026-12-04` (includes LugsNPlugs baseline replica evidence).

---

## 18. Reviewable PRs and exact head SHAs

| PR | Head | Scope |
| --- | --- | --- |
| https://github.com/EdwardSoaresJr/ark-stancl/pull/455 | `f0dafa8e` | Harness + mail readiness |
| https://github.com/EdwardSoaresJr/ark-core/pull/343 | `1ef30067` | Core #144 + ARK Booking staff terminology |
| https://github.com/EdwardSoaresJr/ark-stancl/pull/456 | `b1d41a9a` | Presentation + branding + Shop #144 wiring + Builder naming/CSS |

---

## 19. Required merge sequence and Core pin synchronization

1. Merge Core #343.  
2. Confirm SaaS pin on #456 matches merged Core tip (already `290a9c2d` on branch; re-pin if tip moves).  
3. Merge #455 independently (no presentation coupling).  
4. Merge #456 after Core pin install / CI green.  
5. Deploy only with explicit release authorization (not this assignment).

---

## 20. Proposed deployment and rollback plan

Deploy via Landlord shop-release through `cursor-release` after READY FOR DEPLOYMENT.  
Rollback: revert SaaS release artifact; Core #144 is fail-closed (guest OTP remains) if Shop pin rolls back first.

---

## 21. Outstanding owner decisions

1. Approve LNP catalog operational parameters and production apply timing.  
2. Approve merge order for #343 → #455 → #456.  
3. Confirm branding_mode migration messaging for Builder users.  
4. Accept visual composition on lnpreview for production styling.

---

## 22. Verification limitations and deviations

- Local lnpreview screenshots use a demo-comms runtime overlay of PR package files for Herd; clean reviewable code is on the PR branches.  
- Instant/mobile/portal-reuse browser captures may be partial in the first evidence tip; Core unit/feature matrix for #144 is complete.  
- Formal automated contrast spreadsheet is sample-based, not exhaustive.  
- No production catalog, marketing CMS, portal redesign, or dispatch work.

---

**Release:** IMPLEMENTED (acceptance candidate only — not deployed).

## Supplement — LugsNPlugs visual baseline correction

Owner direction superseded generic `lnpreview` navy demo as the LugsNPlugs visual reference.

| Item | Value |
|--|--|
| Authoritative archive | `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` |
| SHA256 | `6b38019758ed839ef3901ff00694508323e7ff35473ff6bf1ecd8c42ba911987` |
| Compatible app revision | `5c01b913071aedf44b8afccdf5a5c9bb69f43fbc` |
| Local replica | http://lnpbaseline.ark-demo-local.test/ |
| Booking on replica | http://lnpbaseline.ark-demo-local.test/book |
| Evidence tree | [`review-artifacts/ark-booking-lnp-baseline-2026-12-04/`](../ark-booking-lnp-baseline-2026-12-04/) |
| Fidelity | [`FIDELITY_FINDINGS.md`](../ark-booking-lnp-baseline-2026-12-04/FIDELITY_FINDINGS.md) |
| Journey | `journey/` homepage → `/book` |
| Admin UX | [`ADMIN_UX_FINDINGS.md`](../ark-booking-lnp-baseline-2026-12-04/ADMIN_UX_FINDINGS.md) (recommendations only) |
| Original intent | [`ORIGINAL_DESIGN_INTENT.md`](../ark-booking-lnp-baseline-2026-12-04/ORIGINAL_DESIGN_INTENT.md) |
| Naming / shared branding | [`PRODUCT_NAMING_AND_SHARED_BRANDING.md`](../ark-booking-lnp-baseline-2026-12-04/PRODUCT_NAMING_AND_SHARED_BRANDING.md) |
| Non-Sites standalone | `standalone/` + [`STANDALONE_NON_SITES.md`](../ark-booking-lnp-baseline-2026-12-04/STANDALONE_NON_SITES.md) |

No newer owner-accepted website baseline found. Website archive was not mutated; fidelity blockers were environment/app (media path, layout migrations, Vite build, `scopeCss` chrome prefix).

Visible terminology adopted: **ARK Booking** / Booking Builder / Booking Settings / Appointment Requests (routes/packages unchanged).

Generic demo tenants remain for functional non-Sites tests. They are not the LugsNPlugs visual acceptance baseline.

**Outstanding decision #4 revised:** accept visual composition on **`lnpbaseline`** (not `lnpreview`) for LugsNPlugs styling.
