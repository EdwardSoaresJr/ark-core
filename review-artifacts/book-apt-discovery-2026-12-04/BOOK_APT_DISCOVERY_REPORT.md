# ARK Book APT — Discovery Report

**Mode:** Read-only discovery and architecture assessment (no production mutation; no marketing website changes; no implementation authorization).  
**Evidence branch:** `evidence/book-apt-discovery-2026-12-04`  
**Evidence directory:** `review-artifacts/book-apt-discovery-2026-12-04/`  
**Collected:** 2026-12-04  

LugsNPlugs is the acceptance *reference*, not the product boundary. Book APT is a reusable Core/SaaS capability.

---

## 1. Executive summary

Booking 2.0 **already exists** and should not be rebuilt from scratch.

- **ARK Core** owns scheduling truth: `OnlineBooking`, availability/capacity/service-area, `appointment_requests`, Schedule intake (Pick a time / Decline), and `BookingRecognition`.
- **ARK Shop** (in `ark-stancl` / `packages/ark-shop`) owns the public Book APT product: hosted `/book`, embed/popup, Book Service Builder, verification, receipts, acknowledgments.
- **ARK Sites** only links, embeds, and optionally themes; **Sites is not required** to expose booking.
- Standalone Core without Shop keeps a **simpler `/book` lead form** that creates leads only (no `appointment_requests`).
- Default shop policy is **appointment request** (not auto-confirmed). Instant/confirmed mode exists in Core settings.
- Mobile service addresses are implemented (Core [#333](https://github.com/EdwardSoaresJr/ark-core/pull/333)) and flow from public Book APT → pending request → Pick a time.
- The historical Check-In name defect (phone without first/last) was fixed in Core [#317](https://github.com/EdwardSoaresJr/ark-core/pull/317) and **re-verified locally**.

Primary product work ahead is restoration, hardening, branding continuity, and operational polish of the **existing** Book APT stack—not a greenfield rewrite.

---

## 2. Owning repositories and current revisions

| Repository | Role | Discovery tip / notes |
| --- | --- | --- |
| [EdwardSoaresJr/ark-core](https://github.com/EdwardSoaresJr/ark-core) | Scheduling contract, staff Schedule, standalone lead `/book` | Workspace evidence branch from Core; `origin/main` ≈ `0ee53f0c` |
| [EdwardSoaresJr/ark-stancl](https://github.com/EdwardSoaresJr/ark-stancl) | Hosted SaaS + ARK Shop Book APT package | Product code under `packages/ark-shop`; local exercise on `ark-wt/ark-stancl-demo-comms` |
| ARK Sites (`ark-sites-cms` / `packages/ark-sites`) | Marketing CTAs, sitemap, embed injection | Not a booking dependency |
| Staff mobile (`arksms-staff-mobile`) | Service-address API consumers | Wired in mobile PR #3 with Core #333 |

**Documented production pins (LugsNPlugs / hosted):** see `history/HISTORICAL_REFERENCES.md`. Latest complete Core-pin cutover docs around 2026-12-02/03 include Booking 2.0, #317, and #333 ancestry. Sites #433 marketing tip is ahead of those pins and was **not** treated as the live Book APT revision without host verification. This discovery did **not** SSH production.

**Local exercise host:** PublicDemo `http://demo.ark-demo-local.test/book` (synthetic; communications simulated).

---

## 3. Existing architecture

See also `architecture/OWNERSHIP_AND_DATAFLOW.md`.

### Public entry points

| Surface | Route | Owner |
| --- | --- | --- |
| Hosted Book APT | `GET/POST /book`, `/book/verify`, `/book/availability`, signed `/book/received/{uuid}`, `/book/embed.js` | ARK Shop |
| Standalone Core lead form | `GET /book`, `POST /leads` | Core `PublicWebsiteController` / `PublicBookSubmission` |
| Staff Online Requests settings | `/app/settings/booking` | Core |
| Book Service Builder | `/app/booking-builder` | ARK Shop |
| Schedule | `/app/appointments` (Online requests waiting), `/app/schedule?…appointment_request=` | Core |

### Key Core types

- `App\Ark\Operations\Booking\OnlineBooking` — availability + submit contract
- `AppointmentRequest` + `AppointmentRequestStatus` (`pending` / `scheduled` / `declined`)
- `BookingMode` (`request` / `instant`)
- `BookingSettings` (`shop_settings.online_booking`)
- `AppointmentRequestAvailability` (request days/windows/horizon/notice)
- `BookingRecognition` — verified contact → at most one customer
- `ServiceLocationType` + `service_address` on requests and appointments

### Frontend mechanisms

- **Shop Book APT:** Blade + `resources/booking/booking.js` multi-step wizard (not Livewire). CSRF excluded for embed posts; render stamp + rate limit.
- **Core lead `/book`:** Blade form posting to `/leads` (optional phone/email codes). Orphan `.public-book-wizard__*` CSS remains from earlier UI.

### Tenant / custom domain

Booking is a **tenant-host** route (`InitializeTenancyByDomain`). Custom domains (e.g. `lugsnplugs.com/book`) resolve to the same Shop product as `*.arksms.com` once mapped. No Sites publish is required for `/book` itself.

---

## 4. Historical implementation findings

Supported by `history/HISTORICAL_REFERENCES.md`.

- **Booking 2.0** split intentionally: Core [#135](https://github.com/EdwardSoaresJr/ark-core/pull/135) + Stancl [#173](https://github.com/EdwardSoaresJr/ark-stancl/pull/173).
- Public UI was **moved out of Core** (`1563b271`); Core retained the contract and staff queue.
- Follow-ons: verify-first recognition (#198), layout (#205), settings grouping (#165), service addresses (#333), Check-In names (#317).
- V1 apt tables / API keys / capacity-blind writes were **not** carried forward.
- Epic [#122](https://github.com/EdwardSoaresJr/ark-core/issues/122) remains OPEN; portal-session reuse [#144](https://github.com/EdwardSoaresJr/ark-core/issues/144) and mobile-mechanic [#95](https://github.com/EdwardSoaresJr/ark-stancl/issues/95) remain deferred.

**What remains:** Full Shop Book APT + Core scheduler.  
**What regressed / incomplete:** Empty catalogs, brand continuity, SEO meta, some open issues—not a missing core engine.

---

## 5. Complete customer booking journey (actual)

Exercised on PublicDemo with synthetic data. Screenshots under `screenshots/`.

### Hosted Book APT (6 steps)

1. **Services** — multi-select catalog + option stages + “Something else.”
2. **Verify** — phone/email (demo: “Show my demo code”; production: SMS/email). Nothing disclosed before code.
3. **Your details** — first/last, contacts, preference; “Welcome back” when recognized.
4. **Vehicle** — saved vehicles or new Y/M/M + optional VIN; on-site address when location is customer/fleet site.
5. **Details** — per-service notes, recommendations, visit questions.
6. **Schedule** — request: day + morning/afternoon/flexible; copy states **request, not confirmed**.
7. **Review / Send** — status language; receipt “Request — not confirmed yet.”

### Friction observed

- Resend cooldown without clear countdown.
- Preference language (“Flexible”, “Drop off”) vs confirmation semantics needs careful copy (already partially present on receipt).
- Dark mode + white inputs / navy product header vs marketing tokens.
- Every visit requires a new verification code (#144).

### Standalone Core `/book`

Single-page lead form: concern → vehicle → preferred day/period → contact → optional verify → lead only. Captured on `demo-auto.test` (`screenshots/core-lead-form/`).

---

## 6. Complete shop-side operational journey (actual)

After public submit (request mode):

1. **Lead** created (`state=received`, `confirm:false` for OnlineBooking path).
2. **`appointment_requests` row** created (`pending`).
3. **Schedule → Online requests waiting** lists name, phone, service, vehicle, address (mobile), Pick a time / Decline.
4. **Pick a time** opens appointment create prefilled with preference, duration/labor, concern/notes, **service location + address**.
5. Saving schedules the request (`scheduled`) and updates the lead; Decline marks request declined / lead lost.
6. **Check-In / lead intake** can open from the lead; first/last/phone prefill verified for synthetic lead #3.
7. Customer/vehicle records for brand-new contacts are typically created at intake/arrival—not at booking submit (unless recognition linked an existing customer).

Screenshots: `screenshots/shop-side/appointments-day-online-requests.png`, `pick-a-time-mobile-request-3.png`, `lead--app-leads-3-intake.png`.

---

## 7. Customer and vehicle matching behavior

- **Before verification:** no customer disclosure.
- **After verification:** `BookingRecognition::forVerifiedContact` returns a customer only when **exactly one** match; else empty.
- Recognized: prefill names/contacts, list vehicles, open recommendations (no prices/VINs/advisor notes).
- Submission resolves saved vehicle/recommendation IDs through the proof again; Core refuses cross-customer ownership.
- New customers: booking stores contact + vehicle payload on the request/lead; **does not** invent a Customer row (by design).
- Duplicate pending request same phone+day (request mode) returns the first request (idempotent behavior).

---

## 8. Appointment request semantics

| Term | Current meaning |
| --- | --- |
| Appointment request | `AppointmentRequest` pending; no capacity reserved |
| Requested time | Preferred date + period, or asked exact time when instant fell back |
| Available time | Core projection: request periods or instant slots |
| Confirmed appointment | `Appointment` created (instant mode or staff Pick a time) |
| Rescheduled | Normal appointment reschedule after confirmation |
| Declined request | Staff decline → request declined, lead lost |
| Cancelled appointment | Appointment lifecycle cancel (post-confirmation) |

Public Book APT receipt explicitly: **“Request — not confirmed yet.”** LugsNPlugs-style request workflow is the default (`BookingMode::Request`). Instant mode is a shop setting, not assumed.

---

## 9. Scheduling and availability capabilities

### Implemented (Core)

- Request days / morning-afternoon-any windows  
- Horizon + notice  
- Closed/open date exceptions  
- Daily online request limit  
- Capacity / scheduling target respect  
- Concurrent appointments (bay-based default)  
- Same-day lead time for instant (~60m)  
- Visit length: drop-off (max item) vs sequential (sum)  
- Service-area ZIP constraint for on-site  
- Tagged `BookingAvailabilityConstraint` extension points  
- Shop display timezone  

### Not a separate “new engine” / not found as first-class

- Per-technician public booking calendars  
- Travel-time optimization engine (unchecked rules can surface as “Not checked online”)  
- Holiday calendar beyond closed-date exceptions  
- Drop-off window product distinct from request periods  

Do **not** invent a new scheduling engine during implementation without owner authorization; extend the existing Core policy surface.

---

## 10. Mobile appointment capabilities

- Catalog services with `location_mode` mobile/on-site  
- Public form collects street/city/ZIP (+ parking notes)  
- Core stores `location_mode` + `service_address` on `AppointmentRequest` and copies to `Appointment` on schedule  
- Service-area ZIP enforcement  
- Staff Pick a time shows “At the customer's location” + address fields  
- Staff mobile APIs updated in #333  
- Template: `mobile_mechanic` in Book Service Builder  
- Open product issue: Stancl #95 first-class mobile mechanic workflow  

Local evidence: mobile request id=3 with address preserved into Pick a time.

---

## 11. Branding and appearance behavior

- Product settings: title, subtitle, header color, background (`none` / automotive / custom), labels, step messages, card columns  
- Page chrome uses shop settings + `CustomerThemes` (Sites theme can overlay when published)  
- Light/dark via customer theme toggle  
- Embed mode (`?embed=1`) for iframe/popup  
- Visual continuity with LugsNPlugs marketing is **incomplete by design today** (handoff); acceptance concern for the Book APT project  

Screenshots: `desktop/01-services-light.png`, `desktop/01-services-dark.png`, mobile step set, `embed-mode.png`.

---

## 12. Existing integrations and dependencies

| Dependency | Required for Book APT? |
| --- | --- |
| ARK Sites published website | **No** |
| ARK Shop package (hosted) | **Yes** for full Book APT UX |
| Core `OnlineBooking` | **Yes** |
| SMS / managed email ready | **Yes** for non-demo verification & acks (PublicDemo uses on-screen codes) |
| Account standing `full` | Intake pauses when restricted |
| Booking product `enabled` | Soft gate |
| Subscription SKU “Booking” | **No** separate Capability found |
| WordPress / external sites | Embed script + allowed domains |

Inappropriate Sites coupling: **none required**. Sites is distribution/branding only.

---

## 13. Security and reliability findings

Present in current design:

- Tenant isolation via tenancy middleware  
- Mandatory verification proof spent under shop lock (Shop path)  
- Submission-key idempotency; same-day pending phone dedupe  
- Honeypot `company_website`  
- Rate limits (`saas-booking` / Core verify limits; `/leads` throttle 10/min)  
- Frame ancestors / allowed domains for embed  
- Signed receipt URLs  
- Spam → quiet lead (`LeadState::Spam`)  
- Recognition disclosure minimization  

Observed operational caution: verification resend cooldown; concurrent proof spend covered by tests in product suite (re-run needed on matching harness).

No production penetration testing performed.

---

## 14. Confirmed regressions

- **Check-In name transfer:** historical defect **fixed (#317)**; **not reproduced** on synthetic lead intake (first/last present).  
- No separate confirmed post-#337 regression found in local discovery.

---

## 15. Missing or incomplete functionality

(Verified incomplete / deferred — not “assumed missing.”)

- SEO meta/canonical on `/book`  
- Brand continuity with completed marketing sites  
- Portal session reuse for returning customers (#144)  
- First-class mobile mechanic product packaging (#95)  
- Closing epic #122 documentation/status hygiene  
- Guaranteed non-empty catalog / onboarding for Book Service Builder  
- Instant-mode end-to-end acceptance on LugsNPlugs-like tenants (policy choice)  
- Orphan Core public-book wizard CSS cleanup (cosmetic)

---

## 16. Local test results

See `local-tests/RESULTS.md`.

- Core focused booking tests: **36/36 PASS**  
- `ShopBookingTest`: **PASS**  
- `BookAppointmentProductTest` on demo-comms worktree: **9 failures (422)** — treat as harness/host mismatch until re-run  
- Manual synthetic journeys: **PASS** for request-mode shop + mobile + recognition + staff queue + intake names  

---

## 17. Prioritized findings

### P0 — product clarity (before redesign)

1. Treat Book APT as **Shop product + Core contract**; do not replace `OnlineBooking`.  
2. Keep **request vs instant** as shop policy; LugsNPlugs reference = request.  
3. Confirm live production Core/Shop pins before any cutover work.

### P1 — restore / harden existing capability

4. Ensure every shop enabling Book APT has a non-empty catalog (templates/onboarding).  
5. Branding tokens / chrome continuity with originating website (without editing completed LNP marketing pages).  
6. SEO meta for public `/book`.  
7. Operational QA: Pick a time address/name transfer, intake prefill, acknowledgment channels.

### P2 — friction / deferred issues

8. Verification UX cooldown clarity; evaluate #144 portal session.  
9. Mobile mechanic packaging (#95).  
10. Accessibility pass on multi-step controls.

---

## 18. Product decisions requiring owner input

1. **Canonical product definition:** Is “Book APT” exclusively the ARK Shop wizard, with Core lead `/book` remaining a fallback—or should standalone Core eventually expose a thinner subset of the Shop UX?  
2. **Default mode for traditional shops vs mobile mechanics:** request-only vs optional instant; per-template scheduling changes.  
3. **Brand continuity bar:** match LugsNPlugs marketing tokens how closely (header, fonts, CTAs) without CMS edits?  
4. **Customer record creation timing:** keep create-at-intake, or create/link customer on verified booking submit?  
5. **External-website customers:** embed-first vs full-page `/book` as primary recommendation.  
6. **Verification policy:** remain mandatory everywhere, or allow owner-approved exceptions beyond PublicDemo?  
7. **Scope of “restore and improve” phase 1:** branding+SEO+catalog health only, vs also #144/#95?  
8. **LugsNPlugs Builder content:** apply General repair (or custom) catalog in a controlled non-prod copy before production configuration?

---

## 19. Recommended phased implementation strategy

**Phase 0 — Owner review (this report).** No code changes to booking product until accepted.

**Phase 1 — Stabilize existing Book APT (no rewrite).**  
Catalog/onboarding guardrails, SEO meta, brand token pass, evidence-backed QA checklist for request + mobile + recognition + staff queue + intake names. Re-run full `BookAppointmentProductTest` on matching harness.

**Phase 2 — Friction reductions.**  
Verification/cooldown UX, #144 evaluation, accessibility, embed/external-site docs.

**Phase 3 — Segment packaging.**  
Mobile mechanic (#95) and traditional shop templates as guided setups; still on `OnlineBooking`.

**Explicit non-goals until authorized:** new scheduling engine; Sites-required booking; new pricing tiers; marketing website redesign; portal redesign; production appointments/SMS.

---

## 20. GitHub screenshot evidence and commit SHA

Evidence paths (this directory):

| Bundle | Path |
| --- | --- |
| Desktop new-customer steps | `screenshots/desktop/new-customer-shop/` |
| Mobile new-customer steps | `screenshots/mobile/new-customer-shop/` |
| Existing customer | `screenshots/desktop/existing-customer/` |
| Mobile appointment + address | `screenshots/desktop/mobile-appointment/` |
| Light/dark + embed | `screenshots/desktop/01-services-*.png`, `embed-mode.png` |
| Core lead form | `screenshots/core-lead-form/` |
| Shop-side ops | `screenshots/shop-side/` (online requests, pick-a-time, lead intake) |
| Architecture | `architecture/` |
| History | `history/` |
| Tests | `local-tests/RESULTS.md` |
| Defects | `defects/FINDINGS.md` |

**Commit SHA:** evidence bundle `dfec652a239d3667966bfc9fc1ebf94a05e35a45`; branch tip includes this note. Branch `evidence/book-apt-discovery-2026-12-04`.

---

## Stop condition acknowledgment

This report is **discovery only**. No production changes, no LugsNPlugs marketing website edits, no portal/editor development, and no replacement of existing Book APT were performed as an implementation project.
