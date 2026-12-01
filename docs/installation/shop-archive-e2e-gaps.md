# Portable Shop Archive — remaining E2E work

Phase 4 **foundation** (this PR) ships format validation, policy guards, staged importer preview, and SaaS export scaffolding. It does **not** complete synthetic shop migration.

## Not yet implemented

| Gap | Owner |
| --- | --- |
| Full JSONL row export from live shop DB | Stancl job + Core writer |
| Binary file checksums in manifest | Exporter |
| Row-level insert / upsert on standalone apply | Core importer apply phase |
| Storage file restore under `storage/app` | Core importer |
| `APP_KEY` decrypt-then-reencrypt for portable fields | `ShopArchivePortableFieldRewrap` full implementation |
| Migration version alignment after import | Core (migrate + reconcile) |
| Staff password invite / reset workflow post-import | Core + operator UX |
| Communications / Shop entitlements stripping on exit | Stancl export filters |
| Signed secure download + retention for export artifacts | Stancl |
| Proof harness: synthetic shop → export → destroy → import → verify RO/media | Shared rehearsal (non-prod) |

## Verification target (future)

Mirror [portable-state.md](./portable-state.md) stranger-box test using **archive only** (no raw MySQL volume), with synthetic data.

**Release state:** Foundation only — not `DEPLOYED AND HEALTHY`.