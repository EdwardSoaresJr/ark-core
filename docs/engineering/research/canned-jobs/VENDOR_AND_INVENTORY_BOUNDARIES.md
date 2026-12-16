# Vendor and inventory boundaries for canned jobs

## Vendor Management 1.0 (merged)

Shop `vendors` directory; RO lines may store `vendor_id` + immutable snapshot `vendor_name`. Directory suppliers remain CRM-only. See Vendor Management evidence under `docs/engineering/evidence/vendor-management-1.0/`.

**Templates today:** no vendor fields on `WorkTemplateLine`.

### Proposed boundary (not implemented)

| Concept | Belongs on |
| --- | --- |
| Preferred / default sourcing suggestion | Template line (optional FK → vendors) |
| Vendor part number suggestion | Template line (optional string) |
| Last known acquisition cost | Template line or derived hint — **not** treated as verified quote |
| Actual acquisition vendor | RO line at source/purchase time |
| Historical vendor name | RO line snapshot |

Deactivated vendors: remain meaningful on historical RO lines; not offered as active new sources (existing integrity).

Do **not** create a second supplier directory for canned jobs.

## Future inventory (not implemented)

Authoritative direction: [`docs/engineering/evidence/vendor-management-1.0/FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md`](../../evidence/vendor-management-1.0/FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md)

- Inventory item may have many vendors (associative).  
- Preferred vendor flag on pivot.  
- RO line is the transaction.

### Distinctions for canned-job parts

| Kind | Meaning |
| --- | --- |
| Generic requirement | “Front pad set” — fitment/cost unknown |
| Catalog / quote part | Identified for vehicle; cost known |
| Inventory item | Stocked SKU |
| Purchased / reserved / consumed | Later lifecycle |

### Lifecycle (proposed)

| Event | Inventory side effect |
| --- | --- |
| Apply canned job | Create RO part lines / requirements only — **no** decrement, PO, or reservation |
| Advisor sources / selects stock | Availability check; optional reservation |
| Authorization / scheduling (owner policy) | Possible reservation |
| Receiving | Stock increase |
| Work completion / consumption | Decrement / consumption posting |
| Returns / cores / credits | Separate modules |

Applying a canned job must never auto-create purchase orders.

## PartsTech / dealer quotes

Future resolution paths for placeholders; Core must not hard-depend on proprietary SDKs for fundamental canned jobs (product boundary). Manual entry and vendor quote capture remain valid.
