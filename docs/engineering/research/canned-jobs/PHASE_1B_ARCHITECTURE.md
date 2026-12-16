# Phase 1b architecture proposal

**Status:** Proposal for independent architecture review and owner approval. Not implemented.  
**Preserves:** Phase 1a authorization and financial integrity. Categories are organizational only (D6).  
**Extends:** `WorkTemplate`. No parallel canned-job model.

## Proposed data model

### `work_template_categories`

One shop-local table. No `shop_id`.

| Column | Rules |
| --- | --- |
| `id` | Surrogate primary key. |
| `key` | Stable identifier. Unique. Immutable after insert. Lowercase snake. Default keys are the twelve accepted keys. Shop-created keys are generated once and never shown as the staff label. |
| `name` | Display name. Required. Trimmed. Case-insensitive unique across active **and** archived rows. |
| `position` | Unsigned integer. Shop order. |
| `archived_at` | Nullable timestamp. Null means the category is available for new assignment. |
| `is_system` | Boolean. True for the twelve seeded defaults. Staff cannot change `key`. They may rename, reorder, and archive system categories. |
| `timestamps` | Standard. |

Recommended default keys, in seed order:

`diagnostics`, `maintenance`, `brakes`, `steering_suspension`, `engine_mechanical`, `electrical`, `heating_ac`, `cooling_system`, `transmission_drivetrain`, `tires_wheels`, `exhaust_emissions`, `other`.

Display names remain the accepted list: Diagnostics, Maintenance, Brakes, Steering & Suspension, Engine & Mechanical, Electrical, Heating & A/C, Cooling System, Transmission & Drivetrain, Tires & Wheels, Exhaust & Emissions, Other.

### `work_templates`

Add nullable `category_id` foreign key to `work_template_categories.id`, `ON DELETE RESTRICT`.

Null means **Uncategorized**. Existing rows stay null. Upgrade never infers a category from title, description, recommendation intent, labor type, or demo fixture names.

The accepted packet illustrated nullable `category_key`. This proposal stores `category_id` and looks up the immutable `key` through the category row. That keeps rename from rewriting thousands of template rows and keeps assignment on a real tenant-local id. Query filters may still accept `category=<key>` in the URL so bookmarks survive display-name changes.

Index: `(category_id)`, `(retired_at, position)`, and a search-supporting index only if later measurement requires it. Do not add a title unique index; shops may keep similarly named jobs.

Do **not** add `pricing_policy`, completeness columns, favorite flags, or package fields in 1b.

### Category invariants

- Rename changes `name` only. Jobs keep the same category.
- Reorder changes `position` only. Money, rates, tax, and reports are untouched.
- Archive sets `archived_at`. Jobs keep `category_id`. Active jobs remain usable and visible. The library shows the category name and an Archived marker only when useful for management.
- Empty categories are allowed. The library filter still lists them so a shop can file jobs into a prepared bucket.
- Duplicate display names are rejected, including names that collide with an archived category. Restore of an archived category therefore cannot create two “Brakes” rows.
- A category with assigned jobs cannot be hard-deleted. Archive is the removal path. Hard delete is out of 1b unless a later owner decision adds a move-all-then-delete flow.
- Uncategorized is a filter state, not a stored category row. Seeding a synthetic Uncategorized category would force a guessed assignment on every legacy job.
- Categories never write `recommendation_intent`, labor category keys, matrices, tax profiles, or report groupings.

### Alternatives considered

| Alternative | Why it is weaker |
| --- | --- |
| JSON list on `ShopSettings` | Weak concurrent edits, no stable row identity, poor archive/job counts, easy to couple with labor categories. |
| Reuse `labor_categories` | Violates D6. Those keys already drive labor rates and minima. |
| String `category_key` on templates without a table | Cannot rename, reorder, or archive cleanly. |
| Many-to-many tags | Overbuilds Phase 1. Shops asked for organizational categories, not a tag cloud. |
| Auto-file legacy jobs by title keywords | Forbidden. Existing jobs stay Uncategorized until a manage user assigns them. |

## Proposed route and controller changes

Keep existing 1a routes. Add category routes under the same Records prefix. Keep Settings mutation aliases.

| Method | Route | Gate | Controller intent |
| --- | --- | --- | --- |
| GET | `/app/canned-jobs` | browse | Paginated library. Query: `q`, `category`, `status`, `sort`, `dir`, `page`. |
| GET | `/app/canned-jobs/create` | create | Existing create page, plus optional category field when the actor may assign. |
| POST | `/app/canned-jobs` | create | Existing store/review. Persist category only under the approved assignment rule. |
| GET | `/app/canned-jobs/{workTemplate}` | browse | Existing show/edit. Category shown; manage may change it. |
| PUT | `/app/canned-jobs/{workTemplate}` | manage | Existing identity-safe update, including category move. |
| POST | `.../duplicate` | create | Existing duplicate. Copy `category_id` with structure. Still blank money without pricing. |
| PATCH | `.../retire` / `.../restore` | manage | Unchanged semantics. |
| GET | `/app/canned-jobs/categories` | manage | Category management. Browse-only users do not receive this page. |
| POST | `/app/canned-jobs/categories` | manage | Create category. |
| PATCH | `/app/canned-jobs/categories/{category}` | manage | Rename. |
| PATCH | `/app/canned-jobs/categories/reorder` | manage | Persist position list. |
| PATCH | `/app/canned-jobs/categories/{category}/archive` | manage | Archive. |
| PATCH | `/app/canned-jobs/categories/{category}/restore` | manage | Restore archived category. |

