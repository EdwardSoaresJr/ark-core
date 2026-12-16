# Phase 1 repository audit — capabilities, templates, pricing

**Status:** Architecture audit for independent re-review after CONDITIONAL PASS. No application changes.  
**I0 on main:** `9001a41711faacf01245cc8a540c5bf667ece4ef`  
**Product boundary:** [docs/PRODUCT_BOUNDARY.md](../../../PRODUCT_BOUNDARY.md)  
**Approved mapping:** `canned_jobs.create` / `manage` / `pricing`  
**Companion packet:** [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md), [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md), [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md), [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md), [PHASE_1_FINANCIAL_PREVIEW.md](PHASE_1_FINANCIAL_PREVIEW.md), [PHASE_1_ASSIST_ROUTE.md](PHASE_1_ASSIST_ROUTE.md), [PHASE_1_WORKFLOWS.md](PHASE_1_WORKFLOWS.md), [PHASE_1_IMPLEMENTATION_SLICES.md](PHASE_1_IMPLEMENTATION_SLICES.md), [PHASE_1A_ACCEPTANCE.md](PHASE_1A_ACCEPTANCE.md)

---

## 1. Permission infrastructure

| Symbol | Path | Role today |
| --- | --- | --- |
| `ArkCapability` | `app/Ark/Runtime/Authorization/ArkCapability.php` | Closed enum. No canned-job cases yet. |
| `ArkRole` | `app/Ark/Runtime/Authorization/ArkRole.php` | `admin`, `advisor`, `technician`, `customer`. No custom roles. |
| Defaults | `config/ark-permissions.php` | Admin has `settings.manage`. Advisor has `repair_orders.manage` and `pricing.override`. |
| Seed | `database/seeders/ArkAuthorizationSeeder.php` | `syncPermissions` on seed only. |
| Additive sync | `AdditiveAuthorizationSynchronizer` · `php artisan ark:authorization-sync-additive` | Creates missing rows; grants missing role defaults; never revokes. |
| Deny store | `ark_role_permission_denies` | Durable role removals. |
| Staff | `StaffMemberController` · `staff.blade.php` | Role assignment only. |
| Enforcement | `permission:` middleware | No WorkTemplate policy. |
| RO pricing helper | `PricingAuthority::allows()` | True for `pricing.override` **or** `settings.manage`. Not catalog authority. |

`User::isMasterAdmin()` and owner workspace do not replace template or Staff middleware.

D21 conclusion stands: existing capabilities cannot express create-vs-manage or catalog-vs-RO pricing. Approved new capabilities are the three `canned_jobs.*` values.

Resolved mapping:

- Duplicate → `canned_jobs.create`
- Save-as → `canned_jobs.create` + `repair_orders.manage`
- Retire/restore/edit/categories → `canned_jobs.manage`
- Catalog money → `canned_jobs.pricing`

Delegation, escalation, and migration details are in the companion Staff and migration docs.

---

## 2. WorkTemplate CRUD, search, apply

| Action | Class / route | Today |
| --- | --- | --- |
| CRUD / duplicate / retire / restore | `WorkTemplateSettingsController` under Settings `settings.manage` | Admin/settings authors |
| Search | `WorkTemplateSearchController` | `repair_orders.manage` |
| Recall | `HistoricalWorkRecallController` | `repair_orders.manage` |
| Apply | `ApplyWorkTemplateController` + `ApplyWorkTemplateAction` | `repair_orders.manage` |

`WorkTemplate` has no `category_key`. `previewPayload()` omits prices. Duplicate currently copies `unit_price_cents` and `part_cost_cents` with no separate pricing check. `WorkTemplateSettingsController::update` deletes and recreates lines, so 1a must switch to identity-safe updates ([PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md)). Staff invite/update can currently assign Admin without an actor-is-admin check ([PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md)).

Shop isolation is one database per tenant. `work_templates` has no `tenant_id`.

Assist URL finding: [PHASE_1_ASSIST_ROUTE.md](PHASE_1_ASSIST_ROUTE.md). Recall and apply work. The assist POST is unwired.

---

## 3. Categories

Do not reuse `ShopSettings::labor_categories`. Those keys drive rates, minima, and rounding. Reuse organizational-list patterns from `ro-status-catalog.blade.php`. Seed the 12 owner categories. Existing templates stay uncategorized.

---

## 4. Financial authorities

See [PHASE_1_FINANCIAL_PREVIEW.md](PHASE_1_FINANCIAL_PREVIEW.md) for frozen vs live policy tables and worked examples.

Sole calculators: `RepairOrderLinePricing`, `LaborAuthority`, `EstimateTotalsCalculator`, `RepairOrderPricingContext`. Live category `minimum_hours` is a documented LaborAuthority dependency. Correction is ADR CJ-007, pending review.

---

## 5. Product boundary

Canned Jobs is Core shop operation. Dragon Assist is not a Core Phase 1 feature. Oil Service and Testing Package stay separate. No inventory, vendor automation, package allocator, deploy, or SaaS pin in this packet.
