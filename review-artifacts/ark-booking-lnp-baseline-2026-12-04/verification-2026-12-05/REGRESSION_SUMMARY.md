# Regression summary — owner UX + hosted #144 (2026-12-05)

Local execution only. No paid GitHub Actions.

| Suite | Result | Notes |
|-------|--------|-------|
| PortalBookingIdentityAdoptionHostedTest + HttpSecurityTest | **OK 11 tests, 227 assertions** | Expanded endpoint-level coverage |
| BookAppointmentProductTest | **OK 17 tests, 423 assertions** | Includes progressive details step order |
| Core Booking + PortalBookingIdentityAdoption | **OK 38 tests, 306 assertions** | pest |
| ShopBooking + HostedShopMail + TenantIsolation | **OK 14 tests, 160 assertions** | |
| Core Leads (baseline tip 2603f409) | 63/70 pass; 5 fail | Baseline-identical; see CORE_LEADS_BASELINE_COMPARISON.md |

Preserved green checkpoint tips remain ancestors of owner-UX branches.
