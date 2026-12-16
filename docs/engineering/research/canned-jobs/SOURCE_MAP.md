# Source map — canned jobs / work templates

Complete inventory as of Core `d593836c` / research branch.

## Namespace

`app/Ark/Operations/WorkTemplates/`

| File | Responsibility |
| --- | --- |
| `WorkTemplate.php` | Shop canned-work definition; search/active/retire; previewPayload |
| `WorkTemplateLine.php` | Blueprint line: type, description, qty, unit_price_cents, part_cost_cents, position |
| `WorkTemplateSettingsController.php` | Settings CRUD + duplicate/retire/restore |
| `WorkTemplateSearchController.php` | JSON search for workspace picker |
| `ApplyWorkTemplateController.php` | HTTP apply + historical labor override gate |
| `ApplyWorkTemplateAction.php` | Authors concern/work group/lines; pricing; detach |
| `HistoricalWorkRecallController.php` | JSON recall projection for selected template |
| `ResolveHistoricalWorkRecall.php` | Median sold labor by vehicle similarity + template provenance |
| `HistoricalWorkRecallProjection.php` | DTO for UI |
| `HistoricalMatchTier.php` | exact/likely/possible/none; mayPrepareLabor |
| `HistoricalDrivetrainKey.php` | Drivetrain normalize/compare |

## Migrations

| Migration | Effect |
| --- | --- |
| `2026_08_20_200000_create_work_templates_tables.php` | `work_templates`, `work_template_lines`, `repair_order_work_groups.created_from_template_id` |
| `2026_08_23_010000_add_recommendation_intent_to_work_templates.php` | Recommendation intent |
| `2026_10_19_231500_split_recommendation_priority_from_work_type.php` | Priority / information_only split |

## Schema (ownership)

- Tables are **shop-wide** (single-tenant Core pattern), like inspection templates — not a SaaS catalog service.
- `work_template_lines.work_template_id` cascade delete.
- `created_from_template_id` nullOnDelete — historical RO work survives template deletion/retirement.

### work_templates columns (conceptual)

title, description, internal_note, recommendation_intent, recommendation_priority, information_only, position, retired_at, timestamps.

### work_template_lines columns

type, description, quantity, unit_price_cents (nullable), part_cost_cents (nullable), position.

**Absent today:** vendor_id, part_number, category, vehicle applicability, pricing_policy, package_subtotal, unresolved flags, inventory_item_id.

## Routes

| Method | Path | Name | Auth |
| --- | --- | --- | --- |
| GET | `/app/work-templates/search` | `operations.work-templates.search` | `RepairOrdersManage` |
| GET | `/app/repair-orders/{ro}/work-templates/{tpl}/historical-recall` | `…historical-recall` | `RepairOrdersManage` |
| POST | `/app/repair-orders/{ro}/work-templates/apply` | `…apply` | `RepairOrdersManage` |
| POST | `/app/settings/shop/work-templates` | `…store` | `SettingsManage` |
| PUT | `/app/settings/shop/work-templates/{tpl}` | `…update` | `SettingsManage` |
| POST | `/app/settings/shop/work-templates/{tpl}/duplicate` | `…duplicate` | `SettingsManage` |
| PATCH | `/app/settings/shop/work-templates/{tpl}/retire` | `…retire` | `SettingsManage` |
| PATCH | `/app/settings/shop/work-templates/{tpl}/restore` | `…restore` | `SettingsManage` |

Defined in `routes/web.php` and `routes/operations/settings.php`.

## Frontend

| Path | Role |
| --- | --- |
| `resources/views/operations/settings/shop.blade.php` | Workflow tab “Common Jobs” |
| `resources/views/operations/settings/partials/work-template-settings.blade.php` | Create + shop library editor |
| `resources/views/operations/repair-orders/partials/workspace-modal/host.blade.php` | Saved-work task, search, historical recall UI |

## Tests

| Test | Focus |
| --- | --- |
| `tests/Feature/Operations/WorkTemplatesTest.php` | CRUD, apply, attach, search, retire exclusion, recommendation posture |
| `tests/Feature/Operations/HistoricalWorkRecallTest.php` | Matching / projection |
| `tests/Feature/Operations/LaborRateAuthorityTest.php` | Menu labor price from template; RepairPal conflict messaging |
| `tests/Unit/Operations/HistoricalDrivetrainKeyTest.php` | Drivetrain keys |
| Related assertions in `RepairOrderBuilderWorkspaceModalTest`, `RepairOrderPanelsTablerTest`, `ShopSettingsTablerOperationalTest` | UI presence / routes |

## Seeders (local only)

- `database/seeders/DemoWorkTemplatesSeeder.php`
- `database/seeders/DemoHistoricalWorkRecallSeeder.php`

## Related but distinct

| Area | Relationship |
| --- | --- |
| Engine Oil Service / Testing Package | Separate authorization packages in Add Work modal |
| Vendor Management 1.0 | RO line `vendor_id` + snapshot; **not** on template lines |
| Parts matrix / labor defaults | Applied at apply time via `RepairOrderLinePricing` + `ShopSettings` |
| Inspection templates | Parallel “template” pattern; not WorkTemplate |

## Dependencies on apply

`RepairOrderLinePricing`, `EstimateTotalsCalculator`, `EstimateDocumentService`, `OperationalEventRecorder`, `RepairOrderLifecycleTransition`, `RefreshCustomerInvoiceAction`, `CustomerPartDescriptionAttributes`, `AssignRepairActionOwnerAction`, `NoteAudience`, recommendation enums.
