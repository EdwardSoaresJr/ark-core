# Permissions matrix — Canned Jobs Phase 1

**Status:** Guardrail revision after independent CONDITIONAL PASS at `1803acba`. Implementation unauthorized.  
**Audit:** [PHASE_1_REPOSITORY_AUDIT.md](PHASE_1_REPOSITORY_AUDIT.md)  
**Delegation:** [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md)  
**Line identity:** [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md)  
**Migration:** [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md)

Reuse `ArkCapability` + Spatie + `permission:` middleware. No custom roles. No second ACL.

## Approved capabilities

| Capability | Value | Grants | Does not grant |
| --- | --- | --- | --- |
| Create | `canned_jobs.create` | Create a new definition; duplicate an existing definition; save-as **new** from an RO | Edit, retire, restore existing jobs; establish reusable catalog prices unless `canned_jobs.pricing` |
| Manage existing | `canned_jobs.manage` | Edit titles, descriptions, line types, quantities/hours, category assignment; retire; restore; create/rename/reorder/archive categories | Create from blank unless also `create`; duplicate unless also `create`; catalog price mutations unless also `pricing`; Settings; apply |
| Catalog pricing | `canned_jobs.pricing` | Set, clear, or copy reusable sell, cost, intentional zero, and labor menu amounts on a definition | RO line `pricing.override`; shop labor rates / parts matrices |

Apply, RO picker search, historical recall, and unknown-cost acknowledgment remain `repair_orders.manage`.  
Individual RO pricing overrides remain `pricing.override`.  
`PricingAuthority::allows()` currently treats `pricing.override` **or** `settings.manage` as RO pricing authority. That helper must not be reused as catalog pricing authority.

## Catalog visibility vs RO apply

Catalog management browse and RO apply browse are separate surfaces:

| Surface | Who may enter | Who may not |
| --- | --- | --- |
| Catalog index / library browse / read a definition | `repair_orders.manage` **or** `canned_jobs.create` **or** `canned_jobs.manage` **or** `canned_jobs.pricing` | Users with none of those |
| Retired definitions | `canned_jobs.manage` | Create-only, pricing-only, RO-only |
| RO picker search, apply, historical recall | `repair_orders.manage` | Catalog-only users without RO manage |

A manage-only catalog author can open the catalog and edit definitions without `repair_orders.manage`. They cannot apply a job to an RO unless they also have `repair_orders.manage`. Catalog index authorization does not relax apply.

Create-only users can see the catalog index so they can review a saved definition read-only and duplicate a job they can see. They cannot PUT update.

## Create-only experience

A user with `canned_jobs.create` and without `canned_jobs.manage`:

1. Opens New canned job, Duplicate, or Save-as.
2. Reviews the complete draft before first save: title, description, internal note, recommendation fields, line types, hours/quantities, order, and either blank money or confirmed catalog prices.
3. Saves once. Save-as creates a new definition only.
4. Sees confirmation that the job is stored and that later edits require Manage.
5. Is not offered Edit, Retire, Restore, or “Edit your new job.”

Opening the saved definition is read-only. Direct HTTP PUT, retire, or restore returns 403.

## Resolved permission questions

### 1. Duplicate belongs under `canned_jobs.create`

Duplication creates a new definition. The route requires `canned_jobs.create`. Create-only staff may duplicate a job they can see on the catalog index. They still cannot edit the source or the copy unless they also have `canned_jobs.manage`. Retire and restore stay on `canned_jobs.manage`.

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

- Duplicate may copy the source definition’s stored catalog prices onto **new** line rows.
- Save-as may copy confirmed catalog prices from the RO lines only after the advisor reviews them. RO discounts remain RO discounts. They are not silently established as reusable catalog prices unless the pricing-authorized advisor confirms those amounts as catalog prices.

Create-without-pricing blank jobs are the same rule: new definitions start with unknown/unresolved money.

### 5. Manage without pricing preserves existing prices on stable line ids

A manage-authorized user without `canned_jobs.pricing` may change nonfinancial fields. The server writes the previous `unit_price_cents` and `part_cost_cents` back onto each surviving **line id**. Adding a new line without pricing stores blank money. Removing a line is a structural edit and is allowed.

The current `WorkTemplateSettingsController::update` path deletes every line and recreates them, so line ids do not survive. That path cannot satisfy this rule. 1a must reconcile by `work_template_lines.id`. See [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md).

Money never follows list index after reorder. Reorder updates `position` only.

### 6. Reject unauthorized financial mutations

Server rules, including forged HTTP:

| Request | Actor without `canned_jobs.pricing` | Result |
| --- | --- | --- |
| Create/duplicate/save-as with any money field present and non-blank | create only | **403**. Do not persist the new definition with those prices. |
| Create/duplicate/save-as with money fields omitted or blank | create only | Allowed. Store null money. |
| Update that changes any existing line’s sell, cost, fee amount, or menu labor rate | manage only | **403**. No structural write either, so a mixed payload cannot sneak a price change through a title edit. |
| Update that omits money fields | manage only | Allowed. Preserve stored prices on that line id. Omission is not a clear. |
| Update that sends the same money values already stored on that line id | manage only | Allowed. No financial mutation. |
| Update that sends blank money to clear a stored price | manage only | **403**. Clearing catalog money is a pricing mutation. |
| Update that moves money from one line id onto another | manage only | **403** unless the target id already stores those exact cents. |
| Any of the above with `pricing.override` and without `canned_jobs.pricing` | RO discounter | **403** |

