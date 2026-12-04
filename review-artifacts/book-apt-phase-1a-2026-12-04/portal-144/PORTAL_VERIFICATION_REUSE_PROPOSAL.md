# Portal → Booking 2.0 verified identity reuse (Core #144)

**Status:** Implementation proposal (no code)  
**Issue:** [EdwardSoaresJr/ark-core#144](https://github.com/EdwardSoaresJr/ark-core/issues/144)  
**Date:** 2026-12-04  

## Summary

Customers who complete portal sign-in (SMS or email OTP) and open **Request an appointment** (`GET /book` on the same shop host) are challenged again by Booking 2.0 because booking identity lives in a separate, cookieless `identity_token` proof channel. The fix is a **server-validated bridge** from an active `auth:portal` session to a consumable booking proof—reusing the same verification authorities Booking 2.0 already trusts—without sending a second code when the portal session still represents a freshly verified contact for that tenant.

This document does **not** redesign the portal or booking UX. It does **not** trust client-supplied “already verified” flags, query-string phone numbers, or “same phone as on file” heuristics.

---

## Problem statement (observed behavior)

| Step | What happens today |
|------|---------------------|
| 1 | Customer signs in at `/portal/access` via `PortalAccessChallenge` (SMS or email). |
| 2 | `PortalAccessVerifyController` logs them in on `auth:portal` (customer Eloquent provider) and regenerates the session. |
| 3 | On `/portal/home`, **Request an appointment** links to `route('public.book')` → `GET /book`. |
| 4 | `PublicBookingController::show` builds an empty `BookingIdentity` store → `verified === null` → booking UI starts the OTP flow and calls `POST /book/verify` (`intent=send`), which sends **another** SMS/email via `LeadPhoneVerification` / `LeadEmailVerification`. |

Expected: skip step 4 when the browser still holds a valid portal session that was established by OTP for this shop, and surface saved vehicles/contact via existing `BookingRecognition`.

---

## Architecture today

### Portal session and guards

| Piece | Location | Role |
|-------|----------|------|
| Guard `portal` | `config/auth.php` | Session driver, `customers` provider → `App\Ark\Operations\Customers\Customer`. |
| Public routes | `routes/portal.php` | Access/verify are guest; `/portal/home`, vehicles, logout behind `auth:portal`. |
| OTP issuance | `CreatePortalAccessChallengeAction` | Resolves **existing** customer by contact (`ResolveCustomerByContact`); stores `PortalAccessChallenge` (separate table, not `PhoneVerification`). |
| OTP verify + login | `PortalAccessVerifyController` | Marks challenge `used_at`, `Auth::guard('portal')->login($challenge->customer)`, `session()->regenerate()`. |
| Intended return URLs | `PortalIntendedUrl` | Allows `/book` and `/book?…` (for book-before-portal flows); portal paths under `/portal/…`. |
| Staff-assisted login | `RepairOrderPortalSessionController` | Logs in as repair-order customer; sets `portal_staff_actor_id` in session. |
| Logout | `PortalLogoutController` | `logout`, `session()->invalidate()`, new CSRF token. |

Portal OTP proves possession of a **destination** (normalized phone or email) tied to a **specific `customer_id`** in the current tenant database. It does not create booking proofs.

### Booking 2.0 identity (separate channel)

| Piece | Location | Role |
|-------|----------|------|
| `BookingIdentity` | `ark-shop` `Booking/BookingIdentity.php` | Proof in encrypted `identity_token` (shop-bound via `_shop` key); uses `ArraySessionHandler`, not Laravel session. |
| Verify API | `PublicBookingController::verify` | `intent=send` → SMS/email; `intent=check` → writes proof into token. |
| Submit | `SubmitPublicBooking` | Requires `BookingIdentity::verified()` to match submitted phone/email; spends proof via `proofFor()` inside `OnlineBooking` transaction. |
| Recognition | `BookingRecognition::forVerifiedContact` | Exactly-one customer match on verified phone/email; vehicles/recommendations only through that customer. |

`PublicBookingController` explicitly keeps **no booking session** so embedded iframes on third-party sites work without cookies. Identity state is only in `identity_token` on the form.

### Verification authorities (shared Core)

- **Phone:** `PhoneVerificationAuthority` + `phone_verifications` rows; session key `verified_phone_session`; `proofUnused()` requires a live, unconsumed `verification_id`.
- **Email:** `EmailVerificationAuthority` + `email_verifications` rows; analogous session key.

`LeadPhoneVerification::markVerified()` / `LeadEmailVerification::markVerified()` exist but **do not** set `verification_id`; `BookingIdentity::verified()` treats those as **not** verified (`proofUnused` fails). A portal bridge must produce a **real, consumable** verification row, not a frontend-only mark.

### Hosting / surfaces (same-origin vs not)

- When `SurfaceRouting::publicEnabled()` is true (typical hosted shop), portal routes register on **public host(s)** alongside `/book` (`SurfaceRouting::portalRoutes` vs Shop `booking.php` on `web` middleware). Same registrable domain → **first-party** Laravel session cookie for both `/portal/*` and `/book`.
- Legacy split portal host is redirected toward public host when `portalOnPublicHost()` (`RedirectCrossSurfaceRequests`).
- Embedded booking (`?embed=1`, `embed.js`): cross-site iframe → **no** shop session cookie; design assumes cookieless `identity_token` only.

```mermaid
flowchart LR
  subgraph portal_flow [Portal - Laravel session]
    A[Contact + PortalAccessChallenge] --> B[Verify OTP]
    B --> C["auth:portal Customer"]
  end
  subgraph booking_flow [Booking 2.0 - identity_token]
    D[GET /book] --> E{verified in token?}
    E -->|no| F[POST /book/verify send/check]
    F --> G[Encrypted identity_token]
    E -->|yes| H[Prefill + saved vehicles]
    G --> I[POST /book store + consume proof]
  end
  C -.->|no bridge today| D
```

---

## Root cause

1. **Two proof systems:** Portal uses `PortalAccessChallenge`; booking uses `PhoneVerification` / `EmailVerification` embedded in `identity_token`.
2. **`GET /book` ignores `auth:portal`:** `PublicBookingController::render` only hydrates from `identity_token` query/body, never from the portal guard.
3. **By design, booking avoids Laravel session** for embed compatibility—but same-origin portal→book **does** have a valid session that already performed OTP.

No indication that Booking 2.0 intentionally requires double verification; it is an integration gap.

---

## Proposed solution (minimal boundary)

### Principle

On **same-origin** `GET /book` (and full-page booking, not embed-only clients), when the server can validate an active portal session, **mint a booking `identity_token`** that contains the same kind of proof as a successful `intent=check`, derived from the portal login—not from request parameters.

### 1. Record portal proof in server session at login (Core)

**Where:** `PortalAccessVerifyController` (after successful challenge verify, before redirect).

**What:** Store immutable metadata in the Laravel session (new key, e.g. `portal_access_proof`):

| Field | Source | Purpose |
|-------|--------|---------|
| `challenge_id` | `PortalAccessChallenge` | Bind proof to a consumed OTP row. |
| `customer_id` | challenge | Must match `auth('portal')->id()`. |
| `channel` | `PortalAccessChannel` | `sms` vs `email` → booking channel phone vs email. |
| `destination` | challenge | Normalized phone or email that was verified. |
| `verified_at` | server timestamp | TTL enforcement for reuse. |

Do **not** store plaintext codes. Regenerate session already runs here (fixation-safe).

**Staff portal sessions:** If `RepairOrderPortalSessionController::STAFF_ACTOR_SESSION_KEY` is present, **do not** set `portal_access_proof` (or clear it on staff login). Booking must use normal OTP so staff testing does not consume customer SMS quotas or bypass deliberate shop policy.

### 2. Core service: adopt portal proof into booking verification (Core)

**New class (suggested):** `App\Ark\Operations\Booking\PortalBookingIdentityAdoption` (or `App\Ark\Operations\Portal\PortalBookingIdentityAdoption`).

**Responsibilities:**

1. **Gate**
   - `auth('portal')->check()`
   - No staff actor session key
   - Request is **not** embedded **or** adopt only when `embed` is false (see below)
   - `portal_access_proof` present and within TTL (see expiration)
2. **Authorize same tenant**
   - Logged-in `Customer` id equals `portal_access_proof.customer_id`
   - Reload `PortalAccessChallenge` by `challenge_id`: `used_at` set, `customer_id` matches, not expired at time of use
   - `destination` matches authenticated customer's resolved contact for that channel (defense in depth—not phone-only lookup from the request)
3. **Mint consumable verification row (no outbound message)**
   - New methods on `PhoneVerificationAuthority` / `EmailVerificationAuthority`, e.g. `adoptPortalVerification(...)`, that:
     - Create a `PhoneVerification` / `EmailVerification` row already in `verified_at` state, `consumed_at` null, with a distinct `source` or metadata flag if the schema supports it (otherwise document in application logs only).
     - **Do not** call `issue()` / notification send path.
   - Write `LeadPhoneVerification` / `LeadEmailVerification` session structure into a fresh `ArraySession` store including valid `verification_id`.
4. **Produce token**
   - Return encrypted string via existing `BookingIdentity::token($store)` (Shop) or return the store for the controller to tokenize.

**Explicit non-goals for this service:**

- No adoption based on `?phone=`, `contact_phone`, or JS flags.
- No adoption from `Customer.phone` match alone without `portal_access_proof`.
- No skipping `SubmitPublicBooking` proof spend or contact-equality checks.

### 3. Shop: seed token on page render (thin ark-shop change)

**Where:** `PublicBookingController::show` → `render()` / `prefill` path.

**Behavior:**

```
identityToken = request input ?? ''
if (!embed && portal adoption returns token) {
  identityToken = adopted token
}
```

Pass into existing `render()` so `$verified`, `$customer`, and `identityToken` are populated exactly as after `intent=check`. **No booking.js changes required**—`window.ArkBookingForm.verified` / `customer` already drive UI (`booking.js` skips contact step when `verified` is set).

Optional hardening (same PR or follow-up): `PublicBookingController::verify` with `intent=send` when the store is already verified for the same contact → return 200 without calling `send()` (prevents duplicate SMS if something triggers send anyway).

### 4. Embed / third-party sites (documented behavior)

| Context | Portal session | Expected booking verification |
|---------|----------------|------------------------------|
| Portal home → `/book` (full page, same host) | Yes | **Reuse** via adoption |
| Website `/book` cold visit | No | Normal OTP |
| `/book?embed=1` on allowed external domain | No (third-party cookie) | Normal OTP |
| Portal `return=/book` after guest book attempt | Yes after verify | Reuse after redirect to `/book` |

No cross-origin cookie handoff. If a future product requirement needs embed after portal login, that would be a **separate** signed, one-time server redirect endpoint (mint token only in response to `auth:portal` on shop host)—out of scope for #144 unless product asks.

---

## Security and abuse considerations

| Threat | Mitigation |
|--------|------------|
| Cross-tenant access | Adoption runs only in current tenant context; `BookingIdentity` token already bound to `tenant()` / shop key. |
| Account enumeration | Adoption requires existing portal session; no new “does this phone exist?” surface. |
| Session fixation | Portal verify already regenerates session before storing proof. |
| Phone-only identity | Adoption uses `portal_access_proof.destination` + `customer_id` from consumed challenge, not form fields. |
| Stolen `identity_token` | Unchanged: token is shop-bound, encrypted; proof is one-time consumable at submit. |
| Staff impersonation | No adoption when `portal_staff_actor_id` set. |
| Replay of old portal logins | TTL on `portal_access_proof` + challenge `used_at` age cap + Laravel session lifetime. |
| Client claims `verified: true` | Ignored; only server-rendered state from adoption or real `check` counts. |

---

## Session expiration and revocation

| Event | Booking behavior |
|-------|------------------|
| Laravel session expired (`config/session.php` lifetime, default 120 min) | No `auth:portal` → no adoption → normal OTP |
| `PortalLogoutController` | Session invalidated → normal OTP |
| `portal_access_proof` older than adoption TTL (recommend: align with `phone_verification.session_ttl_minutes` / email equivalent, **and** cap e.g. 30 minutes since challenge `used_at`) | Adoption returns null → normal OTP |
| Portal proof present but challenge row missing/tampered | Adoption fails closed → normal OTP |
| Booking proof consumed on successful submit | Expected; new booking needs new OTP unless portal session still valid and adoption mints a **new** verification row on next `GET /book` (see product note below) |

**Product note:** After a successful booking, `PhoneVerification` row is consumed. A customer who immediately starts a **second** appointment in the same portal session should get a **fresh** adopted verification on the next `GET /book` (new row, still no SMS) while portal proof remains valid—or normal OTP if portal proof TTL expired. Specify in tests.

**Revocation:** There is no central “revoke portal” besides logout/session expiry; that matches current portal semantics.

---

## Changed contact information

No change to existing Booking 2.0 rules (`SubmitPublicBooking` + `booking.js`):

- Verified channel is fixed in `identity_token` (`trustedChannel()`).
- Editing phone/email to a value different from `verified` triggers re-verification UI and server-side rejection on submit until a new `check` succeeds.

Portal adoption seeds the **portal-verified destination** only (SMS → phone channel; email → email channel). If the customer changes to another contact on the form, they must complete OTP for that contact—**no** second SMS only when they keep the same verified destination.

---

## Saved vehicles and recognition

Flow after adoption:

1. `BookingIdentity::verified($store)` non-null.
2. `BookingRecognition::forVerifiedContact($phone, $email)` → should resolve to the same `Customer` as `auth('portal')` when the adopted destination is that customer's portal login contact.
3. `PublicBookingController::customer()` already maps recognition to prefill + `vehicles` + optional recommendations.

**Extra validation (recommended):** If `recognition.customerId()` ≠ `auth('portal')->id()`, treat adoption as failed (log, fall back to OTP). That catches ambiguous/unknown recognition edge cases without leaking data.

Vehicle eligibility rules stay in `BookingRecognition` / submit validation (owned vehicles only, etc.)—unchanged.

---

## Core vs ARK Shop boundary

| Layer | Change |
|-------|--------|
| **Core (public)** | `portal_access_proof` session write; `PortalBookingIdentityAdoption`; authority `adopt*` methods; feature tests with portal + `/book`. |
| **ark-shop** | Call adoption from `PublicBookingController::show` when not embed; optional verify `send` no-op. |
| **SaaS / Landlord** | None for default same-host shops. If a tenant ever served portal and book on different registrable domains without redirect unification, file a **linked hosted infra task**—do not embed domain routing logic in Core. |

Keeps product boundary: shop operation without ARK Shop account is unaffected when booking package absent (`Route::has('public.book')` already gates portal CTA).

---

## Regression test matrix

Tests should live in **ark-core** Feature tests (portal patterns in `tests/Feature/Operations/Portal/`) with booking routes enabled, following `PortalVehicleRecordsBridgeTest` and `PortalAccessTest` helpers.

| # | Scenario | Setup | Assert |
|---|----------|--------|--------|
| 1 | **Happy path – SMS portal → book** | Customer with phone; portal sign-in via SMS; `GET /book` with same session | Response includes verified state; no SMS assertion on second send; `identity_token` present; saved vehicles visible when one customer match |
| 2 | **Happy path – email portal → book** | Portal sign-in via email | Email channel verified; prefill email; submit succeeds with adopted proof |
| 3 | **Guest book** | No portal session | `GET /book` unverified; first `verify` send uses normal path |
| 4 | **Expired session** | Portal login, then flush/expired session | `GET /book` requires OTP |
| 5 | **Logout** | Portal login, logout, `GET /book` | OTP required |
| 6 | **Stale portal proof** | Backdate `portal_access_proof.verified_at` beyond TTL | Adoption null; OTP required |
| 7 | **Changed phone after SMS portal** | Adopt phone proof, submit form with different phone | Validation error / reverify (existing behavior) |
| 8 | **Changed email after email portal** | Same for email | Same |
| 9 | **Staff portal session** | `RepairOrderPortalSessionController` login | `GET /book` does **not** adopt; OTP required |
| 10 | **Tampered proof** | `portal_access_proof.customer_id` ≠ auth customer | Adoption fails; OTP |
| 11 | **Recognition mismatch guard** | Synthetic ambiguous phone data if constructible | Adoption aborted; no foreign vehicles |
| 12 | **Successful submit consumes proof** | Complete booking after adoption | Second submit with same token fails; new `GET /book` with live portal session can adopt again without SMS |
| 13 | **Embed mode** | `GET /book?embed=1` with portal session | No adoption (cookie may exist but policy skips); normal token behavior |
| 14 | **`return=/book` continuation** | Guest `portal.access?return=/book`, verify | Redirect to `/book`; adoption works on landing |
| 15 | **No duplicate send** | Adopted verified page; `POST /book/verify` intent=send | No additional `PhoneVerification` issue / no SMS recorded (if hardening implemented) |
| 16 | **Cross-shop token** | Token from another tenant | Already invalid via `_shop`; still invalid |
| 17 | **Unauthenticated verify API** | `POST /book/verify` without portal | Unchanged rate limits and behavior |

Record SMS/email with existing test doubles (`assertPlatformTransactionalMail`, portal sign-in code helpers, phone verification fakes) to prove **single** outbound OTP per portal→book journey.

---

## Implementation sequence (suggested)

1. Core: session proof + adoption service + authority adopt methods (behind unit/feature tests).
2. Core: portal verify controller writes proof; staff path excluded.
3. Shop: wire `PublicBookingController::show`.
4. Optional: verify send no-op when already verified.
5. Feature test matrix above.
6. Manual: portal home → Request appointment on a staging shop; embedded book on external domain still prompts OTP.

---

## Out of scope (#144)

- Redesigning portal or booking UI/wizards.
- Merging `PortalAccessChallenge` and `PhoneVerification` tables globally.
- Trusted third-party embed after portal without a future signed-handoff design.
- Hosted DNS / multi-domain portal-book splits (linked SaaS task only if needed).
- Deploy or release ownership (follow release protocol when implementing).

---

## Acceptance mapping (issue #144)

| Criterion | Addressed by |
|-----------|----------------|
| No second SMS for same identity after portal login | Adoption on `GET /book` |
| Saved vehicles / verified details | Existing `BookingRecognition` + server render |
| Guests unchanged | No session → no adoption |
| Expired/revoked portal | Session/proof TTL + logout |
| Changed unverified contact | Existing submit + `booking.js` reverify |
| No cross-tenant / enumeration / phone-only trust | Adoption gates + recognition id check |
| Same-site documented; embed documented | Tables above |
| Regression tests | Matrix § |
| Avoid duplicate SMS cost | Adoption + optional verify send guard |

---

## References (code)

| Area | Path |
|------|------|
| Portal routes / guard | `routes/portal.php`, `config/auth.php` |
| Portal verify | `app/Ark/Operations/Portal/PortalAccessVerifyController.php` |
| Intended `/book` return | `app/Ark/Operations/Portal/PortalIntendedUrl.php` |
| Portal CTA | `resources/views/portal/home.blade.php` |
| Booking controller | `ark-shop/src/Booking/Http/PublicBookingController.php` |
| Booking identity | `ark-shop/src/Booking/BookingIdentity.php` |
| Submit validation | `ark-shop/src/Booking/SubmitPublicBooking.php` |
| Recognition | `app/Ark/Operations/Booking/BookingRecognition.php` |
| Phone authority | `app/Ark/Operations/PhoneVerification/PhoneVerificationAuthority.php` |
| Portal tests | `tests/Feature/Operations/Portal/PortalAccessTest.php`, `PortalVehicleRecordsBridgeTest.php` |