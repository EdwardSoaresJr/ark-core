# Permissions matrix — Canned Jobs Phase 1

**Status:** Capability mapping approved for independent architecture review. Application implementation remains unauthorized.  
**Audit:** [PHASE_1_REPOSITORY_AUDIT.md](PHASE_1_REPOSITORY_AUDIT.md)  
**Delegation:** [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md)  
**Migration:** [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md)

Reuse `ArkCapability` + Spatie + `permission:` middleware. No custom roles. No second ACL.

## Approved capabilities

| Capability | Value | Grants | Does not grant |
| --- | --- | --- | --- |
| Create | `canned_jobs.create` | Create a new definition; duplicate an existing definition; save-as **new** from an RO | Edit, retire, restore existing jobs; establish reusable catalog prices unless `canned_jobs.pricing` |
| Manage existing | `canned_jobs.manage` | Edit titles, descriptions, line types, quantities/hours, category assignment; retire; restore; create/rename/reorder/archive categories | Create from blank unless also `create`; duplicate unless also `create`; catalog price mutations unless also `pricing`; Settings; apply |
| Catalog pricing | `canned_jobs.pricing` | Set, clear, or copy reusable sell, cost, intentional zero, and labor menu amounts on a definition | RO line `pricing.override`; shop labor rates / parts matrices |

Apply, search, historical recall, and unknown-cost acknowledgment remain `repair_orders.manage`.  
Individual RO pricing overrides remain `pricing.override`.  
`PricingAuthority::allows()` currently treats `pricing.override` **or** `settings.manage` as RO pricing authority. That helper must not be reused as catalog pricing authority.

Viewing the library (browse active jobs for apply) requires `repair_orders.manage`. Viewing retired definitions for restore requires `canned_jobs.manage`. A user with only catalog capabilities and without `repair_orders.manage` may manage definitions and still cannot apply them.

## Resolved permission questions

### 1. Duplicate belongs under `canned_jobs.create`

Duplication creates a new definition. The route requires `canned_jobs.create`. Create-only staff may duplicate a job they can see in the active library. They still cannot edit the source or the copy unless they also have `canned_jobs.manage`. Retire and restore stay on `canned_jobs.manage`.

### 2. Save-as uses create plus existing RO access

Save-as requires `canned_jobs.create` and `repair_orders.manage` (the same RO manage grant used to open and edit the worksheet). No `canned_jobs.save_as` capability. Save-as never updates an existing canned job.

### 3–4. Duplicate and save-as must not bypass catalog pricing

Without `canned_jobs.pricing`:

- Copy **structure only**: title, descriptions, internal note, recommendation fields, line types, quantities/hours, positions, category.
- Store money as blank: `unit_price_cents` null, `part_cost_cents` null.
- Do **not** copy source sell, cost, menu labor rates, fee amounts, or intentional zeros onto the new definition.
- Completeness on the new job is unresolved/unknown until a pricing-authorized user sets catalog money.
- UI copy: “This copy keeps the work steps. Catalog prices stay blank until someone with catalog pricing authority sets them.”

With `canned_jobs.pricing`:

- Duplicate may copy the source definition’s stored catalog prices.
- Save-as may copy confirmed catalog prices from the RO lines only after the advisor reviews them. RO discounts remain RO discounts. They are not silently established as reusable catalog prices unless the pricing-authorized advisor confirms those amounts as catalog prices.

Create-without-pricing blank jobs are the same rule: new definitions start with unknown/unresolved money.

### 5. Manage without pricing preserves existing prices

A manage-authorized user without `canned_jobs.pricing` may change nonfinancial fields. The server writes the previous `unit_price_cents` and `part_cost_cents` back onto each surviving line identity. Adding a new line without pricing stores blank money. Removing a line is a structural edit and is allowed.

### 6. Reject unauthorized financial mutations

Server rules, including forged HTTP:

