# PostgreSQL upgrade strategy

Fresh PostgreSQL installations run the current migration set. Existing PostgreSQL databases keep the migrations they already recorded.

## Rules

- Do not edit a migration that any qualified database has already applied.
- New compatibility work lands in a new dated migration.
- Additive objects use `IF NOT EXISTS` where the engine allows it.
- Destructive repairs require a dedicated migration and a synthetic rehearsal.
- MySQL remains the default engine. These rules do not change a live MySQL installation.

## Current additive PostgreSQL migrations

| Migration | Purpose |
| --- | --- |
| `2026_12_28_010000_add_postgresql_foreign_key_indexes` | Adds missing foreign-key indexes. |
| `2026_12_28_030000_add_postgresql_case_insensitive_user_email` | Adds `LOWER(email)` uniqueness and refuses existing case-variant duplicates. |
| `2026_12_28_040000_add_postgresql_unaccent_extension` | Installs `unaccent` when the migrating role is allowed to create extensions. Search falls back to case-insensitive matching when the extension is absent. |

## If a previously applied migration later changed

1. Inventory `migrations` on the existing database.
2. Compare recorded names with the current files.
3. If a recorded migration's file changed after it ran, write a new migration that brings the live schema to the current shape.
4. Rehearse that upgrade on a restored synthetic copy.
5. Keep the original data and the original `APP_KEY`.

Legacy MySQL import remains available. A MySQL-to-PostgreSQL move uses `scripts/dual-db/transfer.php` after `preflight` and `dry-run`.
