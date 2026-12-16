# DRAFT-ADR-CJ-005 — Dedicated canned-job capabilities

**Status:** Capability mapping approved for independent review. Application implementation unauthorized.  
**Context:** D3/D4/D21. Existing `settings.manage`, `repair_orders.manage`, and `pricing.override` cannot express create-vs-manage or catalog-vs-RO pricing.

**Decision:** Add `canned_jobs.create`, `canned_jobs.manage`, and `canned_jobs.pricing` to `ArkCapability`. Enforce with existing `permission:` middleware.

- Duplicate and save-as use `canned_jobs.create`.
- Save-as also requires `repair_orders.manage`. No separate save-as capability.
- Duplicate/save-as copy catalog money only when the actor has `canned_jobs.pricing`. Otherwise the new definition stores blank money.
- Manage without pricing preserves existing prices and rejects forged or clearing financial mutations.
- Hours and quantities are structural.
- Apply stays `repair_orders.manage`. RO discounts stay `pricing.override`.
- `PricingAuthority` is not catalog pricing authority.

**Consequences:** Catalog authors no longer need full Settings after upgrade, except that today’s Settings authors are backfilled onto the three capabilities. RO discounters do not gain catalog prices. Delegation details: [DRAFT-ADR-CJ-006](DRAFT-ADR-CJ-006-staff-additional-permissions.md).
