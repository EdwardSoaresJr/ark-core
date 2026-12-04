# ARK Book APT — Phase 1A Baseline Report

**Mode:** Baseline stabilization and product design preparation (no merge, no deploy, no booking redesign, no marketing website edits).  
**Evidence branch:** `evidence/book-apt-phase-1a-2026-12-04`  
**Evidence directory:** `review-artifacts/book-apt-phase-1a-2026-12-04/`  
**Discovery preserved:** `evidence/book-apt-discovery-2026-12-04` / bundle `dfec652a239d3667966bfc9fc1ebf94a05e35a45`  
**Collected:** 2026-12-04  

---

## 1. Executive summary

Booking 2.0 remains the product. Phase 1A did **not** rebuild it.

- Discovery architecture and product ownership are **confirmed**.  
- The nine `BookAppointmentProductTest` HTTP 422 failures were **reproduced and resolved locally** as harness/fixture issues (plus one small SaaS mail readiness gap)—**not** host-mismatch. Suite is **16/16 green**.  
- Core related booking/recognition/service-address tests: **56/56 green**.  
- Production Book APT identity was established **read-only** on `ark-saas-prod-1`: SaaS `5c01b913`, Core `c59e07cc`, Shop path package, Booking 2.0 routes present; LugsNPlugs has booking enabled with **4** offered services in **request** mode.  
- Isolated local LugsNPlugs review tenant: **http://lnpreview.ark-demo-local.test/book**.  
- Catalog health, LNP catalog proposal, #144 technical proposal, branding assessment, screenshots, and Phase 1B/1C backlog are ready for owner + ChatGPT design review.  
- **No production mutations. No merges. No deploys.**

---

## 2. Existing architecture confirmation

Unchanged from discovery and re-validated:

| Concern | Owner |
| --- | --- |
| Scheduling, availability, appointments, appointment requests, recognition | **ARK Core** |
| Full Book APT customer wizard, Builder, verify, embed, acknowledgments | **ARK Shop** (`packages/ark-shop`) |
| Theme inheritance, links, embeds | **ARK Sites** (optional) |
| Standalone Core public inquiry | Simpler `/book` lead form — **not** Shop wizard |

Product direction constraints honored: no Sites requirement for Book APT; no wizard moved into Core; no second scheduler; no new pricing tiers; request mode remains recommended default; deferred customer creation and mandatory public verification preserved.

