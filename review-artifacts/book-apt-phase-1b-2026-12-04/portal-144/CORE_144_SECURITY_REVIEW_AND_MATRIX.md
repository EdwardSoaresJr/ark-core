# Core #144 — Security review & full regression matrix (Book APT Phase 1B)

**Status:** Security review artifact (no code)  
**Issue:** [EdwardSoaresJr/ark-core#144](https://github.com/EdwardSoaresJr/ark-core/issues/144)  
**Phase:** 1B (hardening requirements on top of Phase 1A proposal)  
**Date:** 2026-12-04  
**Upstream proposal:** `review-artifacts/book-apt-phase-1a-2026-12-04/portal-144/PORTAL_VERIFICATION_REUSE_PROPOSAL.md`

---

## Executive summary

Phase 1A correctly frames Core #144 as a **server-validated bridge** from an active `auth:portal` session to a **consumable** `PhoneVerification` / `EmailVerification` row embedded in Booking 2.0’s encrypted `identity_token`. Phase 1B adds explicit security invariants, clarifies **two different TTL clocks** (OTP challenge vs verified session vs adoption window), and expands the regression matrix so implementation cannot ship without proving: tight binding, live-session revalidation, bounded lifetimes, atomic spend, issuance throttling, cache safety, recognition guards, embed OTP preservation, and contact-change re-verification.

**Review verdict:** The Phase 1A design is **approvable** when implementation satisfies the mandatory controls in §2–§12 and passes the full matrix in §13. No weakening of Booking 2.0’s cookieless embed model; no client-trusted “already verified” flags.

---

## 1. Scope and assets

| Asset | What it protects | Trust boundary |
|-------|------------------|----------------|
| `PortalAccessChallenge` | Portal login (possession of normalized destination for known `customer_id`) | Laravel session on shop public host |
| `auth:portal` (`Customer` guard) | Authenticated portal user for current tenant DB | Same session |
| `portal_access_proof` (proposed session blob) | Immutable record of *which* consumed challenge established the login | Same session; server-written only |
| `PhoneVerification` / `EmailVerification` rows | Booking consumable proof (`verification_id`, `consumed_at`) | Tenant DB; referenced from encrypted token |
| `identity_token` | Cross-request booking identity without Laravel session cookies | Shop-bound (`_shop` in ciphertext); must not be cacheable |
| `BookingRecognition` | Saved vehicles / recommendations | Exactly-one customer or disclose nothing |

**In scope:** Same-origin full-page `/book` after portal OTP.  
**Out of scope (unchanged):** Cross-origin embed handoff without future signed redirect design; merging challenge tables; UI redesign.

---

## 2. Mandatory binding: tenant, customer, channel, destination

Adopted booking proof MUST be cryptographically and logically bound to all of the following at **mint time** and re-checked at **every adoption attempt**:

| Dimension | Requirement | Implementation expectation |
|-----------|-------------|----------------------------|
| **Tenant** | Adoption runs only inside `tenant()` context; minted `identity_token` includes `_shop` === current tenant key (existing `BookingIdentity::decode`). | Cross-tenant tokens decode to empty store (existing behavior). |
| **Customer** | `portal_access_proof.customer_id` === `auth('portal')->id()`; consumed `PortalAccessChallenge.customer_id` matches both. | Reload challenge by `challenge_id`; fail closed if row missing or `used_at` null. |
| **Channel** | `portal_access_proof.channel` maps to booking channel: SMS → `phone` / email challenge → `email`. | Adopt path must not write the wrong authority session key. |
| **Normalized destination** | `destination` on challenge equals normalized phone (10-digit US) or lowercased validated email; equals customer’s resolved contact for that channel at adoption time (defense in depth). | Use `PhoneNumber::normalize` / email normalization same as `BookingRecognition` and authorities. |

**Forbidden shortcuts (explicit):**

- Request query/body `?phone=`, `contact_phone`, JS `verified: true`, or “customer record phone matches” without `portal_access_proof` + live portal auth.
- Copying portal session into token without creating a **new** `verification_id` row (must not use `LeadPhoneVerification::markVerified()` alone — no `verification_id` → `proofUnused()` fails by design).

**Recommended metadata on adopted rows:** Distinct `source` / audit field when schema allows (e.g. `portal_adoption`); otherwise structured log correlating `challenge_id` → `verification_id`.

---

## 3. Valid server-side portal authentication context

Adoption MUST require **current** server-side portal authentication, not inferred from cookies alone on the client.

| Check | When | Failure mode |
|-------|------|--------------|
| `auth('portal')->check()` | Every `GET /book` adoption | No token mint; empty/unverified render |
| Authenticated user is `Customer` model for tenant | Same | Fail closed |
| Session not invalidated | Same | Normal OTP |
| `portal_access_proof` present | Same | Normal OTP |

**Revalidate session authorization when adopted proof is used** applies at:

1. **`GET /book` (mint):** Full gate stack (§2, §4, §5, §9).
2. **`POST /book/store` (spend):** Existing `SubmitPublicBooking` contact equality + `proofFor()` consume; **additionally** optional hardening — if product requires “portal session must still be live at submit,” document explicitly; default #144 scope is **booking proof spend** independent of portal session once minted, with §7 governing stale tokens after logout (recognition/prefill only via valid `verified()` token).
3. **`POST /book/verify` `intent=send`:** If store already `verified()` for same contact, no second `issue()` (Phase 1A optional hardening); never adopt on verify endpoint without portal session.

Clarification for testers: **Portal auth is required to mint adoption; booking submit trusts the token’s verification row** (same as standard OTP flow). Revocation of portal session does not retroactively erase ciphertext, but §7 defines UI/server behavior for stale proofs.

---

## 4. Staff impersonation exclusion

| Session state | Adoption |
|---------------|----------|
| Normal portal login after `PortalAccessVerifyController` | Allowed if other gates pass |
| `RepairOrderPortalSessionController::STAFF_ACTOR_SESSION_KEY` (`portal_staff_actor_id`) set | **Denied** — no `portal_access_proof` write; clear proof on staff login |
| Staff session later cleared but proof stale | Denied if proof cleared at staff login |

Rationale: Staff-assisted portal access must not mint customer booking proofs, bypass shop OTP policy, or burn SMS/email quotas on behalf of customers.

---

## 5. OTP challenge expiry vs portal session lifetime vs adoption window

Three clocks must be documented and tested independently:

```mermaid
flowchart TB
  subgraph clock_a [A - Portal OTP challenge]
    A1["PortalAccessChallenge.expires_at"]
    A2["Default: 10 min from CreatePortalAccessChallengeAction"]
    A3["Code useless after expiry or used_at set"]
  end
  subgraph clock_b [B - Laravel portal session]
    B1["config session.lifetime default 120 min idle"]
    B2["Invalidated on PortalLogoutController"]
  end
  subgraph clock_c [C - Booking verified session in token]
    C1["phone_verification.session_ttl_minutes default 30"]
    C2["email_verification.session_ttl_minutes default 30"]
    C3["verified_at in authority session slice inside identity_token"]
  end
  subgraph clock_d [D - Portal adoption eligibility]
    D1["portal_access_proof.verified_at within adoption TTL"]
    D2["Recommend: min C, cap since challenge.used_at e.g. 30 min"]
    D3["Must not exceed freshness implied by consumed challenge"]
  end
  A3 -->|"login succeeds"| B1
  B1 --> D1
  A3 --> D3
  C1 --> D1
```

| Clock | What expires | Customer experience |
|-------|--------------|---------------------|
| **A — Challenge OTP** | `PortalAccessChallenge` code entry window (~10 minutes). | Cannot complete portal login; must request new portal code. |
| **B — Portal session** | Idle Laravel session (~120 minutes default) + explicit logout. | No `auth:portal`; adoption impossible; normal booking OTP. |
| **C — Verified booking slice** | Timestamp inside token’s authority session blob (~30 minutes from adopt or `check`). | `BookingIdentity::verified()` returns null; UI shows verify step even if token ciphertext present. |
| **D — Adoption eligibility** | How long after portal OTP verify the shop will **mint** new booking rows without SMS. | `GET /book` stops adopting; customer gets normal OTP (may still be portal-logged-in). |

**Rule:** `D` MUST be **≤** `C` for adopted proofs. `D` SHOULD also be bounded by time since `challenge.used_at` (even if B is still valid) to prevent “logged in yesterday, book without SMS today.”

**Non-goal:** Extending B automatically extends A; they are independent by design.

---

## 6. Bounded proof lifetimes

| Proof layer | Bound | Enforcement |
|-------------|-------|-------------|
| Portal challenge | `expires_at`, single `used_at` | Existing portal verify |
| Adopted `PhoneVerification` / `EmailVerification` | Inherit authority session TTL in token slice | `verifiedPhone()` / `verifiedEmail()` timestamp checks |
| `verification_id` consumable row | Until `consumed_at` set or row deleted | `proofUnused()` |
| `identity_token` ciphertext | Effective lifetime = min(session slice TTL, unused verification row) | `BookingIdentity::verified()` |
| Portal adoption mint window | Configurable cap aligned with §5 | `PortalBookingIdentityAdoption` returns null when expired |

**Product case — second booking in same portal visit:** After first submit consumes proof, next `GET /book` may adopt again **only while D valid**, minting a **new** verification row (still no SMS). If D expired, customer completes normal booking OTP while optionally still portal-authenticated.

---

## 7. Already-issued `identity_token` after logout / revocation / session expiry

Booking intentionally carries proof outside Laravel session (iframe compatibility). Therefore:

| Event | Portal session | Already-minted `identity_token` in browser | Expected behavior |
|-------|----------------|---------------------------------------------|-------------------|
| **Logout** (`PortalLogoutController`) | Invalidated | May still be posted | **Mint:** no new adoption. **Submit:** If `verified()` still valid (C) and row unconsumed, submit may succeed (same as guest who verified then closed laptop) — contact must match proof. **Recognition:** Only via `verified()` + `BookingRecognition`; no portal-only shortcuts. |
| **Session idle expiry** | Gone | Token may remain | Same as logout for mint; verify step if C expired. |
| **Adoption window D expired** | May exist | Token may exist | `verified()` null when slice TTL exceeded; customer re-OTPs. |
| **Portal proof cleared / tampered** | Active | Old token | Do not refresh token server-side on every request without gates; next full page `GET /book` replaces token when adoption succeeds. |
| **Verification consumed** | Active | Same token | Second submit fails; refresh via `GET /book` (re-adopt or OTP). |

**Security posture:** Logout MUST clear `portal_access_proof` and invalidate session. Logout MUST NOT be treated as revoking consumed appointments. For **unconsumed** tokens after logout, acceptable outcomes are:

1. **Strict (recommended for recognition):** At `GET /book` after logout, server renders unverified state even if client resubmits old token (controller ignores client token when no portal adoption and forces empty store unless valid `check` path).  
2. **Lenient for submit-only:** Allow submit until C expires if contact matches (parity with non-portal OTP).

Phase 1B tests MUST assert at minimum: **after logout, adoption does not run** and **saved vehicles are not shown** unless `verified()` passes recognition rules without portal auth.

---

## 8. Atomic single-use proof spending

Existing authorities already enforce atomic consume:

- `PhoneVerificationAuthority::consumeVerifiedSession` updates `consumed_at` with `=== 1` row count.
- `LeadPhoneVerification::proofUnused` requires `consumed_at` null.
- `BookingIdentity::proofFor` copies store before spend so validation failures do not burn proof.

**Portal adoption MUST NOT weaken this.**

| Scenario | Expected |
|----------|----------|
| Double `POST /book/store` with same token | One succeeds; second fails validation / consume |
| Parallel submits | At most one `consumed_at` update |
| Adopted row same as OTP row | Same consume path |

Tests: concurrent or rapid sequential submit (matrix §13.4).

---

## 9. Prevent unbounded proof issuance (repeated `GET /book`)

Risk: Each page load mints a fresh `PhoneVerification` row without SMS, flooding DB and allowing harvest of many unconsumed proofs while portal session + D valid.

**Mandatory controls:**

| Control | Description |
|---------|-------------|
| **Idempotent adoption per portal proof generation** | Session key tracks `portal_access_proof.adoption_generation` or reuse last `verification_id` while unconsumed + same binding |
| **Cap new rows per portal proof** | e.g. at most one active unconsumed adopted row per `challenge_id` / proof blob |
| **Rate limit** | Per-session and/or per-customer throttle on adoption mint (align with `PublicBookingController::LIMITER` spirit) |
| **No notification** | Adopt path never calls `issue()` send |

On repeat `GET /book` with live portal proof:

- If current adopted `verification_id` still `proofUnused()` and binding matches → **return token referencing existing row** (new ciphertext ok, same id).
- If consumed → allow mint **one** new row only if D valid and counters allow.

---

## 10. Prevent identity-bearing responses from being cached or leaked

| Surface | Requirement |
|---------|-------------|
| `GET /book` HTML | `Cache-Control: no-store, private` (existing `PublicBookingController::render`) |
| `POST /book/verify` JSON | `no-store`; responses include `identity_token` only |
| `POST /book/store` / availability | `no-store` on JSON with customer/vehicle data |
| Shared caches / CDN | Must not cache personalized booking HTML or verify responses |
| **Adoption path** | Same headers; verified prefill, vehicles, recommendations treated as sensitive |
| Error pages | No leaking whether adoption almost succeeded |

**Embed static assets** (`embed.js`, CSS) may remain cacheable — they must not embed tenant customer PII.

**Logging:** No plaintext destinations in public logs beyond existing hygiene; adoption audit logs server-side only.

---

## 11. Recognition ownership and ambiguous-match protection

Preserve existing `BookingRecognition` contract:

- Exactly **one** customer for verified phone/email → recognized.
- Zero → unknown (no vehicles).
- Multiple → **ambiguous** (no customer, no vehicles).

**Portal-specific guard (mandatory):** After adoption mint, if `auth('portal')->check()` and `recognition.customerId() !== auth('portal')->id()`:

- Treat adoption as **failed** (log security event).
- Do not render foreign vehicles/contact.
- Fall back to normal OTP or unverified state.

This catches data-quality edge cases without expanding disclosure to ambiguous matches.

Vehicle eligibility on submit remains unchanged (owned vehicles only, etc.).

---

## 12. Third-party embed: preserve normal OTP

| Context | `embed` param | Portal cookie (typical) | Adoption |
|---------|---------------|-------------------------|----------|
| Portal → full page `/book` | false / absent | First-party | **Yes** if gates pass |
| Cold `/book` | false | None | No |
| Website popup / external iframe | `embed=1` | Third-party blocked | **No** — full `verify` send/check |
| Portal session + `embed=1` | true | May exist but policy skips | **No** |

No cross-origin cookie handoff. Document for support: embed users always complete booking OTP regardless of portal login on another tab.

---

## 13. Verified contact change → new verification

Unchanged Booking 2.0 rules, explicitly reaffirmed for #144:

| Action | Result |
|--------|--------|
| Portal adopted phone X; customer keeps X on form | Proceed |
| Adopted phone X; customer edits to Y | UI re-verify; `check` required for Y; submit rejected until new proof |
| Switch channel phone → email | New `check` for email |
| Portal email path symmetric | Same |

Adoption seeds **only** the portal-verified destination for the portal-verified channel. It does not grant cross-channel trust.

---

## 14. Threat model (expanded)

| Threat | Mitigation | Matrix refs |
|--------|------------|-------------|
| Cross-tenant token replay | `_shop` binding in `BookingIdentity::decode` | T-01 |
| Cross-customer portal session + proof mismatch | customer_id triple-check | T-02, T-03 |
| Session fixation | `session()->regenerate()` on portal verify | T-04 |
| Staff impersonation → free customer proof | STAFF_ACTOR exclusion | T-05 |
| Phone-only / parameter spoofing | No adoption from request params | T-06 |
| Account enumeration via adoption | Adoption requires existing portal session | T-07 |
| Stolen `identity_token` | Short C TTL + single consume | T-08, T-09 |
| Replay old portal login | D + challenge `used_at` cap | T-10 |
| DB flood via refresh | Issuance idempotency + caps | T-11 |
| CDN/cache leak of PII HTML | no-store headers | T-12 |
| Ambiguous customer records | BookingRecognition + portal id guard | T-13 |
| Embed bypass | embed gate | T-14 |
| Duplicate SMS cost | Adoption + verify send no-op | T-15 |

---

## 15. Full regression matrix

Legend: **Core** = `tests/Feature/Operations/Portal/` + booking routes enabled; **Shop** = ark-shop booking tests where applicable. Use fakes for SMS/email (existing portal + phone verification test patterns).

### 15.1 Binding and authentication

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| B-01 | Happy path SMS portal → book | Customer with phone; portal SMS OTP; same session `GET /book` | `verified()` state in HTML/JSON bootstrap; `identity_token` present; **zero** second `issue()` SMS; vehicles when recognized |
| B-02 | Happy path email portal → book | Portal email OTP | Email channel verified; prefill; submit consumes adopted row |
| B-03 | Guest cold `/book` | No portal session | Unverified; first verify send uses normal path |
| B-04 | Tenant binding | Two tenants A/B | Token from A shop key invalid on B (`decode` empty) |
| B-05 | `portal_access_proof.customer_id` tamper | Mutate session proof | Adoption fails; OTP required |
| B-06 | Challenge row deleted | Delete consumed challenge | Adoption fails closed |
| B-07 | Challenge `used_at` null | Never verified challenge id in proof | Adoption fails |
| B-08 | Destination mismatch vs customer | Proof destination ≠ customer contact for channel | Adoption fails |
| B-09 | Wrong channel mapping | Email challenge | Must not set phone authority slice |
| B-10 | No `auth:portal` with proof blob | Proof without login | Adoption fails |

### 15.2 Staff impersonation

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| S-01 | Staff portal login | `RepairOrderPortalSessionController` | No `portal_access_proof`; `GET /book` no adoption |
| S-02 | Staff then customer login | Staff logout/login customer path | Proof written only on customer OTP path |
| S-03 | Customer proof then staff takeover | Staff session middleware | Proof cleared; adoption denied |

### 15.3 TTL and session clocks (§5)

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| L-01 | Portal session expired | Flush session after login | No adoption; OTP |
| L-02 | Logout | `PortalLogoutController` | Session invalidated; no adoption; see L-06 |
| L-03 | `portal_access_proof.verified_at` beyond D | Backdate proof timestamp | Adoption null |
| L-04 | Challenge `used_at` beyond cap | Backdate used_at | Adoption null even if portal logged in |
| L-05 | Token slice beyond C | Backdate `verified_at` in authority slice | `verified()` null; verify UI |
| L-06 | Logout with token in form field | Logout then `GET /book` with old token | No vehicles; no adoption; strict rendering per §7 |
| L-07 | Portal logged in, D expired | Idle past adoption window | Normal booking OTP; no SMS if customer completes verify send separately under rate limits |
| L-08 | Challenge OTP expired before verify | `expires_at` past | Cannot login; no adoption path |

### 15.4 Consumption, reuse, concurrency

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| C-01 | Successful submit consumes proof | Complete booking after adoption | `consumed_at` set; duplicate submit fails |
| C-02 | Second booking same portal visit | Submit; `GET /book` again within D | New adopted row OR reused policy per §9; **no** SMS |
| C-03 | Second booking after D expired | Submit; wait D | OTP required |
| C-04 | Parallel double submit | Two concurrent POST store | One succeeds; one fails consume/validation |
| C-05 | `proofUnused` after consume | Same token POST | Fails |

### 15.5 Issuance flooding (§9)

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| I-01 | 10× `GET /book` same session | Rapid reload | Row count bounded (≤1 unconsumed per policy + cap) |
| I-02 | After consume reload | Each successful submit + GET | New row only when needed; respects cap |
| I-03 | Adoption does not call SMS transport | Spy on notification | Zero sends on adoption |

### 15.6 Verify API and duplicate send

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| V-01 | Adopted page `intent=send` same contact | POST verify send | No `issue()` if hardening enabled |
| V-02 | Adopted page `intent=check` wrong code | POST verify | Error; proof unchanged |
| V-03 | Unauthenticated verify API | No portal | Existing rate limits unchanged |
| V-04 | Third-party embed verify | `embed=1` | Normal send/check |

### 15.7 Contact change

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| M-01 | Change phone after SMS adoption | Edit form phone | Submit blocked until new check |
| M-02 | Change email after email adoption | Edit email | Same |
| M-03 | Switch phone → email | Change channel | Requires email check |

### 15.8 Recognition and disclosure

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| R-01 | Recognized customer vehicles | Single match | Vehicles list matches portal customer |
| R-02 | Unknown customer | Verified phone not on file | No vehicles; no PII leak |
| R-03 | Ambiguous match | Two customers same phone (if constructible) | `AMBIGUOUS`; no vehicles |
| R-04 | Portal id ≠ recognition id | Synthetic mismatch | Adoption aborted; fallback OTP/unverified |
| R-05 | Ambiguous + portal guard | Combined | No foreign vehicles |

### 15.9 Embed and surface routing

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| E-01 | `GET /book?embed=1` with portal session | embed true | No adoption |
| E-02 | `return=/book` intended URL | Guest access → verify → redirect | Adoption on landing full page |
| E-03 | Cross-shop hostname redirect | `RedirectCrossSurfaceRequests` | Session coherency documented; adoption only when session valid on book host |

### 15.10 Cache and transport hygiene (§10)

| ID | Scenario | Setup | Assert |
|----|----------|--------|--------|
| H-01 | `GET /book` verified response headers | Adopted render | `Cache-Control` contains `no-store` |
| H-02 | Verify JSON headers | POST verify | `no-store` |
| H-03 | Store JSON headers | POST store success/fail | `no-store` |

### 15.11 Issue #144 acceptance mapping

| Acceptance criterion (issue) | Matrix IDs |
|------------------------------|------------|
| No second SMS same identity after portal login | B-01, B-02, I-03, V-01 |
| Saved vehicles / verified details | B-01, R-01 |
| Guests unchanged | B-03 |
| Expired/revoked portal | L-01, L-02, L-06, L-07 |
| Changed contact re-verify | M-01–M-03 |
| No cross-tenant / enumeration / fixation | B-04, T-07, L-04, B-05 |
| Same-site vs embed documented | E-01, E-02, §12 |
| Regression tests | §15 entire |
| Avoid duplicate SMS | V-01, I-03 |

---

## 16. Implementation checklist (security gates)

Before merge, reviewers confirm:

- [ ] `portal_access_proof` written only in `PortalAccessVerifyController` success path (not staff).
- [ ] `PortalBookingIdentityAdoption` enforces §2–§5, §9, §11 in one service (fail closed).
- [ ] Authority `adoptPortalVerification*` creates verified, unconsumed row with `verification_id`.
- [ ] `PublicBookingController::show` calls adoption only when `! embed`.
- [ ] Recognition mismatch guard logs and aborts adoption.
- [ ] Repeat GET bounded per §9.
- [ ] Headers unchanged or strengthened for adoption renders.
- [ ] Full matrix §15 green in Core feature tests (+ Shop if wired).

---

## 17. References

| Area | Path |
|------|------|
| Phase 1A proposal | `review-artifacts/book-apt-phase-1a-2026-12-04/portal-144/PORTAL_VERIFICATION_REUSE_PROPOSAL.md` |
| Issue text | `review-artifacts/book-apt-phase-1a-2026-12-04/portal-144/CORE_144_ISSUE.md` |
| Phase 1B design readiness | `review-artifacts/book-apt-phase-1b-2026-12-04/design-refs/phase-1b-design.md` |
| Portal verify | `app/Ark/Operations/Portal/PortalAccessVerifyController.php` |
| Portal challenge TTL | `app/Ark/Operations/Portal/CreatePortalAccessChallengeAction.php` |
| Staff actor key | `app/Ark/Operations/Portal/RepairOrderPortalSessionController.php` |
| Phone authority consume | `app/Ark/Operations/PhoneVerification/PhoneVerificationAuthority.php` |
| `proofUnused` | `app/Ark/Operations/Leads/Public/LeadPhoneVerification.php` |
| Recognition | `app/Ark/Operations/Booking/BookingRecognition.php` |
| Booking identity | `ark-stancl/packages/ark-shop/src/Booking/BookingIdentity.php` |
| Public booking HTTP | `ark-stancl/packages/ark-shop/src/Booking/Http/PublicBookingController.php` |
| Portal tests patterns | `tests/Feature/Operations/Portal/PortalAccessTest.php`, `PortalVehicleRecordsBridgeTest.php` |

---

## Document history

| Date | Change |
|------|--------|
| 2026-12-04 | Phase 1B expanded security review + full regression matrix |