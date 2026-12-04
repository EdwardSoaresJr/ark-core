# Production Book APT revision identity (read-only)

**Collected:** 2026-12-04  
**Host:** `ark-saas-prod-1` (`165.22.174.183`) — `/var/www/ark-stancl`  
**Method:** Authorized read-only SSH inspection. **No mutations.** No appointments, leads, or communications created.

Raw captures: `prod-identity-raw.txt`, `prod-identity-detailed.txt`, `prod-lnp-booking-config.txt`.

## Exact revisions

| Component | Production value |
| --- | --- |
| Live SaaS git HEAD | `5c01b913071aedf44b8afccdf5a5c9bb69f43fbc` |
| SaaS tip message | Merge PR #454 `fix/sites-433-post-launch-corrections` |
| Installed Core pin (`ark/core`) | `c59e07cc24490c5e289c7650ca54fbf4590d0a7f` (`dev-pin`) |
| `ark/sites` | `38207eb14f0f9965bc9251e2822aef5f5c0fd47d` (`dev-main`) |
| `ark/sites-cms` | `868ebb8633a899462b27d78734eaf440a1166820` (`dev-pin`) |
| ARK Shop package source | Path package inside SaaS tree — same revision as SaaS HEAD `5c01b913…` |

## Booking route ownership

- `packages/ark-shop/routes/booking.php` present → **BOOKING_ROUTES=yes**
- `SubmitPublicBooking.php` present → hosted Book APT owned by **ARK Shop**
- Core `OnlineBooking.php` present → scheduling contract owned by **ARK Core**

## LugsNPlugs booking configuration (read-only)

| Field | Value |
| --- | --- |
| Tenant | `5a2384d9-0669-46eb-b747-2b851cb46262` |
| Domains | `lugsnplugs.arksms.com`, `lugsnplugs.com`, `www.lugsnplugs.com`, `portal.lugsnplugs.com`, plus legacy `autorepairkeeper.com` / `www.autorepairkeeper.com` |
| `appointments_enabled` | true |
| Normalized booking mode | **request** (raw `online_booking` null → Core defaults) |
| Visit length | `drop_off` |
| Book APT product enabled | true |
| Header color | `#14304d` (factory — follows Sites/customer theme when left alone) |
| `offer_describe` | true |
| Offered services | **4** |

### Live offered services

1. Diagnosis: something is wrong (shop, 60m)  
2. Brakes (shop, 90m)  
3. Maintenance (shop, 60m)  
4. Pre-purchase inspection (shop, 90m)

## Booking 2.0 / #317 / #333 presence

| Capability | Evidence on production pin |
| --- | --- |
| Booking 2.0 (Shop `/book` + Core `OnlineBooking`) | Routes + `SubmitPublicBooking` + Core `OnlineBooking.php` |
| Mobile service addresses (#333) | Core `ServiceAddress.php`, `ServiceLocationType.php` present under Operations/Booking |
| Check-In lead name (#317) | Core pin `c59e07cc` is historically after #317 merge (2026-11-30); dedicated Check-In path naming differs — treat as **ancestry present via pin**, not separately re-proven by UI in this pass |

## Limitations

- Marketing website baseline alone does **not** prove booking identity; this host read does.  
- Did not execute live booking submissions or customer communications.  
- Did not dump private customer data.