Mobile (Stancl #95, owner decisions 2026-11-17): capability-based configuration preserved; Phase 1A did **not** expand into dispatch/routing/My Day.

---

## 3. Exact Core / SaaS / Shop revision matrix

See `REVISION_MATRIX.md`.

| Environment | SaaS | Core pin | Shop |
| --- | --- | --- | --- |
| Production | `5c01b913…` | `c59e07cc…` | Path package @ SaaS HEAD |
| Local test remediation (`ark-stancl`) | `7b41f78b…` + local patches | `fb602981…` | Path package + local `HostedShopMailClient` patch |
| Local LNP review (`ark-stancl-demo-comms`) | `1951906d…` | `c41b3ec6…` | Path package |

---

## 4. Production identity

See `production/PRODUCTION_IDENTITY.md`.

- Live SaaS: `5c01b913071aedf44b8afccdf5a5c9bb69f43fbc`  
- Core: `c59e07cc24490c5e289c7650ca54fbf4590d0a7f`  
- Sites / Sites-CMS pins recorded  
- Booking routes + `SubmitPublicBooking` + Core `OnlineBooking` / `ServiceAddress` / `ServiceLocationType` present  
- LugsNPlugs: request mode, 4 public services, Builder enabled, factory header `#14304d`  
- Marketing website baseline alone was **not** used as booking identity proof  

---

## 5. Investigation of all nine HTTP 422 failures

Full write-up: `tests/HTTP_422_FAILURE_INVESTIGATION.md`.

**Discovery suspicion (host/tenant):** disproved as primary cause.

**Root causes:**

1. Test fixture not marking Shop mail configured after Core #290 outbound-mail cutover → verify 422.  
2. Identity envelopes counted as acknowledgments.  
3. Ack-failure flag blocking identity `proveEmail`.  
4. Race test using past November dates without frozen clock in child processes.  
5. Small product gap: `HostedShopMailClient::isConfigured` ignored `mail_send` kill switch when delivery mode is `record`.

Local corrections applied in SaaS working tree only; production validation not weakened; tests not skipped.

---

## 6. Final local test results

| Suite | Result | Evidence |
| --- | --- | --- |
| `BookAppointmentProductTest` | **OK 16/16**, 381 assertions | `tests/ark-stancl-BookAppointmentProductTest-green-attempt2.txt` |
| Core booking-related Pest | **56/56 passed** | `tests/ark-core-booking-related.txt` |
| Related SaaS booking filter | 20/21; 1 unrelated website-inquiry failure | `tests/ark-stancl-related-booking.txt` |

Residual: `ShopBookingTest::test_general_website_inquiries_persist_through_leads_without_booking` missing `PublicWebsiteInquirySubmission` on local Core pin — **out of Book APT 422 scope**.

---

## 7. Remaining verified product defects

| Defect | Severity | Owner | Notes |
| --- | --- | --- | --- |
| `HostedShopMailClient` readiness vs `mail_send` | Low/med | Shop | Local patch ready; needs SaaS PR |
| Empty catalog UX / onboarding discoverability | Product | Shop | Behavior: Something else only; see catalog docs |
| Production LNP catalog sparse vs marketing intent | Ops | Ops | 4 services; proposal pending owner |
| Portal double-verification (#144) | P1 usability | Core (+ thin Shop) | Proposal only |
| Branding token gaps (goldenrod/font) | Visual | Shop | Assessment only |
| Website inquiry class missing on some pins | Unrelated | Core pin | Not Book APT |

No silent policy or security weakenings introduced.

---

## 8. Isolated LugsNPlugs review URL

**http://lnpreview.ark-demo-local.test/book**

Embed: `http://lnpreview.ark-demo-local.test/book?embed=1`  
Builder: `http://lnpreview.ark-demo-local.test/app/booking-builder`

---

## 9. Reproducible setup instructions

See `lnp-review/SETUP.md` and `lnp-review/prepare-lnp-booking-review.php`.

Requires Herd `ark-demo-local` → `ark-wt/ark-stancl-demo-comms` and `ark_local_demo_*` databases. PublicDemo verification only; synthetic customers only.

---

## 10. Proposed service catalog

See `catalog/LNP_SERVICE_CATALOG_PROPOSAL.md`.

Diagnostics-first intent cards (CEL, electrical, starting/charging, brakes, steering/suspension, HVAC, maintenance, engine/drivability, PPI, other/describe). **No invented prices or guarantees.** Multi-concern booking preserved. **Not applied to production.**

Local review tenant applied a Builder-model catalog for screenshots only (tenant DB fixture, not ARK Shop app hardcode).

---

## 11. Catalog-health findings

See `catalog/CATALOG_HEALTH.md`.

- New shops start with empty `saas_booking_*` tables; settings default enabled in memory.  
- Presets `general_repair` / `mobile_mechanic` are opt-in with preview/confirm; replace archives rather than silent overwrite.  
- Booking can be on with zero offered services → customers see **Something else**.  
- Recommendation: Builder health banner; no auto-publish for existing shops.

---

## 12. Branding assessment

See `branding/BRANDING_ASSESSMENT.md`.

Cerulean achievable via `header_color` or Sites inherit; goldenrod/Figtree not first-class in booking CSS; production LNP still factory header. Book APT can continue a shop website without Sites dependency when header is set explicitly.

---

## 13. Portal verification reuse proposal (#144)

See `portal-144/PORTAL_VERIFICATION_REUSE_PROPOSAL.md`.

Server-side adoption of verified portal session into consumable booking proofs; same-tenant only; embed remains OTP; expired/revoked/changed contact re-verify; regression matrix included. **Not implemented in Phase 1A.**

---

## 14. Existing mobile workflow verification

- Core #333 types present on production pin.  
- Local lnpreview includes a review-only mobile service; screenshots capture address entry → request confirmation (`screenshots/desktop/mobile-service-address/`).  
- No routing/dispatch/My Day work performed.

---

## 15. Prioritized next implementation scope

See `backlog/PHASE_1B_1C_BACKLOG.md`.

P0: land harness/mail readiness PR; catalog health banner; owner catalog decision.  
P1: #144; cooldown clarity; branding tokens; LNP apply after approval.  
P2: a11y, metadata/canonical, embed docs, request language audit.  
Out of scope: full mobile dispatch project.

---

## 16. Actual GitHub screenshot links

After push of this evidence commit, browse:

`https://github.com/EdwardSoaresJr/ark-core/tree/<EVIDENCE_COMMIT_SHA>/review-artifacts/book-apt-phase-1a-2026-12-04/screenshots/`

Index: `screenshots/README.md` (43 PNGs of the live wizard, dark/embed, and shop-side surfaces).

---

## 17. Evidence commit SHA

**Branch tip:** `8c0e6a9d9f2cc0cada177289721b34739c4c4a26` (branch HEAD at closeout) on `evidence/book-apt-phase-1a-2026-12-04` (screenshots landed in `84d4d6aa`).

Screenshots tree:  
https://github.com/EdwardSoaresJr/ark-core/tree/evidence/book-apt-phase-1a-2026-12-04/review-artifacts/book-apt-phase-1a-2026-12-04/screenshots/

Baseline report:  
https://github.com/EdwardSoaresJr/ark-core/blob/evidence/book-apt-phase-1a-2026-12-04/review-artifacts/book-apt-phase-1a-2026-12-04/BOOK_APT_PHASE_1A_BASELINE_REPORT.md

Discovery evidence branch remains intact.

---

## 18. Outstanding product decisions

1. Accept / revise LNP service catalog proposal before any production Builder apply.  
2. Production LNP header: keep Sites inheritance vs set explicit `#007DA6`.  
3. Approve #144 technical approach before implementation.  
4. Whether to merge SaaS harness + `HostedShopMailClient` patch as a dedicated Shop PR.  
5. Catalog-health banner copy and whether empty catalogs should soft-warn staff only vs also customer-facing messaging.

---

## 19. Verification limitations

- Screenshots use PublicDemo codes (not live SMS/email).  
- Local demo-comms Core pin ≠ production Core pin (compatible product; not bit-identical).  
- ShopBookingTest website-inquiry residual left open.  
- Production inspection was read-only; live customer journeys on lugsnplugs.com/book were not submitted.  
- Unrelated Core theme working-tree dirt was **not** included in this evidence commit.  
- SaaS harness patches remain **local / unmerged** per stop condition.

---

**Release:** IMPLEMENTED (Phase 1A evidence and baseline only — not deployed).
