# Phase 1b architecture — finalized

**Status:** Approved Phase 1b architecture. Implementation is merged on canonical main. See [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md).  
**Preserves:** Phase 1a authorization and financial integrity. Categories are organizational only (D6).  
**Extends:** `WorkTemplate`. No parallel canned-job model.  
**Decisions:** D1b-1 through D1b-12 in [PHASE_1B_DISCOVERY.md](PHASE_1B_DISCOVERY.md).

## Data model

### `work_template_categories`

One shop-local table. No `shop_id`. Tenant isolation is the shop database.

| Column | Rules |
| --- | --- |
| `id` | Surrogate primary key. |
| `key` | Immutable unique identifier. Lowercase snake. Maximum 64 characters, including any collision suffix. Default keys are the twelve accepted keys. Shop-created keys are generated once and never used as the staff label. Empty, punctuation-only, and reserved bases become `category`. A key collision retries with a bounded suffix and fails with a key-reservation validation error. |
| `name` | Display name. Required. Trimmed. |
| `name_normalized` | Case-insensitive uniqueness key. Stored as the trimmed, whitespace-collapsed, lowercased name. Unique across active and archived rows. Database unique index. |
| `position` | Unsigned integer. Category library order. Unique. Duplicate or gapped positions are compacted to `1..n` before a reorder swap. |
| `archived_at` | Nullable timestamp. Null means the category may receive new assignments. |
| `is_system` | Boolean. True for the twelve seeded defaults. Keys stay immutable. Staff may rename, reorder, and archive system categories, including Other. |
| `timestamps` | Standard. |

Default keys, in seed order:

`diagnostics`, `maintenance`, `brakes`, `steering_suspension`, `engine_mechanical`, `electrical`, `heating_ac`, `cooling_system`, `transmission_drivetrain`, `tires_wheels`, `exhaust_emissions`, `other`.

Display names: Diagnostics, Maintenance, Brakes, Steering & Suspension, Engine & Mechanical, Electrical, Heating & A/C, Cooling System, Transmission & Drivetrain, Tires & Wheels, Exhaust & Emissions, Other.

Reserved filter and routing identifiers: `all`, `uncategorized`. A generated or submitted category key must not equal those values.

Case-insensitive uniqueness uses a stored `name_normalized` column with a unique index. That strategy is consistent on SQLite and MySQL and does not depend on collation. Concurrent creates that collide on the normalized name fail at the database.

### `work_templates`

Nullable `category_id` foreign key to `work_template_categories.id`, `ON DELETE RESTRICT`.

Null means Uncategorized. Uncategorized is not a category row. Existing rows stay null. Upgrade never infers a category from title, description, line content, recommendation intent, labor type, or demo fixture names.

Filters and bookmarks use the immutable category `key`. Rename does not rewrite template rows.

Indexes: `(category_id)`, existing `(retired_at, position)`, and library sort support on `title` plus `id` as the stable secondary key. Do not add a unique title index.

Do not add `pricing_policy`, completeness columns, favorite flags, or package fields in 1b.

### Category invariants

- Rename changes `name` and `name_normalized` only. Jobs keep the same `category_id`.
- Reorder changes `position` only.
- Archive sets `archived_at`. Jobs keep `category_id`. Those jobs stay editable, searchable, and applicable.
- New assignments may target only an active category, or null.
- An existing job may keep its current archived assignment. Edit of other fields must not require a category change.
- Empty categories are allowed.
- Duplicate display names are rejected, including collisions with archived names.
- No hard delete. Archive is the only removal path.
- Categories never write labor categories, rates, matrices, tax, fees, recommendation intent or priority, report groupings, RO snapshots, or workflow state.

## Routes and controllers

Keep existing 1a routes. Add category and bulk-assignment routes. Keep Settings mutation aliases.

