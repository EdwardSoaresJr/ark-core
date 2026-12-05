# Core #144 — Phase 1C strict adopted-proof lifecycle

Supersedes Phase 1B matrix §3 / §7 permissive spend-after-logout guidance.

## Invariant

Portal-derived booking identity remains bound to a **live** originating portal authentication context.

An adopted proof must fail closed after:

- Portal logout
- Portal session revocation / expiry
- Customer identity change
- Verified destination change
- Staff impersonation takeover
- Absolute adoption deadline expiry

Ordinary guest OTP proofs retain their existing lifecycle and are unaffected.

## Implementation

| Asset | Role |
| --- | --- |
| `PortalAccessProof` | Session blob written only on customer portal verify |
| `PortalBookingIdentityAdoption` | Mint/reuse + `assertAuthorized` + `revokeFrom` |
| Authority `adoptPortalVerification*` | Creates verified, unconsumed rows without outbound OTP |
| Shop `BookingIdentity` | Preserves `portal_adoption` in token; revalidates on `verified` / `proved` / spend |
| Shop `PublicBookingController::show` | Adopts when not embed |

## Extended regression coverage (implemented in Core)

| Case | Result |
| --- | --- |
| Portal verify writes proof | Pass |
| Happy-path SMS adoption without second OTP | Pass |
| Embed never adopts | Pass |
| Staff impersonation never adopts | Pass |
| Previously minted token after logout | Fail closed (`assertAuthorized` false) |
| Absolute adoption deadline | Fail closed |
| Guest OTP unaffected | Pass |
| Contact changed after adoption | Fail closed |

Additional Shop-level cases (logout vehicle retrieval, concurrent mint/submit, refresh cannot extend absolute expiry, third-party embed OTP) remain on the SaaS integration PR checklist.