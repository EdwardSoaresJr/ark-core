# Proposed data model changes (additive)

**Status:** design proposal — **no migrations in this assignment**.  
Preserve `work_templates` / `work_template_lines` / `created_from_template_id`.

## Phase 1 (minimal)

See Phase 1 review packet for capability/schema sequencing. Categories are organizational only (D6).

### canned-job categories (proposed)

Stable `key`, display `name`, `position`, `archived_at`. Seed the 12 owner categories. Not `ShopSettings.labor_categories`.

### work_templates

| Column (illustrative) | Purpose |
| --- | --- |
| `category_key` nullable string | Organizational category; null = uncategorized |
| `pricing_policy` enum string default `dynamic` | `dynamic` \| `legacy_line_prices` \| later `fixed_package` \| `mixed` |

Optional: `is_favorite` deferred; use shop_memory later.

### work_template_lines

| Column | Purpose |
| --- | --- |
| `cost_basis` nullable enum | `unknown` \| `verified` \| `estimated` \| `intentional_zero` \| `customer_supplied` — **or** encode unknown as null cost without enum if gates enough |
| `fitment_status` nullable enum | `unknown` \| `confirmed` \| `not_applicable` |
| `preferred_vendor_id` nullable FK vendors | Suggestion only (Phase 1 optional / Phase 2) |
| `preferred_part_number` nullable | Suggestion |

I0 already shipped RO-line readiness columns. Phase 1 product still needs the category store and nullable `category_key`. Template `cost_basis` remains optional if I0 apply-time bases are enough.

### RO lines

I0 added readiness columns. Phase 1 must not rewrite historical RO money.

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
