# Portable Shop Archive v1

**Complements:** [portable-state.md](./portable-state.md) (full host migration) · [shop-csv-import-v1.md](../imports/shop-csv-import-v1.md) (human CSV)  
**Machine catalog:** `config/shop-archive.php`

Portable Shop Archive is a **machine-restorable**, **validated** bundle of shop business data. It does **not** replace operator volume backup (MySQL data directory + secrets + storage). It is the product path for **leaving hosted SaaS** or **seeding a clean standalone** install without handing operators a raw database dump.

## Archive type and version

| Field | Value |
| --- | --- |
| `archive_type` | `ark.portable_shop_archive` |
| `format_version` | `1` |
| `payload_mode` | `structured_jsonl` |
| `core_format_revision` | `1` (minimum; see manifest) |

Invalid `archive_type`, `format_version`, or `payload_mode` is **refused** at import preview.

## Layout

```text
manifest.json
checksums.sha256
payload/tables/<table>.jsonl
files/<table>/<record-id>-<basename>   # optional binary payloads
README.txt                               # operator summary (optional)
```

### `manifest.json`

Required keys:

- `archive_type`, `format_version`, `payload_mode`, `exported_at` (ISO-8601 UTC)
- `source_kind`: `standalone` \| `hosted_saas`
- `installation_uuid` (optional identity; not a secret)
- `source_tenant_id` (hosted exports only; import binding guard)
- `core_format_revision`
- `tables`: map of table name → `{ path, rows, sha256, columns }`
- `files`: list of `{ path, sha256, bytes, table, record_id }` for exported binaries
- `export_snapshot`: `{ snapshot_at, transaction_isolation, table_row_counts }`
- `attachment_dispositions`: per-reference export outcomes (see schema coverage report)
- `exclusions_applied`: list of policy labels applied at export

Each table bundle path must be under `payload/tables/` and end in `.jsonl`.

### `checksums.sha256`

GNU-style lines: `<sha256>  <relative/path>`. Validated on import.

## SQL vs structured payload (decision)

| Approach | Phase 4 choice |
| --- | --- |
| Raw mysqldump / arbitrary `.sql` | **Rejected.** Importers refuse forbidden extensions and non-structured manifest paths. |
| Structured JSONL per table | **Chosen.** Rows are schema-known, column exclusions are enforceable, checksums are per-file, and importers can re-wrap Laravel-encrypted fields without executing SQL. |

Full-host disaster recovery may still use MySQL backup (see portable-state). Portable Shop Archive targets **business portability**, not inode-perfect clone.

## Compatibility contract

1. Exporters and importers pin the same `format_version` and `core_format_revision`.
2. **Older archives on newer Core:** supported when `core_format_revision` ≥ minimum in `config/shop-archive.php`.
3. **Newer archives on older Core:** refused at manifest validation.
4. SaaS Stancl advances `ark/core` deliberately; Stancl PR documents the Core git SHA pin.

## Portable secret envelopes (encrypted business fields)

Some shop columns are Laravel-encrypted at rest. Customer portability **must not** require the source installation `APP_KEY` on import.

| Piece | Location |
| --- | --- |
| Per-archive transport key | `manifest.portable_secrets.transport_key_b64` (32 random bytes; **not** the source `APP_KEY`) |
| Envelope prefix | `ark.portable_secret.v1:` |
| Payload | Base64 JSON `{v, iv, tag, ct}` — AES-256-GCM over the decrypted secret |

**What this is not:** The transport key encrypts **individual JSONL secret fields** inside the archive. It is **not** whole-archive encryption. Anyone who possesses the ZIP can read `portable_secrets` from `manifest.json` and decrypt every portable envelope in the payload. The source installation `APP_KEY` **never** leaves the source host.

**Export (source app):** decrypt with source `APP_KEY`, write portable envelope into JSONL.  
**Import (destination):** validate envelope + manifest transport key, decrypt envelope, re-encrypt with destination `APP_KEY` only.

Optional future enhancement: customer-supplied AEAD key for entire ZIP at rest (not implemented in v1).

Legacy JSONL that still contains raw Laravel ciphertext (`eyJpdiI6…`) is refused on the portable import path. Full-host volume restore may still use `--legacy-host-source-app-key` on `ark:shop-archive-import` (distinct from customer portability).

## Security and confidentiality

- Path traversal (`..`), absolute paths, and symlink entries are refused.
- Restricted columns (password, token, secret patterns) must not appear in payloads.
- Hosted import may require `source_tenant_id` to match the bound tenant (cross-tenant refused).
- Standalone apply refuses nonempty operational probe tables (`customers`, `repair_orders`, `vehicles`). There is no v1 override flag.
- Binary attachments are hash-verified against `manifest.files` and written only under configured private `storage/app` roots (never public `/storage`).
- A downloaded archive ZIP contains sensitive business information. Store it securely and restrict access.
- Portable field envelopes are **not** whole-archive confidentiality encryption. The ZIP is **not** password-encrypted in v1.
- Optional customer-controlled passphrase encryption of the entire archive remains a future enhancement.

## Operator commands (standalone Core)

```bash
php artisan ark:shop-archive-import /path/to/archive.zip --preview
php artisan ark:shop-archive-import /path/to/archive --apply --force
```

## SaaS export

Hosted shops keep **CSV ZIP** at `/app/data-export`. Portable archive export is an additional async job (Stancl) using these Core format types.

## E2E gaps

See [shop-archive-e2e-gaps.md](./shop-archive-e2e-gaps.md). Phase 4 foundation does **not** claim complete synthetic shop migration yet.