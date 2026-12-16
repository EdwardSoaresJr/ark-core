# DRAFT-ADR-CJ-006 — Staff Additional Permissions

**Status:** Proposed for independent review.  
**Context:** D3 requires delegated catalog authority. Staff UI currently assigns roles only.

**Decision:** Add an Additional Permissions section to the existing Staff editor. Persist extras as Spatie **direct** user permissions. Show inherited role capabilities as read-only. Phase 1 exposes only the three canned-job capabilities. Implement grant/revoke in a reusable `StaffCapabilityDelegation` component with an allowlist.

Actors need `staff.manage` (and today’s Staff `settings.manage` gate). They may grant only allowlisted capabilities they themselves hold. They cannot change their own extras. Role-default removals write `ark_role_permission_denies`.

**Consequences:** Owners can delegate create without manage, and pricing without RO `pricing.override`. No custom roles. Additive sync cannot silently restore a denied role default or a revoked user grant.