Optional manage-only move endpoint is unnecessary if the job edit form already assigns category. A library row action may deep-link to the job with the category field focused; a second write path is not required.

Settings aliases remain:

- POST/PUT/PATCH `/app/settings/shop/work-templates...` with the same create/manage gates.
- Successful Settings writes may keep redirecting to Settings Workflow during the compatibility window, or redirect to the library after the owner chooses the Settings disposition.

Do **not** add category query parameters to the RO picker in 1b unless the owner explicitly expands the slice. Picker search stays title/description, active only, limit 25, `repair_orders.manage`.

Controllers:

- Extend `CannedJobCatalogController::index` for filters, sort, pagination, and category labels. Eager-load category. Do not load every line into the library page.
- Add `CannedJobCategoryController` for category CRUD. Thin. Authorization on the server.
- Extend `WorkTemplateSettingsController::validated` and `CannedJobCatalogWriter` to accept `category_id` under the assignment rule. Category changes bump `lock_version` with the rest of the definition write.
- Duplicate copies `category_id`. If the source category was archived, the copy keeps that assignment; the copy is still a valid definition.
- Create-only review fingerprint must include category when category is part of the reviewed draft. Confirmation consume remains atomic.

Hosted upgrade window: if `work_template_categories` is absent, the library must still render existing jobs as today, treat all jobs as Uncategorized, and hide category management. Use `SchemaPresence`. Do not 500 the catalog or the picker.

## Permission matrix

Reuse `CannedJobCatalogAccess` and `permission:` middleware. No new capability. No custom roles. Unused controls are omitted; direct HTTP still 403s.

| Action | Who | Direct HTTP |
| --- | --- | --- |
| See Records → Canned Jobs; browse library; read active definition | RO manage **or** any `canned_jobs.*` | 403 without one of those |
| See retired definitions; status=retired or status=all | `canned_jobs.manage` | 403 for create-only, pricing-only, RO-only |
| Create / duplicate | `canned_jobs.create` | 403 |
| Edit structure, retire, restore, move job to a category | `canned_jobs.manage` | 403 |
| Assign category on the create-only first save | **Owner decision.** Accepted matrix currently puts assignment on manage. | If unapproved, create stores null even if the client posts a category |
| Category page; create, rename, reorder, archive, restore categories | `canned_jobs.manage` | 403 |
| Catalog price fields | `canned_jobs.pricing` | Unchanged 1a rules |
| Apply / picker / recall | `repair_orders.manage` | Unchanged |
| Settings saved-work GET | `settings.manage` today | Catalog-only authors still cannot open Settings |
| Settings template POST aliases | Same canned-job capabilities as the library | Must not become `settings.manage`-only |
| Labor rates, matrices, tax, reports | Existing Settings / financial capabilities | Category routes must not touch those tables |

`settings.manage` alone is not category-management authority after 1a. A Settings user who lost canned-job manage cannot archive categories.

Master admin and owner workspace flags do not bypass these checks.

## Migration strategy

Forward-only additive migration on each shop database.

1. Create `work_template_categories` if missing.
2. Add nullable `work_templates.category_id` if missing. No backfill of assignments.
3. Insert the twelve default categories where `key` is absent. Idempotent. Do not update name, position, or `archived_at` on existing keys.
4. Leave every existing `work_templates.category_id` null.
5. Do not touch RO lines, labor categories, tax, authorization backfill markers, or review tokens.

### Fresh Core installations

Installer migrate creates the table, column, and twelve categories. The library opens empty of jobs and populated with categories. Demo seeders, if an operator later runs them, still leave jobs Uncategorized unless a later explicit fixture assigns categories.

### Existing Core installations

Migrate seeds missing default keys only. Existing canned jobs remain queryable by id, title, and the current picker. Library, Settings aliases, retire/restore, duplicate, apply, and search keep working before any shop assigns a category.

### Hosted SaaS tenant upgrades

Same Core migration via `tenants:migrate` after an authorized pin. Each opened tenant database seeds its own twelve categories. Unopened tenants are skipped by existing deploy behavior. This discovery does not authorize a pin or `tenants:migrate` on a live shop.

If new code lands before a tenant migrate, library and picker fall back as described above. After migrate, Uncategorized jobs appear under All and Uncategorized without a second data rewrite.

### Settings routes and RO picker

Settings saved-work routes keep resolving the same template ids. Category absence does not change store/update/duplicate/retire/restore. Picker search does not require the category table.

### Rollback implications

Application rollback to Phase 1a code with 1b schema left in place is safe: extra table and nullable column are unused. Schema down() may drop `category_id` and the category table only if no later slice depends on them. Down must not delete `work_templates` or rewrite line money. Prefer leaving additive schema in place on rollback of a hosted pin. Do not run `migrate:fresh`.

Category seed is idempotent. Re-running migrate or a seed command inserts only missing default keys. It does not un-archive, un-rename, or re-order shop-edited categories.

### Default seeding

Seed inside the migration, not only in `DatabaseSeeder`, so every upgrade path that runs migrations receives the twelve categories. A dedicated seeder may call the same insert-if-missing helper for tests.

System categories may be renamed. Their keys stay the accepted keys so documentation, tests, and future filters remain stable.

## Financial isolation test obligation

A category create, rename, reorder, archive, or job move must leave unchanged:

- `ShopSettings` labor categories and rates
- parts matrices
- tax profiles
- report queries
- template recommendation intent and priority
- line `unit_price_cents` / `part_cost_cents`
- RO snapshots

P15 remains a required regression.
