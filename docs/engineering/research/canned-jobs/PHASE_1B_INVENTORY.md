# Phase 1b current-state implementation inventory

**Note:** This inventory describes the post-1a code before Phase 1b implementation. Final architecture is [PHASE_1B_ARCHITECTURE.md](PHASE_1B_ARCHITECTURE.md). Approved decisions supersede earlier discovery recommendations.

**Inspected at:** canonical main `4e41b9f8556b8cb542117fe6db16113bbc85d9c0` after Phase 1a merge.  
**Method:** source inspection of models, routes, controllers, views, navigation, permissions, Settings, picker search, Tabler collection components, seeders, and tenant migration paths.  
**Pre-1a audits** [CURRENT_STATE.md](CURRENT_STATE.md), [EXISTING_UI_REVIEW.md](EXISTING_UI_REVIEW.md), and [SOURCE_MAP.md](SOURCE_MAP.md) remain discovery history. This inventory is the post-1a current state.

## Domain models

| Model | Path | Current facts |
| --- | --- | --- |
| `WorkTemplate` | `app/Ark/Operations/WorkTemplates/WorkTemplate.php` | Title, description, internal note, recommendation intent/priority, information-only, position, `retired_at`, `lock_version`. No category column. Search is title and description only. `previewPayload()` omits prices. |
| `WorkTemplateLine` | `app/Ark/Operations/WorkTemplates/WorkTemplateLine.php` | Stable line ids, type, description, quantity, nullable `unit_price_cents` and `part_cost_cents`, position. |
| Category store | none | No `work_template_categories` table and no `category_key` / `category_id`. |

`WorkTemplate::scopeSearch` escapes `%` and `_` and matches `LIKE` on title or description. Line text, internal notes, and category names are not searched.

Tenant isolation is the shop database. There is no `shop_id` on `work_templates`. One database per shop remains the isolation boundary.

## Catalog HTTP surface

| Surface | Path | Notes |
| --- | --- | --- |
| Library routes | `routes/operations/canned-jobs.php` | First-class `/app/canned-jobs*` plus Settings mutation aliases. |
| Catalog reads | `CannedJobCatalogController` | Index, create page, show. Browse gate is `CannedJobCatalogAccess::canBrowse`. |
| Catalog writes | `WorkTemplateSettingsController` + `CannedJobCatalogWriter` | Store, update, duplicate, retire, restore. Shared by library and Settings routes. |
| Money | `CatalogMoney` | Strict monetary syntax. Unknown remains null. Intentional zero stays distinct. |
| Create-only review | `CannedJobCreateReview` | Server-issued hashed token, 900s TTL, payload fingerprint, atomic consume. |
| Access helper | `CannedJobCatalogAccess` | Browse = RO manage or any canned-job capability. Retired definitions require manage. |

Library index today:

- Loads **every** matching template with lines. No pagination, no sort controls, no category filter.
- Search query `q`. Manage users may pass `retired=1`, which currently **hides active jobs** and shows retired jobs only.
- Order: retired last when mixed, then `position`, then title.
- View is a Tabler `list-group`, not the Records collection table used by Customers, Vehicles, Repair Orders, and Contacts.
- Empty copy: “No canned jobs match this search.”
- New canned job appears only with `canned_jobs.create`.

Show page is a definition card plus manage-only edit form. Duplicate, retire, and restore are permission-aware. There is no category assignment control.

Create, review, and edit forms use `definition-fields`. Category is absent.

## Phase 1a capability enforcement

These guarantees are live in source and remain mandatory in 1b:

| Guarantee | Current mechanism |
| --- | --- |
| `canned_jobs.create` | New job, duplicate. Create-only users review before first save. |
| `canned_jobs.manage` | Edit, retire, restore. Future category assignment and category CRUD. |
| `canned_jobs.pricing` | Catalog money mutations. `PricingAuthority` is not catalog authority. |
| Independent RO permissions | Apply, picker search, and historical recall stay `repair_orders.manage`. |
| Stable line identities | Updates reconcile by `work_template_lines.id`. |
| Concurrent-write protection | `lock_version` + `updated_at`. Stale writes roll back. |
| Create-only review | Hashed session token; atomic consume of unused shop-local row. |
| Strict money validation | Rejects non-canonical money strings. |
| Unknown vs intentional zero | Null is unknown. Explicit zero is intentional. |
| Durable revocation | Deny rows and one-shot `canned_jobs.v1` marker. Additive sync does not re-grant revoked user extras or re-run SettingsManage backfill. |
| Tenant isolation | Shop database. Token consume is shop-local. |

Create-only users can browse and open saved jobs read-only. They are not offered edit, retire, restore, or category management.

## Settings-based saved-work management

This section records the pre-Phase 1b Settings editor. Phase 1b replaces that editor with a **Canned Jobs** library pointer. The historical labels below are the discovery observation, not the current Settings surface.

`ShopSettingsPageController` loaded **all** templates with lines for Settings → Workflow → Saved work / Common Jobs at discovery time.

`resources/views/operations/settings/partials/work-template-settings.blade.php`:

- Links to the first-class catalog.
- Still contains a full create form labeled **Create Common Job**, posting to Settings store.
- Renders every job as a card with nested line lists and an inline edit `<details>` form.
- Duplicate, retire, and restore post to Settings aliases.
- Settings writes redirect back to Settings Workflow saved-work. Library writes redirect to the job show page.

