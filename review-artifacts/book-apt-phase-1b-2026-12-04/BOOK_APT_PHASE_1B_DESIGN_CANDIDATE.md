# ARK Book APT — Phase 1B Design Candidate Report

**Mode:** Local design candidate + technical preparation. **No production authorization.**  
**Baseline:** Phase 1A accepted (`evidence/book-apt-phase-1a-2026-12-04` @ `ba032597`).  
**Design refs:** Stancl `docs/product/book-apt/phase-1b-design.md` @ `ecb7664a…`; wireframe HTML @ `b278acff…`.

---

## 1. Executive summary

Booking 2.0 remains the engine. Phase 1B delivers a **local customer-experience design candidate** on the isolated LugsNPlugs review tenant, plus a **separately reviewable** harness/mail PR and expanded #144 security matrix.

- Review URL: **http://lnpreview.ark-demo-local.test/book**
- Design branch: `EdwardSoaresJr/ark-stancl` `design/book-apt-phase-1b-candidate` @ `73d0d125`
- Harness PR: https://github.com/EdwardSoaresJr/ark-stancl/pull/455 (**not merged**)
- Dark-mode contrast defect addressed in the candidate; multi-select checkboxes are visually checkbox-shaped; LNP catalog merged electrical/starting for the review tenant only.
- Production catalog, marketing website, portal redesign, and mobile dispatch were **not** changed.

---

## 2. Design reference compliance

| Reference requirement | Candidate status |
| --- | --- |
| Request heading / intro copy | Applied via tenant messages + title |
| Service multi-select + Something else | Checkbox semantics + copy |
| Verification purpose + PublicDemo disclosure | Kept; demo disclosure preserved |
| Vehicle / concerns / schedule / review / receipt copy | Updated fallbacks + tenant messages |
| No LNP hardcode in app defaults | Tokens/catalog via review tenant settings |
| Appearance-aware surfaces | Dark card/text/inputs rewritten |
| ~1088px content width | `--akb-card-max: 1088px` |
| Wireframe is illustrative only | Not used as runtime template |

Deviations: shell nav still shows a booking CTA while on `/book` (customer shell / Sites chrome); full logo mark in booking header not yet wired (name + brand color only); mobile service-address journey captured via PublicDemo shop reference rather than LNP primary catalog.

---

## 3. Local candidate revision and review URL

| Item | Value |
| --- | --- |
| Review URL | http://lnpreview.ark-demo-local.test/book |
| Embed | http://lnpreview.ark-demo-local.test/book?embed=1 |
| Design SHA | `73d0d125309515b0a09b9716ffa00a3324ca9971` |
| Herd app | `ark-demo-local` → `ark-wt/ark-stancl-demo-comms` worktree |
| Setup | `lnp-review/prepare-lnp-phase-1b-candidate.php` |

---

## 4. Branding precedence proposal

See `branding/BRANDING_PRECEDENCE.md`.

Factory `#14304d` still inherits Sites/customer brand. Explicit header/accent/ink/font are opt-in. LNP review uses cerulean/goldenrod/charcoal/Figtree as **tenant example values**, not global defaults.

---

## 5. Hosted and standalone shell behavior

- Full `/book`: continues in `x-customer.shell` (Sites/public chrome when present) with compact “Your visit” aside (request vs instant semantics; hours + call link; reduced shop-name repetition in card subtitle).
- Embed `?embed=1`: minimal document, no aside, noindex — unchanged protection model.
- Meta description + canonical on full page; embeds/receipts remain noindex via embed head.
- Standalone without Sites: booking still runs on tenant host with explicit brand tokens (lnpreview demonstrates Sites-optional booking).

---

## 6. Proposed service catalog (review tenant only)

1. Warning lights & diagnostics  
2. Electrical, starting & charging *(merged)*  
3. Brakes  
4. Steering & suspension  
5. Heating & A/C  
6. Maintenance  
7. Engine & drivability  
8. Pre-purchase inspection  
9. Something else / I'm not sure  

No prices/durations/guarantees invented for production. **Not applied to live LugsNPlugs.** Mobile battery removed from LNP primary visual; mobile-capable PublicDemo retained as separate reference shot.

---

## 7. Catalog-health behavior

Builder services tab: warning when booking enabled and **zero public** services; empty state links Templates; presets remain preview/confirm. Customers with empty offered list keep Something else when enabled. No silent overwrite / no auto-publish.

---

## 8. Complete customer journey

Captured end-to-end on lnpreview (desktop + mobile): services → options → verify (demo) → details → vehicle → concerns → schedule (request) → review → receipt. Recognition branch and embed captured. Instant branch semantics preserved in code/aside copy; LNP reference remains request mode.