`PricingAuthority` is not consulted for catalog writes.

### 7. Quantity and hour changes are structural

Manage may change labor hours and part/fee quantities without `canned_jobs.pricing`. Those fields do not rewrite stored unit prices, costs, or menu rates.

Apply later extends money as quantity × stored unit amount, or dynamic labor via `LaborAuthority` when the catalog labor rate is blank. That apply-time math is RO pricing, not a catalog price mutation.

Ordinary structural editing stays usable: rename, recategorize, reorder, change hours/qty, add unpriced lines, retire, restore. Type changes that would drop or rewrite stored money without pricing return 403. See the line-identity contract.

## Individual delegation vs role-wide policy

Phase 1a implements **individual** direct grants only.

Role-wide default edits are deferred. Holding `staff.manage` plus a canned-job capability is not authority to change what every member of Admin, Advisor, or Technician inherits.

Admin role assignment is owner/admin security policy. Only an actor who currently has the Admin role may add or remove Admin. See [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md).

## Default roles

Defaults live in `config/ark-permissions.php` and are applied additively (`AdditiveAuthorizationSynchronizer`, `php artisan ark:authorization-sync-additive`).

| Role | Default canned-job grants | Rationale |
| --- | --- | --- |
| Admin | create + manage + pricing | Today’s catalog CRUD via `settings.manage` |
| Advisor | none | Advisors apply jobs and cannot edit today’s Settings catalog |
| Technician | none | View/lifecycle only |
| Customer | none | Portal |

Phase 1a owners change shop access with individual Staff extras. A later role-default editor requires explicit owner/admin authorization and tests; it is not part of 1a.

Durable role revocations remain `ark_role_permission_denies`. Additive sync still honors deny rows already present. Deploy defaults are not a Staff role-default editor.

Advisor/technician defaults stay empty. Owners delegate with Staff Additional Permissions (direct user grants). That avoids needing a user-level deny store for inherited advisor grants.

## Action matrix and direct HTTP

| Action | Capability | Direct HTTP |
| --- | --- | --- |
| Catalog index / library browse / read | RO manage **or** any canned-job cap | 403 without one of those |
| RO picker search / apply / recall | `repair_orders.manage` | Unchanged I0; 403 without RO manage |
| Create / duplicate / save-as new | `canned_jobs.create` (save-as also `repair_orders.manage`) | 403 |
| Edit structure, hours, qty, category assignment | `canned_jobs.manage` | 403 |
| Retire / restore / category CRUD | `canned_jobs.manage` | 403 |
| Change, clear, or copy-establish catalog money | `canned_jobs.pricing` | 403 even if manage or `pricing.override` |
| Update existing job from an RO | `canned_jobs.manage` (+ `pricing` if prices change) | Never silent overwrite |
| RO discount / line override | `pricing.override` | Unrelated to catalog |
| Shop labor rates / matrices / tax | `settings.manage` | Unrelated to canned-job categories |
| Current Settings template routes | Same new capabilities as the library | Must not stay `settings.manage`-only after 1a |
| Staff Additional Permissions | `staff.manage` (Staff UI still sits behind `settings.manage` today); actor holds the cap; not self | 403 |
| Role-default editor | Deferred; not a 1a route | 404/403 |
| Admin role assign/remove | Actor currently has the Admin role; existing last-admin / master-admin guards remain | 403 / validation error |

UI hides unused controls. Server still enforces the matrix. Master admin and owner workspace flags do not bypass these checks.

## Upgrade / migration

See [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md). Summary:

1. Create the three permission rows.
2. One-shot backfill: current `settings.manage` holders receive the three capabilities.
3. Do not grant catalog caps to advisors/technicians solely because they hold RO or `pricing.override`.
4. After backfill, `settings.manage` does **not** continuously imply canned-job capabilities.
5. If a role default is later denied, the deny row is written. User revokes stay revoked; later deploys do not restore them.

## Quick-apply vs review

Review-before-apply is a UX gate on incomplete readiness. It does not add a capability. Completing sell/cost on the RO after apply still uses `repair_orders.manage` and `pricing.override` for RO prices. Apply itself is unchanged: `repair_orders.manage` remains required.

## CJ-007 and tax fallback

ADR CJ-007 stamped labor minima and the nullable tax fallback stay outside Phase 1a. Neither authorizes a pricing-engine rewrite. Preview and apply continue to call current `LaborAuthority` until CJ-007 is independently accepted.

## Phase 1b category assignment addendum

Approved D1b-3 refines category assignment without adding a capability:

| Action | Capability | Direct HTTP |
| --- | --- | --- |
| Select an existing active category while creating or reviewing a duplicate | `canned_jobs.create` | 403 without create. Archived destination rejected. |
| Recategorize an existing definition, including bulk assignment and move to Uncategorized | `canned_jobs.manage` | 403 |
| Create, rename, reorder, archive, restore categories | `canned_jobs.manage` | 403 |

Create-only category selection is part of authoring the new definition. It does not grant later recategorize, category CRUD, or catalog money authority. Detail: [PHASE_1B_ARCHITECTURE.md](PHASE_1B_ARCHITECTURE.md).
