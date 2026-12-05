# Regression summary — final appearance correction (2026-12-05)

**Core tip:** `697ee12cf8b68264f6433f9971e9e767df99b52c` (PR #344)  
**SaaS tip:** `7fabd494860a6ce84ee3b15b3d826aa1a37c2f78` (PR #460)  
**Prior green checkpoints preserved:** Core #343 `2603f409`, SaaS #456 `9d784adc`, #455 equivalent `21a62089` (patch-id match to `f0dafa8e`), evidence `6dd22513`.

| Suite | Result | Notes |
|--|--|--|
| PortalBookingIdentityAdoptionHostedTest + HttpSecurityTest | **OK 11 tests, 227 assertions** | Endpoint-level fail-closed coverage retained |
| BookAppointmentProductTest | **OK 17 tests, 423 assertions** | Progressive details step order retained |
| Core Booking + PortalBookingIdentityAdoption + BookingSurfaceBridge | **OK 43 tests, 312 assertions** | pest |
| HostedShopMailClientReadiness + ShopBooking | **OK 8 tests, 69 assertions** | |

Assertions were not weakened.

## Staff takeover HTTP harness limitation

Staff portal-session **HTTP route** on SaaS returned 404 for RO binding in this harness; staff takeover is proven via `SubmitPublicBooking` under `STAFF_ACTOR` (same authorization gate). Customer contact-change remains full HTTP. This does **not** demonstrate a successful staff portal-session HTTP round-trip against the SaaS route table.