| Method | Route | Gate | Intent |
| --- | --- | --- | --- |
| GET | `/app/canned-jobs` | browse | Paginated library. Query: `q`, `category`, `status`, `sort`, `dir`, `page`. |
| GET | `/app/canned-jobs/create` | create | Create form, including active-category select. |
| POST | `/app/canned-jobs` | create | Store and create-only review. Category is part of the reviewed definition. |
| GET | `/app/canned-jobs/{workTemplate}` | browse | Show. Manage may edit and recategorize. |
| PUT | `/app/canned-jobs/{workTemplate}` | manage | Identity-safe update, including category move. |
| POST | `.../duplicate` | create | Duplicate. Create-only users review, including category. |
| PATCH | `.../retire` / `.../restore` | manage | Unchanged semantics. |
| POST | `/app/canned-jobs/bulk-category` | manage | Category-only bulk assignment. |
| GET | `/app/canned-jobs/categories` | manage | Category management. |
| POST | `/app/canned-jobs/categories` | manage | Create category. |
| PATCH | `/app/canned-jobs/categories/{category}` | manage | Rename. |
| PATCH | `/app/canned-jobs/categories/reorder` | manage | Move the category up or down one display position. |
| PATCH | `/app/canned-jobs/categories/{category}/archive` | manage | Archive. |
| PATCH | `/app/canned-jobs/categories/{category}/restore` | manage | Restore. |

Settings aliases remain POST/PUT/PATCH under `/app/settings/shop/work-templates...` with the same create/manage gates, validation, review, and writer.

Successful library and legacy mutations redirect to an accessible Canned Jobs destination. Create-only and catalog-only authors must not be sent to Settings.

RO picker search stays `/app/work-templates/search`, title/description, active only, limit 25, `repair_orders.manage`. No category query parameters in 1b.

Controllers:

- `CannedJobCatalogController::index` applies search, filters, allowlisted sort, stable secondary sort, and page size 50. Eager-load category. Do not load every line onto the index. Line-description search uses a bounded `whereHas` or equivalent.
- `CannedJobCategoryController` owns category CRUD.
- Bulk assignment uses a dedicated category-only path. It does not resubmit definition payloads.
- Writer create, update, and duplicate accept category under the assignment rules.
- Create-only review fingerprint includes the selected category. Malformed category input stays distinct from a valid id.
- Category identifiers and lock versions accept only a positive integer or a digit string matching `^[1-9][0-9]*$`. Null, empty, and `uncategorized` remain Uncategorized. Fractional values, scientific notation, overflow, arrays, and booleans are rejected before any write.
- Back from create review returns to the create form with the reviewed draft restored, including intentional blank and zero quantities. Unauthorized money is not restored. Back from duplicate review returns to the source job with the reviewed category selection restored. An abandoned review token cannot confirm the earlier review.
- `SchemaPresence` checks table and `category_id` independently. Negative answers are not cached. Presence keys stay connection- and database-scoped.

## Permission matrix

Reuse `CannedJobCatalogAccess` and `permission:` middleware. No new capability.

| Action | Who | Direct HTTP |
| --- | --- | --- |
| Records → Canned Jobs; browse library; read active definition | RO manage **or** any `canned_jobs.*` | 403 without one of those |
| Retired definitions; `status=retired` or `status=all` | `canned_jobs.manage` | 403 for create-only, pricing-only, RO-only |
| Create / duplicate | `canned_jobs.create` | 403 |
| Select an existing active category on create or reviewed duplicate | `canned_jobs.create` | 403 without create. Archived destination rejected. |
| Recategorize an existing definition, including move to Uncategorized | `canned_jobs.manage` | 403 for create-only |
| Bulk category assignment | `canned_jobs.manage` | 403 otherwise |
| Category page and category create/rename/reorder/archive/restore | `canned_jobs.manage` | 403 |
| Edit structure, retire, restore | `canned_jobs.manage` | 403 |
| Catalog price fields | `canned_jobs.pricing` | Unchanged 1a rules |
| Apply / picker / recall | `repair_orders.manage` | Unchanged |
| Settings saved-work GET | `settings.manage` today | Pointer only. No catalog actions the actor cannot use. |
| Settings template POST aliases | Same canned-job capabilities as the library | Must not become `settings.manage`-only |
| Labor rates, matrices, tax, fees, reports | Existing Settings / financial capabilities | Category routes must not touch those tables |

Create-only category selection is definition authoring. It is not category-management authority.

`settings.manage` alone is not category-management authority. Master admin and owner workspace flags do not bypass these checks.

## Review and duplicate

The existing server-issued review token remains: session and actor binding, 900s expiry, payload fingerprint, atomic unused-row consume.

Fingerprint includes `category_id` (null for Uncategorized). A category change after review invalidates confirmation.

