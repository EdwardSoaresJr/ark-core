# Vendor Management 1.0 — Discovery & architecture

**Base:** Core `800d0e7901f09aaf4c63d9d38bb53750162f670d` (production financial-controls tip)  
**Branch:** `feature/vendor-management-1.0`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-vendors`

## Findings

### Current sourcing on repair orders

- `repair_order_lines.vendor_name` is a nullable free-text string (migration `2026_05_31_211510_create_repair_order_lines_table`).
- Part add/edit UI: plain text input in `repair-order-part-line-entry.blade.php` (“Worldpac, NAPA, dealer…”).
- Sublet add/edit UI: **no** vendor field today — only description + cost/sell. Phase 1 adds the same optional vendor selector.
- Pricing / store / update / snapshots / PartsTech import / dealer-quote capture all pass through `vendor_name` text.
- Customer documents optionally surface vendor via presentation settings (`customer_part_vendor`).

### Directory “supplier” is a different domain

- `directory_organizations` with `OrganizationKind::Supplier` (also Dealer, Sublet, …) supports CRM: endpoints, memberships, merge, RO participants / warranty.
- Inline create already exists for Directory orgs (`DirectoryInlineCreateController`).
- **Decision:** Do **not** overload Directory as the parts/purchasing vendor directory. That would compete with Settings Vendors UX and couple procurement to CRM merge/archive semantics.

### Inventory / purchasing

- No general parts inventory, stock, PO, or receiving tables in Core migrations.
- Phase 1 introduces only the vendor master + line FK. Future inventory↔vendor is documented as an associative pivot (not a single FK on inventory).

### Settings / auth / UI reuse

- Settings nav: `resources/views/operations/settings/partials/section-nav.blade.php` (Basic / Optional / Advanced).
- Capability: `ArkCapability::SettingsManage` for directory admin; line authors use `RepairOrdersManage` / estimate manage for select + inline create.
- Searchable listbox chrome: `ops-fin-dropdown*` (CSS + Alpine patterns from PR #373). Vendor selector reuses that visual/behavior language (search, outside click, Escape-before-modal, toggle trigger) without a second native `<select>` pattern.
- Dirty-state: form field changes mark dirty; opening/searching/dismissing without changing `vendor_id` must not.

## Architectural decisions

1. **New shop-scoped `vendors` table** as the single procurement vendor directory (tenancy already isolates shops).
2. **Permanent `vendors.id`**; `name_normalized` unique for duplicate detection (casefold + whitespace collapse). Renames keep the same id.
3. **`repair_order_lines.vendor_id`** nullable FK + **retain `vendor_name` as historical snapshot** written at save from the selected vendor’s name (or cleared). Documents and old rows stay intelligible if the vendor is renamed/deactivated.
4. **Deactivate** (`deactivated_at`) over delete when referenced; inactive vendors stay visible on historical lines, omitted from default pickers.
5. **Categories** optional enum (parts_supplier, parts_distributor, dealership, recycled_parts, machine_shop, sublet_service, equipment_supplies, other) — never required for use.
6. **No secrets** (portal passwords, payment credentials).
7. **Migration:** non-destructive harvest of distinct normalized `vendor_name` values → vendors; set `vendor_id` where exact match; leave ambiguous/empty alone; report unresolved counts; idempotent.
8. **Directory suppliers** remain CRM-only; Settings Vendors is the procurement directory. No automatic sync either way in Phase 1.
9. **Future inventory:** `inventory_item_vendors` (or equivalent) pivot: item_id, vendor_id, vendor_sku, cost, preferred, lead_time — never a single permanent vendor on the item master.

## Material conflicts

None that block implementation. Directory vs Vendors naming overlap is documented and separated by domain.
