# Slice D — Attribution continuity (implementation evidence)

**Date:** 2026-12-06  
**Scope:** Core-only (D1 + D2). No Sites/theme. No production deploy from this work.  
**Proposal:** [08_SLICE_D_ATTRIBUTION_PROPOSAL.md](./08_SLICE_D_ATTRIBUTION_PROPOSAL.md) (on feature branches with Phase 2 artifacts)

---

## Deliverable

| Item | Value |
|--|--|
| **PR** | https://github.com/EdwardSoaresJr/ark-core/pull/345 |
| **Branch** | `feat/lnp-phase2-attribution-source-page-20261205` |
| **Commit** | `25780c01c6499cafd0876a5026e1d710cb4945c4` — Persist booking source_page on leads for staff attribution. |
| **Base** | `6aeb564466ec8973be92b85044754f25dd5bab44` (`origin/main` at cut) |
| **Worktree** | `/Users/edwardsoares/Herd/ark-wt/lnp-phase2-attribution-20261205` |

---

## Files changed

| File | Change |
|--|--|
| `app/Ark/Operations/Booking/OnlineBooking.php` | `recordLead()` copies `context.page` → `metadata.source_page` (max 60) when filled |
| `app/Ark/Operations/Leads/WebsiteLeadRequestPresentation.php` | Attribution line includes ` · {source_page}` when present |
| `tests/Feature/Booking/OnlineBookingTest.php` | Persistence + no-fabrication cases |
| `tests/Feature/Communications/WebsiteLeadRequestTimelineTest.php` | Card attribution includes `/brakes` |

---

## Behavior

1. **D1:** On online booking submit, if Shop/Phase 1 sent `context.page`, lead metadata gains `source_page` (alongside existing `public_page` = `book`, `public_host`, appointment nested fields).
2. **D2:** Staff timeline/inbox cards show e.g. `Submitted from lugsnplugs.com · /brakes · Sep 27, 8:08 AM` when `source_page` is set; otherwise unchanged (host · time only).
3. **Direct `/book`:** Empty/missing `context.page` → `source_page` key omitted from metadata (no invention).

Tenant isolation unchanged: metadata written on tenant lead row inside existing `OnlineBooking::submit()` / `LeadRecorder` path.

---

## Tests (local)

**Command** (from worktree after `composer install`):

```bash
./vendor/bin/pest tests/Feature/Booking/OnlineBookingTest.php tests/Feature/Communications/WebsiteLeadRequestTimelineTest.php
```

**Result (2026-12-06):** 35 passed, 243 assertions, ~57s.

Focused new cases:

- `a request copies the referring cms path onto the lead metadata`
- `a direct book visit does not fabricate source_page on the lead`
- `appointment request card surfaces referring cms path in attribution`

---

## Out of scope (explicit)

- D2b schedule queue line (`PendingAppointmentRequests`)
- D3 chrome CTA docs / binder changes (Sites)
- D4 GA4 `generate_lead`
- RO/customer `referral_source` path copy
- Historical backfill

---

## Rollback

1. Revert PR #345 on `ark-core` and release per normal shop cutover.
2. New leads after rollback omit `metadata.source_page` again; staff UIs revert to host-only attribution.
3. No migration to reverse; optional `appointment_requests.context.page` remains for debugging pre-rollback requests.

---

## Release state

**Release: PR OPEN** — Core change only; not deployed to `lugsnplugs.arksms.com`.