| Request | Actor without `canned_jobs.pricing` | Result |
| --- | --- | --- |
| Create/duplicate/save-as with any money field present and non-blank | create only | **403**. Do not persist the new definition with those prices. |
| Create/duplicate/save-as with money fields omitted or blank | create only | Allowed. Store null money. |
| Update that changes any existing line’s sell, cost, fee amount, or menu labor rate | manage only | **403**. No structural write either, so a mixed payload cannot sneak a price change through a title edit. |
| Update that omits money fields | manage only | Allowed. Preserve stored prices. Omission is not a clear. |
| Update that sends the same money values already stored | manage only | Allowed. No financial mutation. |
| Update that sends blank money to clear a stored price | manage only | **403**. Clearing catalog money is a pricing mutation. |
| Any of the above with `pricing.override` and without `canned_jobs.pricing` | RO discounter | **403** |

`PricingAuthority` is not consulted for catalog writes.

### 7. Quantity and hour changes are structural

Manage may change labor hours and part/fee quantities without `canned_jobs.pricing`. Those fields do not rewrite stored unit prices, costs, or menu rates.

Apply later extends money as quantity × stored unit amount, or dynamic labor via `LaborAuthority` when the catalog labor rate is blank. That apply-time math is RO pricing, not a catalog price mutation.

Ordinary structural editing stays usable: rename, recategorize, reorder, change hours/qty, add unpriced lines, retire, restore.

## Default roles (configurable)

Defaults live in `config/ark-permissions.php` and are applied additively (`AdditiveAuthorizationSynchronizer`, `php artisan ark:authorization-sync-additive`). Shop owners may grant or revoke the three capabilities without changing Settings access.

| Role | Default canned-job grants | Rationale |
| --- | --- | --- |
| Admin | create + manage + pricing | Today’s catalog CRUD via `settings.manage` |
| Advisor | none | Advisors apply jobs and cannot edit today’s Settings catalog |
| Technician | none | View/lifecycle only |
| Customer | none | Portal |

Role defaults stay configurable:

1. Deploy defaults in `config/ark-permissions.php`.
2. Shop role grant/revoke on existing Spatie role permission rows.
3. Durable role revocations in `ark_role_permission_denies`.

Advisor/technician defaults stay empty. Owners delegate with Staff Additional Permissions (direct user grants). That avoids needing a user-level deny store for inherited advisor grants.

## Action matrix and direct HTTP

| Action | Capability | Direct HTTP |
| --- | --- | --- |
| Library index / search (active) | `repair_orders.manage` | 403 without it |
| Apply / recall | `repair_orders.manage` | Unchanged I0 |
| Create / duplicate / save-as new | `canned_jobs.create` (save-as also `repair_orders.manage`) | 403 |
| Edit structure, hours, qty, category assignment | `canned_jobs.manage` | 403 |
| Retire / restore / category CRUD | `canned_jobs.manage` | 403 |
| Change, clear, or copy-establish catalog money | `canned_jobs.pricing` | 403 even if manage or `pricing.override` |
| Update existing job from an RO | `canned_jobs.manage` (+ `pricing` if prices change) | Never silent overwrite |
| RO discount / line override | `pricing.override` | Unrelated to catalog |
| Shop labor rates / matrices / tax | `settings.manage` | Unrelated to canned-job categories |
| Current Settings template routes | Same new capabilities as the library | Must not stay `settings.manage`-only after 1a |
| Staff Additional Permissions | `staff.manage` (Staff UI still sits behind `settings.manage` today) | 403; cannot self-grant; cannot grant beyond allowlist and actor-held caps |

UI hides unused controls. Server still enforces the matrix. Master admin and owner workspace flags do not bypass these checks.

## Upgrade / migration

See [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md). Summary:

1. Create the three permission rows.
2. One-shot backfill: current `settings.manage` holders receive the three capabilities.
3. Do not grant catalog caps to advisors/technicians solely because they hold RO or `pricing.override`.
4. After backfill, `settings.manage` does **not** continuously imply canned-job capabilities.
5. Role revokes write deny rows. User revokes stay revoked; later deploys do not restore them.

## Quick-apply vs review

Review-before-apply is a UX gate on incomplete readiness. It does not add a capability. Completing sell/cost on the RO after apply still uses `repair_orders.manage` and `pricing.override` for RO prices.
