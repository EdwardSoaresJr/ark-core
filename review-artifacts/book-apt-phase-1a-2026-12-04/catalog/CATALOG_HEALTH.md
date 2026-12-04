# Book APT Phase 1A — Catalog Health Assessment

**Date:** 2026-12-04  
**Scope:** Read-only code and test review (no product changes)  
**Primary implementation:** `ark-stancl/packages/ark-shop` (Book Service Builder, `BookingTemplates`, public `/book`)  
**Scheduling contract:** `ark-core` (`BookingSettings`, `OnlineBooking`, Core Online Requests settings)

---

## 1. How booking catalogs are initialized

| Layer | What happens on a new hosted shop |
| --- | --- |
| **Database** | Migration `2026_11_23_000010_create_saas_booking_tables.php` creates empty `saas_booking_services`, `saas_booking_questions`, and optionally null `saas_booking_settings.settings`. No seed data in migration. |
| **Product settings** | `BookingProductSettings::current()` normalizes **in memory** when no row exists (`defaults()`): `enabled=true`, `intake_mode=service_first`, `offer_describe=true`, default `concern_choices`, etc. No DB write until the owner saves Builder settings. |
| **Services / questions** | **None** at signup. `BookAppointmentProductTest::bookingShop()` provisions scheduling only; tests create services explicitly or via templates. |
| **Owner actions** | Manual: add services in Builder; **Add starter services** (`POST …/services/starter` → `BookingTemplates::apply('general_repair', replace: false, settings: false, scheduling: false)`); or **Templates** tab with preview → confirm. |
| **Core** | `ark-core` does not own the SaaS service catalog. `BookingSurfaceServiceProvider` is a cutover guard only. Standalone Core `/book` is a separate lead form, not this catalog. |

**Conclusion:** Enabling online booking (`enabled=true` by default) does **not** imply a populated catalog. Empty catalogs are a normal initial state unless the owner seeds them.

---

## 2. Presets: `general_repair` and `mobile_mechanic`

Defined in `Ark\Saas\Booking\BookingTemplates::all()`. Also shipped in `ark-stancl-sites-settings` mirror package (same structure).

### `general_repair` — General repair shop

| Area | Value |
| --- | --- |
| **Summary** | Drop-off shop; maintenance, brakes, steering, diagnostics; **multi-service visits** (Core `visit_length`: drop-off = longest item). |
| **Form settings** | `service_first`, 2 columns, `show_durations=false`, `offer_describe=true`, `max_vehicles=1`, VIN + drivability + contact preference on. |
| **Scheduling (template default)** | `mode=request`, `visit_length=drop_off` |
| **Follow-up question** | “Will you wait or drop off?” — Drop off / Wait / Need a ride |

**Services** (all default `location_mode=shop` unless noted):

| Service | Description (card) | `duration_minutes` | `labor_hours` | Notes |
| --- | --- | ---: | ---: | --- |
| Oil change | Engine oil and filter | 60 | 0.5 | Stage 1: oil type (Conventional, Synthetic blend, Full synthetic, High mileage, Not sure) |
| Brakes | Brake inspection and repair | 90 | 1.5 | Stage 1: which brakes; Stage 2: symptoms + “Just an inspection” (30 min) + **Something else** (details required) |
| Steering and suspension | Alignment, tie rods, noises and ride | 90 | 1.5 | Stage 1 includes **Other** (details) |
| Diagnostics | CEL, warning lights, running problems | 60 | 1.0 | `requires_approval=true`; Stage 1 includes **Something else** (details) |
| Tires | Rotation, repair, replacement, balancing | 60 | 0.8 | Stage 1: service type |
| A/C and heating | Not blowing cold or hot | 60 | 1.0 | Stage 1: symptom |
| Scheduled maintenance | Factory-recommended service | 120 | 1.5 | No option stages |
| Inspection | Pre-purchase or safety inspection | 60 | 1.0 | Stage 1: inspection type |

### `mobile_mechanic` — Mobile mechanic

