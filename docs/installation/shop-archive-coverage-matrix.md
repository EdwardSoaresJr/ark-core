# Portable Shop Archive — coverage and exclusion

**Authority (machine-readable):** `config/shop-archive.php`  
**Format:** [portable-shop-archive-v1.md](./portable-shop-archive-v1.md)

## Business-data coverage

Phase 1 required bundles align with SaaS human CSV export (`ShopDataExport::TABLES`).

| Table | Phase | Required in v1 | Files | Notes |
| --- | ---: | :---: | :---: | --- |
| `customers` | 1 | yes | no | |
| `vehicles` | 1 | yes | no | |
| `repair_orders` | 1 | yes | no | |
| `repair_order_concerns` | 1 | yes | no | |
| `repair_order_lines` | 1 | yes | no | |
| `repair_order_ledger_entries` | 1 | yes | no | |
| `appointments` | 1 | no | no | Included when present |
| `estimate_documents` | 1 | no | yes | Optional `pdf_path` bytes |
| `documents` | 1 | no | yes | Under `files/documents/` |
| `inspections` | 1 | no | no | |
| `inspection_items` | 1 | no | no | |
| `inspection_item_measurements` | 1 | no | no | |
| `inspection_item_photos` | 1 | no | yes | |
| `evidence` | 1 | no | yes | RO proof media |
| `evidence_attachments` | 1 | no | no | Join to `evidence` |
| `conversations` | 1 | no | no | Historical transcript threads |
| `conversation_participants` | 1 | no | no | |
| `conversation_messages` | 1 | no | no | |
| `conversation_message_attachments` | 1 | no | yes | `storage_path` under `files/conversation_message_attachments/` |
| `directory_organizations` | 1 | no | no | Contacts directory; `merged_into_id` not portable (audit in `directory_merge_events`) |
| `directory_people` | 1 | no | no | |
| `directory_endpoints` | 1 | no | no | Phone/email/address/website; `owner_type` is `person` or `organization` |
| `directory_organization_memberships` | 1 | no | no | |
| `customer_contact_assignments` | 1 | no | no | |
| `repair_order_participants` | 1 | no | no | |
| `repair_order_contact_overrides` | 1 | no | no | Per-RO recipient routing only |
| `directory_merge_events` | 1 | no | no | Merge audit |
| `scoped_notes` | 1 | no | no | |
| `scoped_note_links` | 1 | no | no | |
| `shop_settings` | 2 | no | no | Non-secret keys only |
| `staff_users` | 2 | no | no | Passwords excluded; reset on import |

Completeness verifier enforces **required** rows in the manifest; optional tables may be absent.

**Schema honesty:** See [shop-archive-schema-coverage-report.md](./shop-archive-schema-coverage-report.md) for material not in the portable catalog (live comms transport, call sessions, etc.).

## Restricted data exclusions

### Never exported (tables)

Listed in `config/shop-archive.php` → `excluded_tables` (sessions, queue, cache, OAuth tokens, platform pairing tokens, QZ cert private material, etc.).

### Never exported (columns)

Column names matching `excluded_column_patterns` (password, token, secret, api_key, card_number, …).

### Restricted categories (documented)

| Category | Intent |
| --- | --- |
| `authentication_secrets` | Credentials and 2FA material |
| `payment_credentials` | Card / vault secrets |
| `integration_credentials` | Third-party keys (re-enter on destination) |
| `platform_infrastructure` | SaaS central / tenancy linkage |
| `communications_provider_state` | Hosted SMS/voice secrets (Shop product) |

Import preview fails closed if a restricted column appears in any JSONL row.