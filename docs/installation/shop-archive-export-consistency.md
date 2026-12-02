# Portable Shop Archive — export consistency

**Related:** [portable-shop-archive-v1.md](./portable-shop-archive-v1.md) · SaaS `ShopDataExport` (CSV)

## Two owner-facing exports

| Export | Audience | Shape | Restore path |
| --- | --- | --- | --- |
| CSV ZIP (`ShopDataExport`) | Human spreadsheet / accountant | One `.csv` per table + README | Manual / future tooling |
| Portable Shop Archive v1 | Machine restore to Core | `manifest.json` + JSONL + checksums + files | `ark:shop-archive-import` |

Both run in the **shop tenant context** and share the same **business table inventory** for Phase 1.

## Snapshot consistency (implemented)

A portable archive is **complete** only when database rows, attachment bytes, and financial aggregates describe **one** snapshot.

### Database

1. Exporter sets **MySQL/MariaDB** `TRANSACTION ISOLATION LEVEL REPEATABLE READ` immediately before `BEGIN`.
2. At transaction start, exporter records `manifest.export_snapshot`:
   - `snapshot_at` (UTC ISO-8601)
   - `transaction_isolation` (verified `REPEATABLE READ` on MySQL)
   - `table_row_counts` for every exported business table
3. After all JSONL is written **inside the same transaction**, row counts are re-read; any drift → **export fails** (concurrent write).
4. After `COMMIT`, row counts are checked again; drift → **export fails** (restart in quiesced window).

SQLite testing uses the same count checks without RR enforcement (`transaction_isolation: NOT_APPLICABLE`).

### Attachments

Database snapshot alone does not cover files. For each referenced `storage_path` (per catalog):

1. Copy only from **local path-backed** disks (`Storage::disk()->path()`).
2. Hash source before/after copy; mismatch → `modified_during_export` → **fail**.
3. Missing required file → `required_missing` → **fail** (not silent row-only export).
4. Dispositions are listed in `manifest.attachment_dispositions`.

Attachment export uses `App\Ark\ShopArchive\ShopArchivePortableAttachmentExporter` (Core); Stancl `ShopArchiveExportService` invokes it.

### Financial aggregates

`manifest.financial_aggregates` sums ledger and line totals from the **same staged JSONL** written in the DB transaction (`snapshot_consistent: true`). Import reconciliation compares destination DB totals to manifest.

## Quiescence and read-only shops

Exports are intended while the shop is **read-only** (SaaS recovery / lapsed subscription) or during a documented maintenance window. Read-only mode blocks application writers; background jobs that still mutate data will trigger snapshot drift checks.

`exported_at` on the manifest is zip assembly time; `export_snapshot.snapshot_at` is the DB snapshot anchor.

## Stancl job shape

1. Owner triggers async export (authenticated).
2. Job runs `ShopArchiveExportService::build()` — JSONL, attachments, snapshot metadata, checksums, Core verifiers, zip.
3. Private staging `storage/app/private/shop-archive-exports/{tenant}/{uuid}.zip`.
4. Signed download token delivery (existing Phase 4 controller).

## Import symmetry

Importer validates manifest ↔ checksums ↔ JSONL counts before any write. Apply restores attachments under authorized private routes (not public `/storage`). See [shop-archive-schema-coverage-report.md](./shop-archive-schema-coverage-report.md) for unsupported categories.