This is the dual-editor drift risk named in the accepted Phase 1 slices. The Settings GET is reachable only with `settings.manage`. Catalog-only authors never see it. Settings authors who also hold canned-job capabilities can still mutate the catalog from two UIs.

That inventory describes the pre-Phase 1b Settings editor. Phase 1b replaces that surface with a **Canned Jobs** library pointer. Library copy says **Canned Jobs**.

## Navigation

`StaffNavigation` already has Records → **Canned Jobs** at `operations.canned-jobs.index`, visible when `CannedJobCatalogAccess::canBrowse` is true. Active matching is `operations.canned-jobs.*`.

The Tabler shell and legacy rail both render those sections. Mobile uses the same sidebar behind `navbar-toggler` / `#ark-sidebar-menu`. There is no separate mobile destination list. `StaffNavigationTest` expects `canned-jobs` in Records.

Settings remains under System for `settings.manage`. Catalog-only authors reach the library without Settings or RO manage. Apply remains RO manage; the library is not an apply surface.

## RO picker and apply

`WorkTemplateSearchController` at `/app/work-templates/search` is the Workspace Modal picker:

- Active templates only.
- Same `scopeSearch`.
- Order by position, then title.
- Hard `limit(25)`.
- Returns `previewPayload()` without prices or category.

Apply remains `ApplyWorkTemplateController` and `repair_orders.manage`. Phase 1b must keep existing jobs usable from this picker throughout the upgrade. Category filtering on the picker is not required for 1b unless the owner later asks; 1c owns contextual preview and application.

## Category-management patterns elsewhere

| Pattern | Fit for canned-job categories |
| --- | --- |
| `ShopSettings.labor_categories` | **Do not reuse.** Labor categories drive rates, minima, and billing posture. D6 forbids that coupling. |
| Repair-order status catalog | Closest organizational analog: stable `slug`, display name, position, settings editor, idempotent default sync that preserves tenant-chosen fields. Status catalog is lifecycle authority and must not be extended for canned jobs. |
| Directory tags / organization kinds | Filterable organizational labels. Not a shop-managed ordered catalog with archive. |
| Inspection templates | Shop-wide template catalog without a first-class category library. |

Stable identifiers already exist in ARK as slugs/keys (`RepairOrderStatusDefinition.slug`, labor category `key`). Canned-job categories should follow that pattern: immutable key, mutable display name, explicit position, archive rather than silent delete.

`RepairOrderStatusCatalogDefaults::sync` refreshes structure on existing rows. Canned-job default seeding must **insert missing keys only**. A later seed or migrate must not overwrite a shop rename, reorder, or archive.

## Search, filter, sort, pagination, Tabler language

Reusable Records infrastructure already exists. Phase 1b should use it rather than a parallel list system.

| Component | Use |
| --- | --- |
| `x-tabler.search-filters` | GET search, labeled filters, mobile filter collapse, Clear. |
| `x-tabler.collection-summary` | Result count and “Showing x–y of z”. Do not add a second heading that restates the page title. |
| `x-tabler.hybrid-records` + `hybrid-sort` | Desktop table / mobile stacked rows, sortable headers. Preferred over a card grid. |
| `CollectionSortState` | Allowlisted `sort` / `dir` query keys. |
| `pagination::bootstrap-5` | Customers, Vehicles, Repair Orders paginate 24. Vendors paginate 40. |
| `x-tabler.empty-state` | Empty and no-match states with a recovery action. |
| `x-tabler.page` / `page-action` | Page chrome. Primary New action, secondary Categories. |
| `x-tabler.status-badge` | Retired is the only status badge the library needs. Avoid badge stacks. |

Current Canned Jobs index does not use this collection language. Directory Contacts is the closest professional list: Records pretitles, search-filters, compact table, permission-aware actions.

Product language: one short purpose line at most; empty states name what is empty and the next step; omit redundant restatement of the nav title. Accessibility target remains WCAG 2.2 AA. Conformance is not claimed without evidence.

## Install, seed, upgrade

| Path | Current behavior |
| --- | --- |
| Fresh Core | `/setup` migrate runs `database/migrations`. `CompleteInstallationAction` fails closed on migrate error. No category seed today because the table does not exist. |
| Existing Core | Operator `php artisan migrate --force` or the installer upgrade path. Existing `work_templates` rows remain. |
| Hosted SaaS | Shared Core tree plus `tenants:migrate` for opened shops. Additive schema must be safe if new code briefly serves before tenant migrate (`SchemaPresence` is the existing pattern). |
| Demo fixtures | `DemoWorkTemplatesSeeder` is local/testing only, not `DatabaseSeeder`. It must not become a production category classifier. |
| Demo/local titles | Front Brake Service, Rear Brake Service, Spark Plug Replacement, Transmission Drain & Fill. Guessing Brakes / Electrical / Transmission from those titles is forbidden on shop upgrade. |

Phase 1a migrations `2026_12_16_210000` and `2026_12_16_220000` already added authorization tables and review tokens. 1b schema is a later additive migration.

## Reuse conclusion

Keep `WorkTemplate` / `WorkTemplateLine`, the 1a writer, review, money, and capability gates. Extend the first-class library and Settings aliases. Add one organizational category store. Rebuild the library with existing Tabler collection components. Do not introduce a second catalog, a second ACL, or labor-category reuse.

The current library is a permission-correct destination, not yet a catalog that scales to hundreds or thousands of definitions.
