# Portable Shop Archive — schema coverage report

**Authority:** `config/shop-archive.php`, `config/shop-archive-fields.php`  
**Human matrix:** [shop-archive-coverage-matrix.md](./shop-archive-coverage-matrix.md)

This report states what v1 export/import actually covers versus full Core shop schema. It is meant for operators and reviewers — not a promise of completeness beyond the catalog.

## Phase 1 portable tables (structured JSONL)

| Table | Disposition | Files | Notes |
| --- | --- | ---: | --- |
| `customers` | **supported** (required) | no | |
| `vehicles` | **supported** (required) | no | |
| `repair_orders` | **supported** (required) | no | |
| `repair_order_concerns` | **supported** (required) | no | |
| `repair_order_lines` | **supported** (required) | no | |
| `repair_order_ledger_entries` | **supported** (required) | no | Financial aggregates reconciled on import |
| `appointments` | **supported** (optional) | no | |
| `estimate_documents` | **supported** (optional) | yes | Row metadata + optional `pdf_path` under `files/estimate_documents/` |
| `documents` | **supported** (optional) | yes | `storage_path` → `files/documents/`; missing file **fails** export when referenced |
| `inspections` | **supported** (optional) | no | |
| `inspection_items` | **supported** (optional) | no | |
| `inspection_item_measurements` | **supported** (optional) | no | |
| `inspection_item_photos` | **supported** (optional) | yes | `storage_path` required when present |
| `evidence` | **supported** (optional) | yes | RO evidence bytes via `storage_path` → `files/evidence/` |
| `evidence_attachments` | **supported** (optional) | no | Join rows only; bytes on `evidence` |
| `conversations` | **supported** (optional) | no | Historical transcript parent rows |
| `conversation_participants` | **supported** (optional) | no | Participant display and customer link |
| `conversation_messages` | **supported** (optional) | no | Message body and channel metadata (no live transport) |
| `conversation_message_attachments` | **supported** (optional) | yes | Local `storage_path` bytes under `files/conversation_message_attachments/`; provider URLs/SIDs omitted |
| `shop_settings` | phase 2 | no | Catalogued; non-secret keys only when enabled |
| `staff_users` | phase 2 | no | Passwords excluded |

## Material categories not in v1 portable archive

| Category | Representative tables / storage | Disposition |
| --- | --- | --- |
| Hosted communications transport state | provider URL/SID columns, live SMS/MMS senders | **excluded** — historical rows and local attachment bytes export; re-wire messaging on destination |
| Platform pairing / OAuth / sessions | excluded tables in catalog | **excluded by policy** |
| Integration credentials | column pattern exclusions | **excluded** — re-enter on destination |
| Hosted-only tenancy linkage | `domains`, central billing | **excluded** |

## Attachment disposition model (export)

Recorded under `manifest.attachment_dispositions[]` and enforced before zip:

| Disposition | Completes archive? |
| --- | :---: |
| `successfully_exported` | yes |
| `optional_missing` | yes (catalog marks table `attachment_required: false`) |
| `required_missing` | **no** |
| `unsupported_storage_backend` | **no** |
| `access_failure` | **no** |
| `exceeds_size_limit` | **no** (customer-facing MiB message) |
| `modified_during_export` | **no** |
| `copy_hash_failure` | **no** |

## Field-level coverage

Every exported column must appear in `config/shop-archive-fields.php`. Columns matching `excluded_column_patterns` are omitted. Import preview refuses unknown columns.

Gaps called out in engineering rehearsal (not hidden):

- Evidence visibility history (`evidence_visibility_history`) — link + byte rows only
- Workstation / catalog seed alignment after import
- Conversation reads, pins, collaboration audit, and call/voicemail session rows (transcript parents + attachments only)
- Live path rewrite from `portable-import/` staging (importer maps into `storage/app` private roots; see `ShopArchiveAttachmentMapper`)