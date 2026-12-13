# Next Core assignment — Vendor management

**Status:** Recorded only. Not implemented in PR #373 / this release.  
**Recorded:** 2026-12-12  
**After:** Financial controls (PR #373) owner acceptance and release.

## Intent

Centralized, shop-specific vendor directory as a shared foundational Settings resource — not a repair-order-only lookup.

## Requirements to preserve

- Vendor creation, editing, searching, and deactivation in Settings
- Searchable selection in part and sublet editors
- Inline **Add New Vendor** action
- Automatic selection of newly created vendors
- Preservation of unsaved line-item information
- Existing supplier data migration assessment
- Permanent vendor IDs and historical associations
- Future inventory and stock integration
- Multiple vendors per stocked item
- Preferred vendors and vendor-specific acquisition costs
- Future purchase orders, receiving, replenishment, returns, cores, and credits

## Boundaries

Separate Core feature branch and PR. Do not fold into financial-controls cutover.
