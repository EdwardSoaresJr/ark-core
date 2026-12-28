# PostgreSQL Core query audit

## Coverage

Audited Core application code in `app`, `routes`, `config`, `bootstrap`, and `resources` for raw SQL, driver-specific branches, JSON operations, booleans, grouping, date functions, text search, sorting, locks, upserts, timestamps, metadata inspection, and data types. The initial scan covered 3,508 PHP files. Installer code and `database/migrations` are outside this audit. This is a generic database compatibility change in public Core.

## Changes

- **Text search:** 138 builder `LIKE` conditions now use Laravel `whereLike`, `orWhereLike`, or `whereNotLike`, which compile to case-insensitive `ILIKE` on PostgreSQL. Customer name concatenation, numeric invoice searches, JSON logo-reference checks, and escaped work-template searches retain their existing matching behavior.
- **Equality:** PostgreSQL lookups for customer email, vehicle VIN and plate imports, vehicle intake, staff login, and password reset match case-insensitively. Login and reset lookups try an exact match first.
- **Sorting:** Boolean ordering conditions use `CASE` on PostgreSQL so null placement and priority ordering match MySQL.
- **Transactions and locks:** Seven duplicate-recovery writes use PostgreSQL savepoints so the surrounding transaction remains usable after a unique-constraint error. Payment collection reservations explicitly use `READ COMMITTED`. Archive exports establish and verify `REPEATABLE READ` inside the PostgreSQL transaction.
- **Archives and imports:** Archive imports inspect destination PostgreSQL columns to convert boolean values and encode JSON arrays. Sequence reconciliation advances PostgreSQL sequences without moving them backwards. The legacy reader uses Laravel schema metadata on PostgreSQL and binds a boolean for active invoice revisions.
- **Diagnostics and reference data:** The operational clock reads PostgreSQL time and timezone settings. The RTE labor importer uses chunked inserts on PostgreSQL and `TRUNCATE ... RESTRICT`, preventing cascading deletion of dependent tables. MySQL retains `LOAD DATA LOCAL INFILE`.

## Dialect helper

`App\Support\Database\DatabaseDialect` is a stateless public helper. It resolves the connection on every call, so tenant connection switches are respected. The optional source can be a connection, query builder, Eloquent builder, relation, model, or connection name; omitting it uses the default connection.

| Method | Purpose |
| --- | --- |
| `connection`, `isPostgres` | Resolve a connection and detect PostgreSQL. |
| `text`, `likeOperator` | Produce a text cast or the case-insensitive pattern operator. |
| `whereEqualText`, `firstByText` | Match text case-insensitively on PostgreSQL, and accent-insensitively when `unaccent` is installed. |
| `whereFoldedLike`, `orWhereFoldedLike`, `hasUnaccent` | Search text with the same folding rules used for equality. |
| `conditionOrder`, `boolean` | Convert ordering conditions and 0/1 boolean values. |
| `withSavepoint` | Run a recoverable write inside a nested PostgreSQL transaction. |
| `currentSchema`, `tableNames`, `advancePostgresSequence` | Resolve the active schema or database, list only those tables and views, and reconcile imported PostgreSQL IDs. |

SQL fragments passed to `text` and `conditionOrder` must be trusted application expressions.

## Unchanged portable behavior

JSON filters use Laravel JSON query methods. Date filters use Laravel date methods or bound ranges. Grouped queries select grouped columns or aggregates. Row locks and upserts use Laravel `lockForUpdate`, `sharedLock`, `upsert`, and `insertOrIgnore`. Financial `ROUND` expressions were retained; both MySQL and PostgreSQL round decimal halfway values away from zero. MySQL and SQLite branches remain in place where the original engine-specific behavior was required.

## Verification

Verified with synthetic data on isolated PostgreSQL 17, MySQL 8.4, and SQLite. The focused dialect checks passed 13/13 on PostgreSQL and MySQL. SQLite passed 11/13 because of the two pre-existing limitations listed below. The fully migrated PostgreSQL and MySQL schemas each passed 13/13 application checks covering customer, vehicle, and directory search, imports, reports, archive snapshots, archive value conversion, sequences, and duplicate notifications.

## Remaining differences

- Priority customer, vehicle, directory, repair-order, communications, and duplicate searches fold case, and fold accents on PostgreSQL when `unaccent` is installed. Other direct equality lookups and unique constraints can still differ from MySQL `utf8mb4_unicode_ci`. Folded comparisons cannot use ordinary indexes on those columns.
- Default `last_name` sorting can still differ: MySQL `utf8mb4_unicode_ci` and PostgreSQL `C` locale order mixed-case names differently. `LOWER(last_name)` produced the same order in the synthetic fixture.
- PostgreSQL places null values last in ascending order and first in descending order by default; MySQL does the opposite. Explicit null-ordering expressions were converted. Plain column sorts retain each engine's default.
- Customer search uses `CONCAT`, which SQLite does not provide by default. The legacy ARK SMS reader uses `SHOW TABLES` outside PostgreSQL. Both are pre-existing SQLite limitations.
- `WorkTemplateApplyLock` relies on PostgreSQL's default `READ COMMITTED` isolation. A non-default PostgreSQL session isolation level would affect that lock.
- A complete MySQL-to-PostgreSQL archive round trip and the full application test suite on both engines remain necessary before release.
