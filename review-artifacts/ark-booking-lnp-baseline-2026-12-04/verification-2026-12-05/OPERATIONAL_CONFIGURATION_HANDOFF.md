# LugsNPlugs — ARK Booking operational configuration handoff

**Tenant:** `5a2384d9-0669-46eb-b747-2b851cb46262`  
**Read-only snapshot:** 2026-12-05 (production)  
**Catalog fingerprint (cutover):** `48be5de1a9f60daa391651aed16615404b7f4d3c7013268733e70de8ac234a21` (4 services; unchanged by cutover)  
**Raw dump:** `production-2026-12-05/lnp-booking-config-readonly.json`

This handoff does **not** change production. The synthetic review catalog was **not** published.

---

## Staff entry points

| Task | Path |
|--|--|
| Edit services, questions, branding, embed | `/app/booking-builder` |
| Online request windows, horizon, notice, closed dates | `/app/settings/booking` |
| Review incoming requests | `/app/appointments` |

Public surfaces (already live): `/book`, website launcher → booking pop-up.

---

## Current booking policy (saas_booking_settings)

| Setting | Live value |
|--|--|
| Enabled | Yes |
| Title | Request an appointment |
| Intake mode | `service_first` |
| Instant confirmation | Off (request flow) — submit label “Send appointment request” |
| Max vehicles | 1 |
| Show durations on cards | No |
| Offer “Something else / describe” | Yes |
| Offer recommendations | Yes |
| Card columns | 2 |
| Background | none |
| Floating button | Off |
| Fields | VIN on · email optional · concern required · vehicle required · drivability on · contact preference on |
| Concern chips | Check Engine Light, Diagnostics, Strange Noise, Brakes, A/C, Maintenance, Electrical, Suspension / Steering, Pre-Purchase Inspection |
| Shop instructions | Request does **not** confirm; shop will text/call to confirm drop-off; call out unsafe-to-drive / tow |

---

## Four-service production catalog

All four are **public**, **shop** location, **requires approval**, not archived.

| # | Service | Duration | Labor hours | Stage options (service details) |
|--|--|--|--|--|
| 1 | Diagnosis: something is wrong | 60 min | 1.00 | None configured |
| 2 | Brakes | 90 min | 1.50 | Front · Rear · Both · Not sure (details required) |
| 3 | Maintenance | 60 min | 1.00 | Oil change · Fluid service · Scheduled maintenance · Tune-up |
| 4 | Pre-purchase inspection | 90 min | 1.50 | None configured |

Public `/book` also shows the built-in “Something else / I'm not sure” describe path (`offer_describe`).

---

## Conditional questions

| # | Question | Type | Required | Applies to |
|--|--|--|--|--|
| 1 | Will you wait or drop it off? | choice: Drop off / Wait at the shop | Yes | All services |
| 2 | Has another shop already looked at it? | yes/no | No | Diagnosis only (`service_ids: [1]`) |

---

## Approval requirements

Every catalog service has `requires_approval = true`. Combined with request-mode booking (not instant confirmation), public submit creates an **appointment request** for staff — it does not auto-book a confirmed appointment.

---

## Availability and capacity

### Appointment request availability (`shop_settings.appointment_request_availability`)

| Rule | Live value |
|--|--|
| Weekdays accepting requests | Mon–Fri on · Sat/Sun off |
| Horizon | 14 days |
| Minimum notice | 1 day |
| Morning window | 09:00–12:00 enabled |
| Afternoon window | 12:00–16:00 enabled |
| Flexible time of day | Enabled |
| Latest arrival cap | Not set |

Date overrides exist in `appointment_request_exceptions` (mostly historical disable days in Sep–Nov 2026). Manage new closed days from Booking Settings / Schedule request-availability controls — do not edit the database by hand.

### Schedule capacity (shop settings)

| Setting | Live value |
|--|--|
| Appointments enabled | Yes |
| Slot minutes | 30 |
| Capacity basis | technicians |
| Scheduling target | 80% |
| Capacity enforcement | warn |
| `scheduling_hours` | null (falls back to business hours / Core defaults) |
| `online_booking` JSON | null (product uses SaaS booking settings + request availability above) |

---

## How to safely change services (owner)

Work only in **Booking Builder** (`/app/booking-builder`). Prefer small edits over templates that rewrite the whole catalog.

1. **Add** — Services tab → add service → set name, description, duration, approval, location, optional stage choices → save. Confirm it appears on `/book` or the website pop-up.
2. **Edit** — Open the service → change copy, duration, stages, or approval → save. Avoid deleting a service customers may still have in a draft flow; archive instead when available.
3. **Reorder** — Use the Builder move/up-down controls (`position`). Public order follows position.
4. **Questions** — Questions tab → add/edit; use service targeting for conditional questions (like “already looked at” → Diagnosis only).
5. **Publish / visibility** — Keep `is_public` for customer-facing services. Do not apply a starter/template that replaces this four-service catalog unless you intentionally want a reset.
6. **Scheduling policy** — Change request windows, horizon, notice, and closed dates in **Booking Settings**, not by inventing a second calendar.
7. **Verify** — After changes: open `/book` and the website launcher pop-up; confirm labels, stages, and that submit still creates a request (no live customer test required for catalog-only edits).

**Do not** publish the synthetic LugsNPlugs review catalog. **Do not** re-run website starters.

---

## Next owner action

Sign in → open Booking Builder → walk Services / Questions / Branding → open Booking Settings → spot-check Appointment Requests inbox. Accept the live production catalog and policy as the baseline for any future edits.
