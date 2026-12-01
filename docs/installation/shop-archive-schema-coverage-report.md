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
| `estimate_documents` | **supported** (optional) | partial | Row metadata only; `pdf_path` binaries not in v1 file bundles |
| `documents` | **supported** (optional) | yes | `storage_path` → `files/documents/`; missing file **fails** export |
| `inspections` | **supported** (optional) | no | |
| `inspection_items` | **supported** (optional) | no | |
| `inspection_item_measurements` | **supported** (optional) | no | |
| `inspection_item_photos` | **supported** (optional) | yes | `storage_path` required when present |
| `evidence_attachments` | **supported** (optional) | join only | Link rows; **no path column** — does not carry RO media bytes |
| `shop_settings` | phase 2 | no | Catalogued; non-secret keys only when enabled |
| `staff_users` | phase 2 | no | Passwords excluded |

## Material categories not in v1 portable archive

| Category | Representative tables / storage | Disposition |
| --- | --- | --- |
| RO evidence media (photos, video) | `evidence.storage_path` | **unsupported** — export `evidence` table not in v1 catalog; CSV README still applies |
| Communications MMS/SMS attachments | `conversation_message_attachments` | **unsupported** — hosted Shop product; not in `ShopDataExport::TABLES` |
| Estimate/invoice PDF binaries | `estimate_documents.pdf_path` | **unsupported file bundle** — metadata row may export; PDF bytes not copied in v1 |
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

- Evidence graph (`evidence`, visibility history) beyond link table
- Workstation / catalog seed alignment after import
- Communications transcript and attachment store
- Live path rewrite from `portable-import/` staging (importer maps into `storage/app` private roots; see `ShopArchiveAttachmentMapper`)