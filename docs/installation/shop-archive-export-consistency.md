# Portable Shop Archive — export consistency

**Related:** [portable-shop-archive-v1.md](./portable-shop-archive-v1.md) · SaaS `ShopDataExport` (CSV)

## Two owner-facing exports

| Export | Audience | Shape | Restore path |
| --- | --- | --- | --- |
| CSV ZIP (`ShopDataExport`) | Human spreadsheet / accountant | One `.csv` per table + README | Manual / future tooling |
| Portable Shop Archive v1 | Machine restore to Core | `manifest.json` + JSONL + checksums + files | `ark:shop-archive-import` |

Both run in the **shop tenant context** and share the same **business table inventory** for Phase 1.

## Consistency rules (v1)

1. **Same row counts** for shared tables when both exports run in the same quiesced window (no concurrent writes).
2. **Same column exclusions:** CSV strips sensitive columns via regex; archive uses `ShopArchiveExclusionPolicy` with the same patterns from `config/shop-archive.php`.
3. **File attachments:** CSV embeds files under `files/<table>/`; archive uses the same relative layout with per-file checksums in a future exporter pass (foundation validates structure only).
4. **Manifest row counts** must match JSONL line counts; reconciliation hook compares them on import preview.
5. **No secrets in either export.** Restricted credential columns are omitted, not redacted placeholders.

## Quiescence

Exports should run with the shop **read-only** (SaaS recovery period) or during a documented maintenance window on standalone. The archive records `exported_at` in UTC; operators accept up to one export window of drift otherwise.

## Stancl job shape (foundation)

1. Owner triggers async export (authenticated).
2. Job builds manifest + JSONL via Core catalog (not yet full row writer in Phase 4).
3. Job writes checksums and zips bundle.
4. Secure delivery (signed URL / recovery storage) — stub in Phase 4 PR.

## Import symmetry

Importer validates manifest ↔ checksums ↔ JSONL counts before any write. Apply phase (future) maps JSONL rows into Core Eloquent/DB with idempotent keys and re-wraps `portable_encrypted_columns` under destination `APP_KEY`.