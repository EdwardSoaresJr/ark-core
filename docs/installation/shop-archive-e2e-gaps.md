# Portable Shop Archive — remaining E2E work

Core **row apply**, field catalog, attachment restore, financial reconciliation, staged import recovery, installer UI entry, and CLI parity landed in PR #330. Synthetic proof across Stancl export → destroy → import is still open.

## Implemented in Core (PR #330)

| Capability | Status |
| --- | --- |
| `config/shop-archive-fields.php` field-level allowlist | Done |
| JSONL row apply with FK validation + sequence reconcile | Done |
| Clean-destination guard (no `--allow-nonempty`) | Done |
| Staged import state file + retained archive | Done |
| Attachment copy under `storage/app/portable-import/` | Done |
| Ledger fixed-point reconciliation on apply | Done |
| Portable secret envelopes (no source `APP_KEY` on import) | Done (Core); Stancl export wiring in #416 |
| Installer `/setup` import path + `ShopArchiveImportService` | Done |

## Still not end-to-end

| Gap | Owner |
| --- | --- |
| Full JSONL row export from live shop DB | Stancl job + Core writer |
| Binary per-file checksums in manifest | Exporter |
| Row-level mapping for every optional table edge case (evidence graph, workstations) | Core hardening |
| Storage path rewrite from `portable-import/` into live document paths | Core importer v1.1 |
| Migration version alignment smoke after import | Core rehearsal |
| Staff invite email workflow post-import | Core + operator UX |
| Communications / Shop entitlements stripping on exit | Stancl export filters |
| Signed secure download + retention for export artifacts | Stancl |
| Proof harness: synthetic shop → export → destroy → import → verify RO/media | Shared rehearsal (non-prod) |

## Verification target (future)

Mirror [portable-state.md](./portable-state.md) stranger-box test using **archive only** (no raw MySQL volume), with synthetic data.

**Release state:** Core importer implemented — not `DEPLOYED AND HEALTHY` until merged and shop release cutover runs.