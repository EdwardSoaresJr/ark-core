# Synthetic MySQL-to-PostgreSQL transfer and PostgreSQL recovery

`scripts/dual-db/transfer.php` rehearses data transfer and recovery using local, disposable databases. It requires `--synthetic`, accepts only loopback hosts or the isolated test runner's Unix socket, and requires database names beginning with `ark_`. It is not a live migration tool.

## Connections

Set these variables for `SOURCE` (MySQL), `TARGET` (PostgreSQL), and `RESTORE` (a second PostgreSQL database):

- `ARK_TRANSFER_<ROLE>_HOST`
- `ARK_TRANSFER_<ROLE>_PORT`
- `ARK_TRANSFER_<ROLE>_DATABASE`
- `ARK_TRANSFER_<ROLE>_USERNAME`
- `ARK_TRANSFER_<ROLE>_PASSWORD`

Optionally set `ARK_TRANSFER_APP_KEY` to the synthetic application's key. Reconciliation then decrypts detected Laravel encrypted fields without printing their contents. Preserve the same application key when moving data.

## Transfer

1. Create an empty PostgreSQL database and run the same application migrations used by the MySQL source.
2. Run the dry-run assessment. It inventories the MySQL source, compares table and column sets, checks `unaccent` and `APP_KEY` presence, and writes no data:

```bash
php scripts/dual-db/transfer.php preflight --synthetic
php scripts/dual-db/transfer.php inventory --synthetic
php scripts/dual-db/transfer.php dry-run --synthetic --report=/tmp/ark-dry-run.json
```

3. Immediately capture a baseline if those migrations inserted catalog data:

```bash
php scripts/dual-db/transfer.php baseline --synthetic --path=/tmp/ark-baseline.txt
php scripts/dual-db/transfer.php export --synthetic --path=/tmp/ark-export
php scripts/dual-db/transfer.php import --synthetic --path=/tmp/ark-export --fresh-baseline=/tmp/ark-baseline.txt --report=/tmp/ark-transfer-report.json
php scripts/dual-db/transfer.php verify --synthetic --path=/tmp/ark-export
```

The export is a consistent MySQL snapshot with a SHA-256 checksum for each table. Treat export files as sensitive even when using synthetic data.

Import runs in one PostgreSQL transaction. It refuses a populated target unless the captured fresh baseline still matches. The importing role must own the target tables because the tool temporarily removes and recreates foreign keys to handle cyclic relationships. Recreating each foreign key validates it. Enabled user triggers stop the import rather than silently changing imported data. Generated columns are recalculated by PostgreSQL and then compared.

Reconciliation compares table and column sets, row counts, normalized content, exact financial sums, foreign keys, sequences, and encrypted fields. Sequences also preserve the source's previous auto-increment high-water mark.

## Backup and restore

`pg_dump` and `pg_restore` must be on `PATH`.

```bash
php scripts/dual-db/transfer.php backup --synthetic --path=/tmp/ark-backup.dump
php scripts/dual-db/transfer.php restore --synthetic --path=/tmp/ark-backup.dump
```

Backup uses PostgreSQL custom format and records a checksum and a fingerprint from the same database snapshot. Restore refuses a non-empty database, uses a single transaction, and verifies the restored fingerprint and foreign keys.

For Stancl, back up the central database and every shop database separately while writes are stopped. A complete operational recovery also requires shop storage, installation markers, and the original `APP_KEY`. These database dumps omit ownership and privileges; recreate least-privilege roles and grants after restoring.

## Rollback

The transfer never modifies the MySQL source. If import fails, PostgreSQL rolls back the transaction. Resume by repeating `import` against the unchanged export after confirming the target still matches the captured fresh baseline. If verification after import fails or the rehearsal is abandoned, discard only the disposable target database and continue using the unchanged source. Do not overwrite a database that has received new transactions.

## Historical PostgreSQL upgrades

Previously applied migrations are not re-run. New PostgreSQL migrations are additive: foreign-key indexes, case-insensitive staff email uniqueness, and the optional `unaccent` extension. If an older compatibility branch applied a migration whose later revision changed, compare `migrations` rows with the current files and apply only the missing additive objects. Do not rewrite historical migration files that an existing database has already recorded.

## Limits

- Reconciliation keeps one digest per row in memory and is intended for synthetic rehearsals.
- Views and non-public schemas are not transferred by the MySQL export.
- PostgreSQL cannot store NUL bytes in text or MySQL zero dates; the transfer fails instead of altering those values.
- This procedure does not authorize a production migration.
