# Book APT ownership and data flow

## Ownership

| Layer | Owns | Does not own |
| --- | --- | --- |
| **ARK Core** | `OnlineBooking` contract, availability/capacity/service-area, `appointment_requests`, Schedule “Online requests waiting”, Pick a time / Decline, `BookingRecognition`, Online Requests settings, standalone `/book` **lead form** | Public Book APT UX, service catalog/builder, embed script, verification UX, receipts/acks |
| **ARK Shop** (`ark-stancl` → `packages/ark-shop`) | Hosted `/book` (overrides Core), popup/embed, Book Service Builder, product branding, mandatory verification, acknowledgments | Calendar rules; CMS pages |
| **ARK Sites** | Marketing CTAs/menus → `/book`, sitemap append, optional theme tokens, embed injection on website HTML | Booking routes, scheduling, entitlements |
| **Standalone Core without Shop** | Lead-form `/book` only | Full Book APT product |

## Hosted call graph

```
Customer → shop host /book  (custom domain or *.arksms.com)
  → Ark\Saas\Booking\Http\PublicBookingController
  → SubmitPublicBooking → Core OnlineBooking::submit
  → Lead (confirm:false) + AppointmentRequest
  → request mode: Pending on Schedule
  → instant mode: Appointment + Scheduled (when policy allows)
  → AppointmentRequestReceived → Shop acknowledgment (SMS/email)

Sites/CMS page → /book link or InjectBookingEmbed → same /book
```

## Standalone Core call graph

```
GET /book → PublicWebsiteController::book (requires published WebsiteSite)
POST /leads → PublicBookSubmission → Lead only
  (does NOT create appointment_requests)
```

## Sites dependency

**Not required.** Booking works on a tenant host with Book APT enabled even when marketing pages are unpublished (`ShopBookingTest`). Sites is one distribution/marketing surface.