---

## 9. Appearance and accessibility findings

| Issue | Before | After (candidate) |
| --- | --- | --- |
| Dark mode title/hint/cards | Near-invisible / white cards on dark shell | Appearance-aware card surfaces; readable titles/hints |
| Multi-select affordance | Circular check mimic (radio-like) | Visible square checkboxes + card selected state |
| Focus | Existing outline | Retained focus-visible rings |
| Contrast target | Failed on dark helper text | Improved muted `#b9b9b9` on `#202222`; light muted darkened |

Remaining: shell-level booking CTA duplication; formal WCAG lab measurement spreadsheet not automated in this pass (visual inspection + candidate CSS).

---

## 10. Request versus instant semantics

Request is LNP reference. Preference language on schedule step; receipt “We've received your request” / not confirmed yet. Instant confirmation strings only when an appointment is actually created; fallback-to-request warning retained.

---

## 11. Core #144 security review and regression matrix

See `portal-144/CORE_144_SECURITY_REVIEW_AND_MATRIX.md` (50+ cases). Phase 1A proposal remains directionally acceptable subject to implementing binding, staff exclusion, TTL clocks, atomic spend, issuance caps, cache/no-store, recognition guards, embed OTP. **Not implemented in Phase 1B.**

---

## 12. Harness / mail readiness PR status

**PR:** https://github.com/EdwardSoaresJr/ark-stancl/pull/455  
**Branch:** `fix/book-apt-phase-1a-harness`  

`HostedShopMailClient::isConfigured` now mirrors `HostedMailGate::sendEnabled` for `mail_send` + communications suppression/silence, while `LocalShop::connected('mail')` still allows **record-mode** simulated readiness. Actual delivery remains gated by TransactionalMail / OutboundSafety. BookAppointmentProductTest **16/16** on that branch.

---

## 13. Remaining inquiry test failure resolution

**Stale local Core pin** (`fb602981` lacks `PublicWebsiteInquirySubmission`). Production pin `c59e07cc` includes it. Overlay reproduction: **pass**. Details: `tests/INQUIRY_TEST_RESOLUTION.md`.

---

## 14. Relevant local test results

| Suite | Result |
| --- | --- |
| BookAppointmentProductTest (harness branch) | 16/16 OK |
| Inquiry test on stale pin | Fail (missing class) |
| Inquiry test with Core class overlay | 1/1 OK |

Visual candidate not gated on full suite re-run of design CSS (presentation-only).

---

## 15. Actual GitHub screenshot links

https://github.com/EdwardSoaresJr/ark-core/tree/evidence/book-apt-phase-1b-2026-12-04/review-artifacts/book-apt-phase-1b-2026-12-04/screenshots/

Manifest: `screenshots/MANIFEST.md`

---

## 16. Evidence commit SHA

Evidence tip: `74455cf4` on `evidence/book-apt-phase-1b-2026-12-04` (use branch-stable URLs below). Design SaaS SHA: `73d0d125`. Harness PR head on `fix/book-apt-phase-1a-harness`.

---

## 17. Proposed Phase 1C implementation scope

1. Land harness PR #455 after review.  
2. Implement approved branding tokens + dark/a11y presentation behind normal Shop release (no LNP hardcode).  
3. Owner-approved LNP catalog apply via Builder (ops).  
4. Implement #144 per security matrix after approval.  
5. Suppress duplicate shell booking CTA on `/book` when already booking.  
6. Optional logo in booking header from shop assets.  
7. Formal contrast audit checklist automation.  
8. Advance SaaS Core pin in local/CI to production-compatible inquiry class.

Out of scope: mobile dispatch (#95 expansion), portal redesign, marketing CMS edits, second scheduler.

---

## 18. Outstanding owner decisions

1. Accept visual direction (wireframe-aligned candidate) for implementation.  
2. Accept merged Electrical + Starting card for LNP production catalog.  
3. Approve #144 security matrix for coding.  
4. Merge timing for PR #455.  
5. Whether shell booking CTA should hide on `/book`.

---

## 19. Deviations and verification limitations

- Design branch rooted on demo-comms worktree tip `1951906d` lineage then pushed as `design/book-apt-phase-1b-candidate` — rebase onto latest main may be required before any future merge.  
- PublicDemo verification only (intentional).  
- Instant full journey not separately submitted (request mode is LNP reference).  
- Mobile address: separate demo-shop reference shot, not LNP primary catalog.  
- No production mutations; no merge; no deploy; marketing website untouched.

---

**Release:** IMPLEMENTED (design candidate + evidence only — not deployed).