If the selected category is archived between review and confirmation, reject the assignment and do not create the definition. The user must review a valid selection.

Duplication:

- No category submitted: use the source-category default. An active source category is copied. An archived source defaults to Uncategorized.
- An explicitly submitted Uncategorized value saves Uncategorized.
- An explicitly submitted active category is saved for any actor authorized to duplicate, including manage. Create-only actors still review and confirm before the copy is stored.
- An explicit archived, invalid, or newly archived destination is rejected. No partial copy is created.
- The actor may choose an active category. The copy must not receive a new archived assignment.
- Without `canned_jobs.pricing`, duplicated money stays null.
- Source identity, lock version, and `updated_at` remain required. Duplicate still locks source and lines inside the write transaction.

## Assignment, archive, and locking

Lock order is the same for every category-sensitive write. Category rows are always locked by ascending id. Lifecycle writes that can touch more than one category lock every category row. Assignment and definition writes lock only the involved category ids.

1. Category rows by ascending id, `FOR UPDATE`. Create, rename, reorder, archive, and restore lock every category. Assignment, create, edit, and duplicate lock the involved category ids.
2. Affected `work_templates` rows by ascending id, `FOR UPDATE`.
3. Their lines, when the write also mutates lines.

Do not take a shop-wide lock beyond the category rows required by that write.

After the template rows are locked, re-read each locked template’s `category_id`. If a current category was not in the category lock set, roll the transaction back before any write and retry with a fresh preview. Retry at most three times, then return a conflict. Category rows are never locked after a template lock.

Archive locks every category row first, then sets `archived_at` on the target. Assignment then waits, re-reads `archived_at`, and rejects a new archived assignment.

Reorder locks every category, compacts positions when they are not unique `1..n`, then swaps the target with its display neighbor through a temporary position so equal positions cannot make the move a no-op. Display order is position, then name, then id.

Partial-schema recovery is documented in [PHASE_1B_RECOVERY.md](PHASE_1B_RECOVERY.md). Orphan `category_id` values stop recovery and are not nulled automatically.

Bulk assignment validates manage authority, every selected id, versions, and destination. Unknown, forged, duplicate, or invalid ids fail the whole operation. Stale `lock_version` fails the whole operation. Success increments each definition `lock_version` and does not change lines, money, notes, or recommendation metadata.

Dedicated bulk path submits selected ids, expected versions, and destination only.

## Migration and rolling upgrade

Additive tenant-local migration:

1. Create `work_template_categories` if missing, including unique `key` and unique `name_normalized`.
2. Add nullable `work_templates.category_id` if missing. No assignment backfill.
3. Insert the twelve defaults where `key` is absent. Do not update existing name, position, or `archived_at`.
4. Leave existing jobs Uncategorized.

Partial completion is supported. Check table and column separately.

When either is absent:

- Existing catalog records remain accessible.
- Picker and apply continue.
- Jobs display as Uncategorized.
- Category-management controls are unavailable.
- Category mutations fail safely.
- Ordinary create and edit remain compatible.
- A reviewed submission that includes a category must not silently drop that assignment.

`SchemaPresence` caches only positives, and only for the current connection and database name. After a later migrate, the next request rechecks. Tenant switches cannot reuse another shop’s positives.

Fresh Core, existing Core, and hosted `tenants:migrate` all run the same migration. This packet does not authorize a live pin or migrate.

Application rollback may leave additive schema in place. The original category migration `down` removes `work_templates.category_id` and `work_template_categories`. Template rows and catalog money survive. Category assignments and category definitions do not. That schema rollback is not a lossless application rollback.

The data-preserving operational rollback is to leave the additive category schema in place and roll the application code back. Do not `migrate:rollback` the category migrations on a shop that has category assignments. Recovery `down` only drops the unique position index. Do not run `migrate:fresh` on a shop to recover.

Re-running seed inserts only missing keys. Shop renames, reorders, and archives survive.

## Financial isolation

Category create, rename, reorder, archive, restore, single assignment, and bulk assignment must leave unchanged:

- `ShopSettings` labor categories and rates
- parts matrices
- tax profiles and shop fees
- report queries
- template recommendation intent and priority
- line identities, quantities, prices, and costs
- RO snapshots

P15 remains required.
