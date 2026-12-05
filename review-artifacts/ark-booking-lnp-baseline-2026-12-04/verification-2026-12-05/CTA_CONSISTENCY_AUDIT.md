# CTA consistency audit — Request Appointment

**Replica:** http://lnpbaseline.ark-demo-local.test/  
**Date:** 2026-12-05

## Approved terminology

| Surface | Wording |
|---------|---------|
| Request-mode CTA | Request Appointment |
| Instant-mode CTA | Book Appointment |
| Request-mode page heading | Request an appointment |
| Request submission | Send Request |
| Product | ARK Booking |
| Staff management | Appointment Requests |

## Application corrections (this assignment)

| Location | Change |
|----------|--------|
| Core `CustomerSurfaceNavigation` | Default appointment action label → Request Appointment |
| SaaS `BookingProductSettings` defaults | `open_button` → Request Appointment; `submit_request` → Send Request; `submit_instant` → Book Appointment |
| SaaS `PublicBookingController` | Mode-aware open label normalization for legacy Book an Appointment / Request an Appointment |

## CMS / Sites (local replica only; production deferred)

See `PRODUCTION_CMS_CTA_MANIFEST.md`. Local `lnpbaseline` published HTML rewritten for verification. **No live CMS mutation.**

## Verified on replica

- Desktop header CTA: Request Appointment
- Homepage hero / sticky / footer CTAs: Request Appointment
- `/book` H1: Request an appointment
- Popup `aria-label` / iframe title: Request Appointment