| Area | Value |
| --- | --- |
| **Summary** | Work at customer location; address + service area; multiple jobs **summed** for one technician. |
| **Form settings** | `service_first`, 2 columns, `offer_describe=true`, `max_vehicles=4`, same field defaults as general repair (no `show_durations` in template → normalization keeps default `false`). |
| **Scheduling (template default)** | `mode=request`, `visit_length=sequential` |
| **Follow-up questions** | Where will the vehicle be? (required choice); Power and room to work? (yes/no) |

**Services** (all `location_mode=mobile`):

| Service | Description | `duration_minutes` | `labor_hours` | `requires_approval` |
| --- | --- | ---: | ---: | :---: |
| Oil change at your location | We bring oil, filter, drain pan | 45 | 0.6 | |
| Battery test or replacement | No-start, slow crank, battery light | 45 | 0.5 | |
| Brakes at your location | Pads and rotors | 120 | 2.0 | |
| No-start diagnosis | Will not start or stalls | 60 | 1.0 | yes |
| Fleet maintenance | Several vehicles at your yard | 60 | 1.0 | yes |

**Other built-in templates (reference):** `specialty` (brakes/tires/transmission, `offer_describe=false`, shows durations), `quick` (`describe_first`, single “General appointment”).

---

## 3. Booking with no published services

| Question | Behavior (code + views) |
| --- | --- |
| **Can a shop enable booking with zero offered services?** | **Yes.** `enabled` defaults true; gating for the public form is `enabled` + not `BookingIntake::paused()` + at least one verification channel (SMS/email/demo), **not** catalog size. |
| **What do customers see?** | `PublicBookingController::render()` loads `BookingService::query()->offered()` (`is_public=true`, not archived). Empty list → services step shows **no service cards**; builder copy: “Without services, customers just describe the problem.” |
| **“Something else”** | In `booking/page.blade.php`: shown when `offer_describe` **or** `$services->isEmpty()`. So with an **empty offered catalog**, **Something else always appears** even if `offer_describe` is off. With services present and `offer_describe=false` (e.g. `specialty` template), customers must pick a listed service—no Something else card. |
| **Intake modes** | `describe_first`: concern step first (`concern_choices` chips + free text). `service_first`: catalog step then optional Something else when allowed. |
| **Submission** | `SubmitPublicBooking::validated()`: if selection is empty → error. If only describe path: `concern` required when describe-only (no services/recommendations). Message: “Tell us what you need.” when no offered services exist. |
| **All services hidden** | Active but `is_public=false` services are omitted from `offered()` → same UX as empty catalog for customers; Builder shows “Hidden from customers” badge. |

