# DRAFT-ADR-CJ-006 — Staff Additional Permissions

**Status:** Guardrail revision after CONDITIONAL PASS. Implementation unauthorized.  
**Context:** D3 requires delegated catalog authority. Staff UI currently assigns roles only.

**Decision:** Add an Additional Permissions section to the existing Staff editor. Persist extras as Spatie **direct** user permissions. Show inherited role capabilities as read-only. Phase 1 exposes only the three canned-job capabilities. Implement grant/revoke in a reusable `StaffCapabilityDelegation` component with an allowlist.

Phase 1a ships individual direct grants only. Actors need `staff.manage` (and today’s Staff `settings.manage` gate). They may grant only allowlisted capabilities they themselves hold. They cannot change their own extras.

Role-wide default editing is deferred. `staff.manage` plus a canned-job capability is not authority to change what every Advisor or Admin inherits. A later role-default editor requires Admin-role owner/admin authorization, deny-row writes, and tests. Until then, role-default removals are not a shop Staff action; the deny table remains the durable mechanism if a default is ever denied.

1a also hardens role assignment: only an Admin-role actor may add or remove Admin. That check is required because `store()` can currently `syncRoles` Admin with no `guardRoleChange`.

**Consequences:** Owners can delegate create without manage, and pricing without RO `pricing.override`. No custom roles. Additive sync cannot silently restore a denied role default or a revoked user grant. Staff extras cannot open a role-policy or Admin-promotion path.
