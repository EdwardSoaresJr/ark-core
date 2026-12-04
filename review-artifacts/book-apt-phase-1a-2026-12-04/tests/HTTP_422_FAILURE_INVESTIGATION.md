# BookAppointmentProductTest — nine HTTP 422 failures (Phase 1A)

**Date:** 2026-12-04  
**Repositories:** `ark-stancl` (ARK Shop + SaaS harness), Core pin used for green baseline `fb602981e59fa30a010aa26acd57b7ada10c7b3d`  
**Initial suspicion (discovery):** harness/host related — **disproved as the primary cause.**

## Summary verdict

The nine failures were **not** a tenant-host mismatch. They were caused by **test-fixture drift after Core #290 outbound-mail cutover**, plus two secondary harness gaps (**mail_send kill switch**, **race-process clock**). After local harness corrections (no production validation weakened), **BookAppointmentProductTest is green: 16/16, 381 assertions**.

| # | Area | Responsible | Fixed locally? |
| --- | --- | --- | --- |
| 1–N | Identity email “cannot send code / email not ready” | Test fixture (`connectBookingEmail`) | Yes |
| — | Acknowledgment vs identity mail counting | Test fixture | Yes |
| — | `shopMailFails` blocking proveEmail | Test fixture | Yes |
| — | Concurrent race `preferred_date` all refused | Test harness (`travel: false` + child clock) | Yes |
| — | HostedShopMailClient ignoring `mail_send` | Product (SaaS mail client) — small hardening | Yes (local patch; not merged) |

## Reproduction commands

```bash
cd /Users/edwardsoares/Herd/ark-stancl
./vendor/bin/phpunit --filter BookAppointmentProductTest
# Evidence logs under review-artifacts/book-apt-phase-1a-2026-12-04/tests/
```

Related Core filter (green):

```bash
cd /Users/edwardsoares/Herd/ark-core
./vendor/bin/pest --filter 'OnlineBooking|AppointmentRequest|BookingRecognition|service.?address|ServiceAddress|tenant.?isolation|VerifiedCustomer'
# Result: 56 passed / 56
```

## Root-cause chain

### A. Fixture: `connectBookingEmail` after Core #290

Booking identity codes now travel:

`CustomerOutboundMail` → `OutboundTransactionalMail` → `App\Ark\Mail\ArkMailClient` (`HostedShopMailClient` on SaaS).

The product test still mocked Platform `ManagedMailGate` / `ArkMailClient`, but **`ShopMailClient::isConfigured()` was not forced true**, so `emailReady()` was false and `/book/verify` returned **HTTP 422** (“cannot send code” / email not ready).

**Owner:** test configuration (SaaS).  
**Correction:** fixture reports `isConfigured(): true`, sets `services.ark_platform.mail_send=true`, and records identity envelopes for `emailCode()`.

### B. Fixture: identity codes counted as acknowledgments

Identity and acknowledgment both use `ShopMailClient`. Counting every envelope as an ack broke “acknowledged once” assertions.

**Owner:** test configuration.  
**Correction:** split `booking.identity_code` into identity capture; acks only otherwise.

### C. Fixture: `shopMailFails` applied to identity sends

When the acknowledgment-failure phase set `shopMailFails`, subsequent `proveEmail()` failed with **Mail provider unavailable** (422 path).

**Owner:** test configuration.  
**Correction:** fail only non-identity (acknowledgment) sends.

### D. Race harness: November dates without frozen clock

`test_concurrent_submissions_holding_one_proof_make_one_booking` used `travel: false` while preferred dates were hard-coded to **2026-11-10…**. On wall clock **2026-12-04**, Core availability refuses those days → all children return `preferred_date` errors.

Child PHP processes also do not inherit parent `Carbon::setTestNow()`.

**Owner:** test harness.  
**Correction:** enable `bookingShop` travelTo; pass ISO frozen time into `tests/Support/booking-race.php` and `Carbon::setTestNow` in the child.

### E. Product gap (small): `HostedShopMailClient::isConfigured`

With `ARK_SAAS_MAIL_DELIVERY=record`, `LocalShop::connected('mail')` can be true even when `services.ark_platform.mail_send` is false. Identity readiness then disagreed with `HostedMailGate::sendEnabled`.

**Owner:** SaaS product (`packages/ark-shop/src/Mail/HostedShopMailClient.php`).  
**Proposed smallest correction:** honor `mail_send` in `isConfigured()` (local patch applied; **not merged / not deployed**).

## Per-failure style record (representative)

Exact original nine names match the discovery 422 set (verify/submit paths). After fixture fix, failures collapsed to race + acknowledgment; after harness fixes, suite green.

### Representative — verify / send code

- **Expected:** HTTP 200; demo/email code recorded.  
- **Actual (before):** HTTP 422; email not ready / cannot send code.  
- **Root cause:** Fixture A.  
- **Responsibility:** Test configuration.

### Representative — concurrent race

- **Expected:** one success among five proofs; refusals on verification/contact keys.  
- **Actual (before):** five `preferred_date` errors.  
- **Root cause:** Harness D.  
- **Responsibility:** Test harness.

### Representative — acknowledgment once / delivery failure

- **Expected:** one ack; then failed ack retries without blocking booking; proveEmail still works for next customer.  
- **Actual (before):** wrong ack counts and/or 422 on proveEmail when `shopMailFails` set.  
- **Root cause:** Fixture B + C.  
- **Responsibility:** Test configuration.

## Final local results (Phase 1A)

| Suite | Result |
| --- | --- |
| `BookAppointmentProductTest` | **16/16 OK**, 381 assertions |
| Core booking-related Pest filter | **56/56 passed**, 403 assertions |
| Related SaaS filter `ShopBookingTest\|PublicDemoTest\|BookAppointment` | 20/21 — **1 unrelated failure** |

### Unrelated residual (not in original nine)

`ShopBookingTest::test_general_website_inquiries_persist_through_leads_without_booking` — missing `App\Ark\Website\Http\PublicWebsiteInquirySubmission` on the local Core pin. **Website inquiry path**, not Book APT product validation. Documented; not “fixed” by weakening booking security.

## Patches location (authorized local only)

Working tree on `/Users/edwardsoares/Herd/ark-stancl` (not merged):

- `tests/Feature/BookAppointmentProductTest.php`
- `tests/Support/booking-race.php`
- `packages/ark-shop/src/Mail/HostedShopMailClient.php`

**Stop condition honored:** no merge, no deploy, no production validation weakening.
