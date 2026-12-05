# ARK Booking — Final Release Candidate

**Gate date:** 2026-12-05 (owner UX corrections + hosted #144 security acceptance)  
**Evidence directory:** `review-artifacts/ark-booking-lnp-baseline-2026-12-04/`  
**Verification subdirectory:** `verification-2026-12-05/`  
**Evidence branch:** `evidence/book-apt-phase-1c-2026-12-04`  
**Prior green engineering checkpoint:** Core `2603f409` / SaaS `9d784adc` / #455 `f0dafa8e` / sites `868ebb86` / evidence `20b3677e`  
**Production deploy:** not performed  
**PR merges:** not performed  
**Live CMS mutation:** not performed  

---

## Verdict

**READY FOR MERGE REVIEW**

Owner visual feedback (CTA consistency, pop-up branding/shared presentation, progressive service details, modal navigation) and expanded hosted #144 endpoint security acceptance are resolved on branches that preserve the green checkpoint as ancestors. Do **not** treat as READY FOR DEPLOYMENT.

---

## Exact revisions

### Preserved green engineering checkpoint (do not lose)

| Artifact | Head SHA |
| --- | --- |
| Core #343 tip | `2603f4096b564f9df9caf69b3787b3ab296d058e` |
| SaaS #456 tip | `9d784adcf738763c406fd5098ecaa10d4987fc18` |
| SaaS #455 harness | `f0dafa8e64a11b72514d5063860fbe1458a2edf7` |
| sites-cms | `868ebb8633a899462b27d78734eaf440a1166820` |
| Evidence | `20b3677e0ce273d9903c3db2271dd7dc6f8264e8` |

### Owner-UX + security acceptance heads (this gate)

| Artifact | Branch | Head SHA |
| --- | --- | --- |
| Core | `feat/book-apt-owner-ux-2026-12-05` → **PR #344** | `697ee12cf8b68264f6433f9971e9e767df99b52c` (ancestor `2603f409`) |
| SaaS | `feat/book-apt-owner-ux-2026-12-05` → **PR #460** | `a640cbeb8f2f8f19b6b457c82ce9913c67a3dae8` (ancestor `9d784adc`) |
| Evidence | `evidence/book-apt-phase-1c-2026-12-04` | `49a3d711591cc0bb67de5dd46c6e30788f127c0a` (+ follow-up for this PR table) |
| Prior Core #343 / SaaS #456 | retained open | `2603f409` / `9d784adc` |
| SaaS #455 / sites-cms | unchanged | `f0dafa8e…` / `868ebb86…` |

No force-push of checkpoint tips. No merges. No production deploy.

### Dependency-safe merge sequence (when authorized; do not merge now)

1. **Core** owner-UX branch (or fast-forward #343 equivalent) after review — includes `2603f409` + CTA nav label.  
2. **Synchronize SaaS pin** to the merged Core revision.  
3. **SaaS** owner-UX branch (or #456 successor) — booking presentation + hosted HTTP security.  
4. **Close #455** as superseded-by-inclusion after verifying equivalent harness changes.  
5. Apply **production CMS CTA manifest** only under a separate authorized CMS change (not this assignment).

---

## CTA consistency audit

Approved request-mode CTA: **Request Appointment**.  
Details: `verification-2026-12-05/CTA_CONSISTENCY_AUDIT.md`.

**Application:** Core customer nav default; SaaS booking product defaults; mode-aware open-label normalization (request vs instant).  
**CMS:** local `lnpbaseline` rewritten for verification only. Production changes listed in `verification-2026-12-05/PRODUCTION_CMS_CTA_MANIFEST.md` — **not applied to live**.

Natural-language headings remain “Request an appointment.” Instant-mode shops keep **Book Appointment**.

---

## Pop-up root causes and corrections

Reproduced from the restored LugsNPlugs site launcher (header **Request Appointment**), not by substituting `/book?embed=1` navigation.

| Defect | Root cause | Correction |
| --- | --- | --- |
| Serif typography | Blade `{{ }}` HTML-escaped quotes in `font-family` (`&#039;Figtree&#039;`) | Raw sanitized `{!! $fontCss !!}` in embed assets; load Figtree when the inherited stack names it |
| Light surfaces in dark site | Embed forced white; no appearance propagation across iframe | Parent passes `appearance=light\|dark`; embed document sets `html.dark` + surface tokens |
| Oversized solid cerulean header | Embed used solid brand `akb-header` | Shared quiet `akb-header--progress` chrome for `/book` and popup |
| Dense borders / highlighted panels | Service options expanded inline in the grid | Progressive disclosure: services → focused **details** step |
| Next clipped | Notice + card not in a flex column; height posts ignored notice | `body.akb-embedded` flex column; scrollable `.akb-main`; sticky footer; `postHeight` includes notice |

Shared presentation uses Builder/Sites tokens — Figtree is inherited for LugsNPlugs, not hardcoded for unrelated tenants. Frame protections / allowed-domain controls unchanged. Single booking renderer retained.

Evidence: `verification-2026-12-05/popup/`, `fullpage/`, `metrics/`, `compare/README.md`.

---

## Service-selection UX

Customers select all services first, then continue to **Service details** for conditional questions (existing Booking 2.0 engine). Multi-service, option dependencies, Not sure / Something else, mobile address, and concern-first paths preserved. Stage labels remain data-driven (no hardcoded misleading counts). Removing a service reconciles its answers via existing basket sync.

---

## Modal navigation verification

Desktop + mobile (390×844): Next/Back reachable; `next_clipped=false`; Escape/close restores focus to the originating **Request Appointment** trigger; demo disclosure retained. Embed iframe height posts include noticebar.

---

## Expanded hosted #144 security

Preserved prior hosted matrix; added `PortalBookingIdentityAdoptionHostedHttpSecurityTest` + shared fixtures + parallel consume race helper.

| Requirement | Coverage |
| --- | --- |
| Email portal verification + booking adoption | Hosted email adopt + HTTP email submit / skip-redundant-OTP |
| Public booking after logout | HTTP 422; no appointment/lead/customer growth |
| After adoption deadline | HTTP 422 via travel |
| Saved vehicles after revocation | Adopted `/book` shows vehicles; post-logout verify hides customer |
| Contact change + staff takeover | HTTP contact mismatch refuse; staff actor refuse via SubmitPublicBooking with STAFF_ACTOR |
| Race-safe proof consumption | **Parallel processes** (`portal-adoption-consume-race.php`) — not sequential |
| Guest OTP via booking endpoints | `/book/verify` send/check + `/book` submit |
| External embed OTP | embed page + embed submit |
| No redundant outbound on adoption success | Mail/SMS counters unchanged |

**Result:** **11 tests, 227 assertions**, exit 0.

---

## Core Leads baseline comparison

On preserved tip `2603f409` (HEAD == checkpoint): **63/70 pass, 5 failures + 2 errors** (missing `LeadThanksProjection` class, thanks-page 404s, website-lead SMS confirmation/interrupt, one timeline HTML assertion). Identical on checkpoint and parent `01684890` — **not introduced by owner UX**. Booking `/book` receipt and SaaS ShopBooking acknowledgment unaffected (`OnlineBookingTest` 27/27). Report: `verification-2026-12-05/CORE_LEADS_BASELINE_COMPARISON.md`.

---

## Regression results (this gate)

| Suite | Result |
| --- | --- |
| Hosted #144 + HttpSecurity | OK 11 / 227 |
| BookAppointmentProductTest | OK 17 / 423 |
| Core Booking + Portal adoption | OK 38 / 306 |
| ShopBooking + HostedShopMail + TenantIsolation | OK 14 / 160 |

Artifacts: `verification-2026-12-05/REGRESSION_*.txt`, `REGRESSION_SUMMARY.md`.

---

## Visual evidence

Captured from `http://lnpbaseline.ark-demo-local.test/` launching the real booking pop-up:

- Desktop light/dark services, multi-service details, contact  
- Mobile light services (full-viewport embed)  
- Full-page light/dark `/book`  
- Computed font **Figtree**; appearance query + `html.dark` verified  

Production CMS unchanged. Unrelated tenants continue to inherit their own brand tokens.

---

## Outstanding limitations

- Production Sites/CMS CTA rewrites require a separate authorized CMS change (`PRODUCTION_CMS_CTA_MANIFEST.md`).  
- True isolated Builder draft preview remains deferred.  
- Discretionary Core Leads suite gaps remain baseline defects outside booking product scope.  
- Staff portal-session **HTTP route** on SaaS returned 404 for RO binding in this harness; staff takeover is proven via SubmitPublicBooking under STAFF_ACTOR (same authorization gate). Customer contact-change remains full HTTP.

---

## Clean runtime

**Serving:** Herd `ark-demo-local` → `arkstancl_booking_clean`  
**Tenant:** `lnpbaseline.ark-demo-local.test`  
**Archive:** `lnp-baseline-revision-website-final-acceptance-20261204T202058Z`  

---

## Disposition

**READY FOR MERGE REVIEW**
