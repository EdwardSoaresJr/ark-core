# Future inventory ↔ vendor relationship

Phase 1 ships only the shop `vendors` master and optional `repair_order_lines.vendor_id`.

## Principles

- An inventory item is **not** owned by a single vendor.
- An inventory item may be purchased from **many** vendors.
- A repair-order line is a **transaction** and may reference the vendor used for that acquisition (`vendor_id` + snapshot `vendor_name`).
- Prefer an associative table over a permanent `vendor_id` on the inventory item master.

## Proposed pivot (not implemented in Phase 1)

`inventory_item_vendors` (name illustrative):

| Column | Purpose |
| --- | --- |
| `inventory_item_id` | Stocked part |
| `vendor_id` | FK → `vendors` |
| `vendor_sku` | Vendor-specific part number |
| `unit_cost_cents` | Vendor-specific acquisition cost |
| `preferred` | Preferred vendor flag |
| `lead_time_days` | Optional availability / lead time |
| `notes` | Optional |

Unique `(inventory_item_id, vendor_id)`.

Later modules (POs, receiving, returns, cores, credits, AP) reference `vendors.id` directly.
