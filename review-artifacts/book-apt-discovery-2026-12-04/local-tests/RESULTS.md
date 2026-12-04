# Local test results (discovery)

Collected: 2026-12-04 (local Herd; synthetic PublicDemo only).

## Core (`ark-core`)

Filter: `OnlineBookingTest|BookingRecognitionTest|AppointmentServiceLocationTest|AppointmentRequestAvailabilityTest`

- **PASS** — 36 tests, 252 assertions

## Stancl / ARK Shop (`ark-wt/ark-stancl-demo-comms`)

- `ShopBookingTest` — **PASS** (1 test, 24 assertions)
- `BookAppointmentProductTest` — **9 failures** in this worktree (HTTP 422 on submit helpers posting to `*.ark-stancl.test` while the linked app serves `*.ark-demo-local.test`). Treated as **environment/pin drift**, not a confirmed product regression, pending re-run on a matching stancl.test harness.

## Manual synthetic journeys (PublicDemo `demo.ark-demo-local.test`)

| Journey | Result |
| --- | --- |
| New customer shop request (desktop) | Created `appointment_requests` id=1 + lead; receipt `/book/received/08aa7559-…` |
| New customer shop request (mobile viewport) | Created id=2 + lead; receipt `ba11c908-…` |
| Existing customer recognition | “Welcome back, Synthia!” after verify of `5550101234`; vehicles step shown |
| Mobile on-site request | Created id=3; `location_mode=customer_site`; address `123 Demo Lane, Denver, 80202` |
| Schedule Online requests waiting | All three pending requests listed with Pick a time / Decline |
| Pick a time (mobile request) | Prefills name, phone, vehicle note, service address fields |
| Lead → Check-In intake | First=`Morgan`, Last=`Mobile`, Phone=`(555) 010-8888` (#317 path working) |
| Core standalone lead form (`demo-auto.test/book`) | Renders “Request an appointment” lead form (not Shop Book APT) |

## Local setup notes for discovery only

- Applied `general_repair` Book Service Builder template on PublicDemo (catalog was empty).
- Added one mobile catalog service and Denver ZIP service area for on-site exercise.
- No production hosts touched; no real SMS/email (PublicDemo shows codes on screen).