**Tests:** No dedicated “empty catalog” feature test; behavior is implied by view rules and `SubmitPublicBooking`. **Documented defect:** `review-artifacts/book-apt-discovery-2026-12-04/defects/FINDINGS.md` (#2). Template/replace behavior is covered in `BookAppointmentProductTest::test_templates_fill_the_builder_after_a_preview_and_change_rules_only_when_asked`.

---

## 4. Durations and location modes

### Visit length resolution (`BookingService`)

1. Stage 2 option `duration_minutes` if set  
2. Else stage 1 option  
3. Else service `duration_minutes` (15–480 in Builder)  
4. Labor hours: same precedence; else service `labor_hours` when no option times set  

Option-level times appear on cards only when `show_durations=true`.

### Multi-service visit total (Core)

`BookingSettings::visit_length`:

- **`drop_off`** — longest single item (`BookingContext`)  
- **`sequential`** — sum of items (mobile test: 60+15 = 75 minutes)

Configured in Core **Online Requests** (`operations.settings.booking`); Builder Templates tab can optionally apply template scheduling when owner checks “Also change my online request rules.”

### Location modes (`shop` | `mobile` | `either`)

- Set per service in Builder (`BookServiceBuilderController::validatedService`).  
- `BookingSelection::location()` enforces: **shop-only and mobile-only work cannot share one visit** (validation error on `services`).  
- Mobile/on-site: address fields required on submit; Core service-area ZIP checks apply (see mobile instant test in `BookAppointmentProductTest`).  
- `either`: customer chooses shop vs customer site in the wizard.

---

## 5. Replace flag and overwrite behavior

| Flag / option | Behavior |
| --- | --- |
| **`replace=false` (default)** | Preview lists **add** services/questions by **case-insensitive name**; existing rows **unchanged** (test: custom “Brakes” description kept). No archives. |
| **`replace=true`** | Archives **all** non-archived services and questions (`archived_at=now()`), then adds template services; archived rows remain in DB (test asserts `archived_at` count). |
| **`apply_settings`** | When checked: merges template form settings + sets `describe_service_id` for `quick` template. When unchecked: services/questions still added per replace rules; **template key** `settings.template` is still written on every apply (merge always includes `'template' => $key`). |
| **`apply_scheduling`** | **Unchecked by default** in UI copy; when unchecked, Core `BookingSettings` unchanged (test: general_repair apply with settings only leaves `VISIT_DROP_OFF`). |
| **`confirm`** | Required (`accepted`); POST without confirm does not apply (test). |
| **Preview** | GET `?tab=templates&template=…` only; **no DB writes**. |
| **New rows from template** | `is_public=true` automatically; existing name match skips create. |
| **`seedServices`** | `general_repair` add-only, no settings, no scheduling—minimal starter pack. |

**No silent overwrite today:** preview, explicit confirm checkbox, separate opt-in for settings and scheduling.

---

## 6. Recommended minimal catalog-health solution (Phase 1A)

Aligns with discovery gaps and owner constraints: **presets optional, no silent overwrite, no auto-publish for existing shops, no new commercial restrictions.**

| Priority | Recommendation | Rationale |
| ---: | --- | --- |
| **P0 — Visibility** | Builder **banner** when `enabled=true` and `BookingService::offered()->count()===0`: link to Services tab + “Add starter services” / Templates (copy already exists in empty state; extend to owners who have only hidden/archived services). | Prevents “broken” `/book` with only Something else without removing describe-only booking. |
| **P0 — Docs / ops** | Treat **offered** count (public + not archived) as the health metric, not `enabled`. | Matches `offered()` scope used on `/book`. |
| **P1 — Onboarding** | Keep **`seedServices`** and Templates as **opt-in**; do **not** auto-run templates on tenant create or migration for existing shops. | Matches current architecture and test expectations. |
| **P1 — Presets** | Optional fourth template or JSON import later for LugsNPlugs-specific catalog (see companion proposal); reuse existing preview/confirm/replace UX. | No new overwrite mechanics needed. |
| **P1 — Concern alignment** | When seeding or applying settings, sync `concern_choices` with service card intents (editable list in Branding tab—**replaces** whole list on save). | Improves describe/Something else path without forcing services. |
| **Defer** | Auto-enable `show_durations`, forced catalogs, or tying catalog to `BookingIntake` / entitlements. | Owner asked for no new commercial restrictions; intake pause is unrelated to catalog emptiness. |

**Out of scope for catalog health:** verification channels, SEO on `/book`, marketing chrome (separate Phase 1A tracks per discovery report).

---

## Evidence map

| Artifact | Path |
| --- | --- |
| Templates | `ark-stancl/packages/ark-shop/src/Booking/BookingTemplates.php` |
| Builder controller | `ark-stancl/packages/ark-shop/src/Booking/Http/BookServiceBuilderController.php` |
| Public render / offered scope | `ark-stancl/packages/ark-shop/src/Booking/Http/PublicBookingController.php`, `BookingService::scopeOffered` |
| Selection / location | `ark-stancl/packages/ark-shop/src/Booking/BookingSelection.php` |
| Validation | `ark-stancl/packages/ark-shop/src/Booking/SubmitPublicBooking.php` |
| Customer UI | `ark-stancl/packages/ark-shop/resources/views/booking/page.blade.php`, `booking/builder/index.blade.php` |
| Tests | `ark-stancl/tests/Feature/BookAppointmentProductTest.php` |
| Prior discovery | `ark-core/review-artifacts/book-apt-discovery-2026-12-04/` |

---

**Release:** Assessment only — no deployment artifact.