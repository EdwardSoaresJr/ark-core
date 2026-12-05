# Core Leads baseline comparison

**Date:** 2026-12-05  
**Worktree:** `/Users/edwardsoares/Herd/ark-wt/arkcore_booking_clean`  
**Branch:** `feat/book-apt-owner-ux-2026-12-05`  
**Preserved green tip:** `2603f4096b564f9df9caf69b3787b3ab296d058e` (HEAD matches; uncommitted 1-line CTA label in `app/Ark/Customer/CustomerSurfaceNavigation.php` only)  
**OnlineBooking-fix parent (reference):** `0168489091f713ae7ba21cc8c6aac48194e93171`

## Commands

```bash
cd /Users/edwardsoares/Herd/ark-wt/arkcore_booking_clean

# Baseline / HEAD (clean tree; CTA change stashed for baseline run)
git stash push -m temp -- app/Ark/Customer/CustomerSurfaceNavigation.php  # optional
./vendor/bin/pest tests/Feature/Leads --log-junit /tmp/leads-baseline.xml
# exit 2

# Current working tree (with owner UX CTA change)
./vendor/bin/pest tests/Feature/Leads --log-junit /tmp/leads-head-wip.xml
# exit 0 (Pest JSON still reports failures; JUnit identical to baseline)

# Parent of OnlineBooking fix (detached checkout, then restore branch + stash)
git checkout --detach 0168489091f713ae7ba21cc8c6aac48194e93171
./vendor/bin/pest tests/Feature/Leads --log-junit /tmp/leads-parent-01684890.xml
# exit 2
git checkout feat/book-apt-owner-ux-2026-12-05

# Booking matrix spot-check (not Leads)
./vendor/bin/pest tests/Feature/Booking/OnlineBookingTest.php --log-junit /tmp/leads-booking-online.xml
# exit 0
```

JUnit copies: `leads-baseline-2603f409.xml`, `leads-parent-01684890.xml` (this directory).

## Counts

| Run | Commit | Exit | Tests | Passed | Failures | Errors |
|-----|--------|------|-------|--------|----------|--------|
| Baseline / HEAD | `2603f409` | **2** | 70 | 63 | 5 | 2 |
| HEAD + CTA WIP | `2603f409` + dirty | 0* | 70 | 63 | 5 | 2 |
| Parent (pre–OnlineBooking fix) | `01684890` | **2** | 70 | 63 | 5 | 2 |

\*Shell exit 0 on WIP run; JUnit still records the same 7 failing/errored cases.

**Baseline-identical:** Yes — same seven test names on `2603f409`, `01684890`, and dirty HEAD. No new Leads failures vs the preserved green tip.

## Failing / errored tests

| Test | Kind | Symptom |
|------|------|---------|
| `LeadIndexTimelineTest` :: lead-linked inbox context shows check in and disposal actions | failure | HTML assertion (staff inbox / disposal actions) |
| `LeadThanksProjectionTest` :: lead thanks projection personalizes request summary | **error** | `Class "App\Ark\Operations\Leads\Public\LeadThanksProjection" not found` |
| `LeadThanksProjectionTest` :: appointment request thanks projection does not imply a scheduled appointment | **error** | same missing class |
| `LeadThanksProjectionTest` :: lead thanks page shows personalized onboarding after submit | failure | POST redirects to thanks, then **404** on `GET public.leads.thanks` |
| `LeadThanksProjectionTest` :: direct thanks page visit without lead shows generic onboarding | failure | **404** on `GET public.leads.thanks` |
| `WebsiteLeadConfirmationTest` :: website lead sends sms confirmation | failure | expected outbound SMS `ConversationMessage` is null |
| `WebsiteLeadInterruptTest` :: uncontacted website lead escalates to advisor phones after delay | failure | expected 1 escalation, got 0 |

Listed in `.github/regression-known-failures.txt` (issue #147 baseline drift).

## LeadThanksProjection and SMS paths — booking relevance

**LeadThanksProjection (missing class + thanks 404)**

- Targets legacy Core **public website** lead flow: `POST public.leads.store` → `public.leads.thanks` (`PublicWebsiteController::thanks`), not ARK Booking 2.0 routes.
- The appointment-request projection case uses `PublicAppointmentRequest` metadata (`public_surface.page = book`, `variant = appointment_request`) — legacy “request appointment” copy on the **website book surface**, not SaaS `ShopBooking` / hosted acknowledgment UI.
- `2603f409` only changes `OnlineBookingTest` schedule assertion text (always-visible “requests” copy); it does not touch leads thanks routes or projection.

**SMS confirmation / interrupt**

- `WebsiteLeadConfirmationTest` exercises `LeadRecorder::recordWebsiteSubmission` + `SendWebsiteLeadConfirmationAction` (website lead auto-reply via Core/comms bindings).
- `WebsiteLeadInterruptTest` escalation is advisor-phone interrupt for **uncontacted website leads**, not customer booking submission.

**Leads suite — booking-adjacent tests that pass on baseline**

- `AppointmentRequestConversionTest` (5/5): GA4/Ads measurement for verified appointment **requests** — all green on `2603f409` and `01684890`.
- No `ShopBooking` / `BookAppointment` tests exist under `tests/Feature/Leads` in this worktree.

**Separate booking verification**

- `tests/Feature/Booking/OnlineBookingTest.php`: **27/27 passed**, exit **0** on `2603f409`.

## Booking regression on current HEAD?

**None identified.** HEAD equals the green tip; Leads failure set is unchanged from `01684890` and unchanged with the owner UX CTA edit. No code fix applied (per scope: do not rewrite Leads; no booking-only regression).

## Disposition

Core Leads suite failures are **pre-existing on the preserved green checkpoint** and **not introduced** by the OnlineBooking fix commit or current owner-UX work. Safe to treat as documented baseline drift for ARK Booking release gating; Booking 2.0 submission / acknowledgment paths are not blocked by these seven cases.