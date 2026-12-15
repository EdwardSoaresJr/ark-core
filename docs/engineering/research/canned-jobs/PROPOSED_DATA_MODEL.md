# Proposed data model changes (additive)

**Status:** design proposal — **no migrations in this assignment**.  
Preserve `work_templates` / `work_template_lines` / `created_from_template_id`.

## Phase 1 (minimal)

### work_templates

| Column (illustrative) | Purpose |
| --- | --- |
| `category_key` nullable string | Lightweight category |
| `pricing_policy` enum string default `dynamic` | `dynamic` \| `legacy_line_prices` \| later `fixed_package` \| `mixed` |

Optional: `is_favorite` deferred; use shop_memory later.

### work_template_lines

| Column | Purpose |
| --- | --- |
| `cost_basis` nullable enum | `unknown` \| `verified` \| `estimated` \| `intentional_zero` \| `customer_supplied` — **or** encode unknown as null cost without enum if gates enough |
| `fitment_status` nullable enum | `unknown` \| `confirmed` \| `not_applicable` |
| `preferred_vendor_id` nullable FK vendors | Suggestion only (Phase 1 optional / Phase 2) |
| `preferred_part_number` nullable | Suggestion |

**Phase 1 absolute minimum if owner wants smallest diff:** no new columns — only stop null→0; treat null cost as unknown; intentional zero = explicit 0. Categories can be a simple string on template.

**Cursor lean:** Phase 1 ship **behavior** first; add `category_key` + optional `cost_basis` if presentation needs it; defer package_subtotal to Phase 2.

### RO lines

Prefer **no** new columns in Phase 1: null `part_cost_cents` = unknown. If document gates need a sticky flag after advisor confirms “estimate cost”, use `sourcing_notes` or a later `cost_basis` on RO line mirroring template.

## Phase 2

| Column | Purpose |
| --- | --- |
| `package_subtotal_cents` | Fixed package sell |
| `package_allocation_method` | proportional / labor_first / parts_first / discount_line |
| `fee_in_package` bool | |
| Line `package_eligible` bool | Mixed policy |
| Line type `sublet` allowed in validation | |
| Applicability JSON / normalized keys | Phase 3 ok |

## Not proposed

- Parallel requirements table (unless gates fail)  
- Inventory FKs required on apply  
- Template version history table (defer)  
- Live sync tables  

## Provenance

Keep `created_from_template_id`. Optional later: `applied_pricing_policy`, allocated historical hours JSON on event payload (already partially via operational events).
