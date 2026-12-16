# Phase 1b category recovery

This note covers interrupted or repeated category-schema upgrades. It does not change the approved Phase 1b product decisions.

## Supported recovery

Run the additive migrations in order on the shop database:

1. `2026_12_16_230000_canned_jobs_phase_1b_categories`
2. `2026_12_17_010000_canned_jobs_phase_1b_category_recovery`

The recovery migration is safe to run again. It:

- Recreates a missing `work_templates.category_id` column when the category table exists.
- Adds a missing `category_id` index or restrict-on-delete foreign key when the table and column both exist and every stored category id matches a category row.
- Compacts duplicate or gapped category positions, then adds a unique position index.
- Inserts missing default category keys. Existing names, positions, and archive states stay as the shop left them. If a default display name is already taken, the missing key is inserted under a disambiguated name.

`SchemaPresence` caches only positive table and column checks, and only for the current connection and database name. After a later migrate, the next request rechecks. A shop without category schema can still open the library, picker, and apply path. Jobs display as Uncategorized. A reviewed category selection is rejected instead of being dropped.

## Unsupported without an operator decision

Recovery stops when `work_templates.category_id` contains values that do not match `work_template_categories`. Those assignments are left unchanged. Do not null them automatically.

Safe procedure:

1. Restore `work_template_categories` if that table is missing.
2. Inspect the orphan `category_id` values.
3. Either restore the missing category rows or, after an explicit shop decision, set only the confirmed orphan ids to null.
4. Rerun the recovery migration.
5. Confirm the library still shows the intended assignments and that apply still works.

Do not use `migrate:fresh` on a shop. Application rollback may leave the additive schema in place. Down on the recovery migration only drops the unique position index.
