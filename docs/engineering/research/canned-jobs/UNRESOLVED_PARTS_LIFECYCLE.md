# Unresolved parts lifecycle specification

**Status:** proposed design — not accepted.  
**Sources:** `ApplyWorkTemplateAction` null→`'0'` (verified); `RepairOrderLinePricing`; `part_cost_cents` nullable; `PartLineSource` (shop vs customer_supplied); profitability inspect uses cost null vs zero differently; Testing Package intentionally $0 package until policy (separate authority).

## Independent states

| State | Meaning | Not the same as |
| --- | --- | --- |
| Unknown acquisition cost | Cost not verified | Intentional zero; customer-supplied |
| Unknown selling price | Sell not established | Matrix pending vs blank |
| Unresolved vehicle fitment | Part identity/fit not confirmed | Cost known for wrong part |
| Known quoted acquisition cost | Vendor/dealer quote for this vehicle | Last-known template cost |
| Historical / estimated cost | Soft hint only | Verified quote |
| Intentional zero cost | Explicit $0 (promo/included) | Null/unknown |
| Customer-supplied | `PartLineSource::CustomerSupplied` | Shop-sourced unknown cost |

These may combine (e.g. known menu sell + unknown cost; unknown sell + unknown cost).

## Existing RO model (inspect before new fields)

Already present and reusable:

- `part_cost_cents` **nullable** — unknown can be null without new column if apply stops coercing.  
- `unit_price_cents`, `pricing_mode` matrix|manual, `matrix_*`, `is_overridden`.  
- `part_source` / procurement states — customer-supplied path exists and is tested.  
- `part_number`, `vendor_name`, `vendor_id` (Vendor 1.0), `sourcing_notes`.

**Gap:** no first-class “fitment unresolved” or “cost confidence” enum; null cost is overloaded; apply path forces `'0'`; GP UI treats `cost === 0` as real zero margin math (`profitabilityInspectCard` requires non-null cost — **zero passes** and shows inflated margin).

## Smallest safe architecture (Cursor lean)

### Phase 1 — prefer ordinary RO lines + honesty flags

1. **Stop** substituting `'0'` when template `part_cost_cents` is null; pass through null into pricing attributes.  
2. If sell is also unresolved, do not invent `$0` sell as “priced”; leave matrix/manual behavior explicit in apply review.  
3. Presentation: when `part_cost_cents === null`, margin/GP = **Unknown** (not 100%). When cost is intentional 0, require explicit marker (see data model — e.g. `cost_basis = intentional_zero` **or** documented convention that only non-null 0 after advisor confirm counts).  
4. **Cursor lean for intentional zero:** store `part_cost_cents = 0` only when advisor/template explicitly sets zero; unknown stays null.  
5. Create ordinary part lines so advisors continue drafting; badge “Needs sourcing”.  
6. **Gates (concern-scoped, not whole RO):**

| Surface | Unresolved included billable sell or unresolved required fitment/cost policy | Other concerns |
| --- | --- | --- |
| Internal estimate worksheet | Allow; show warnings | Unaffected |
| Concern subtotal / GP rollups | Exclude unknowns from “complete” GP; show incomplete badge | — |
| Customer estimate document / portal | **Block send** for that concern’s included scope (or omit lines with clear “pending” only if owner chooses soft mode — lean **block**) | Other concerns may send if complete |
| Customer authorization | Block authorizing unresolved included lines | May authorize other concerns |
| Invoice / close / post | Block including unresolved billable lines in finalized totals | — |
| Reporting | Do not treat unknown cost as zero COGS | — |

7. Known sell + unknown cost (fixed menu part): allow customer presentation of sell **with** internal GP unknown + warning; owner policy may require acknowledge (`D10`).

### Alternative: resolve-before-apply

If Phase 1 cannot safely gate documents: apply review **requires** cost/sell/fitment inputs before creating part lines — never materialize zero-priced parts. Labor/fee lines may still apply.

**Cursor lean:** ordinary lines + null cost + gates (smaller delta than a parallel requirements table). Fall back to resolve-before-apply only if gate audit finds no existing document hook points.

### Not Phase 1

Separate `canned_job_requirements` table; inventory reservation; auto PO.

## Lifecycle

```text
Template part (may lack cost/sell/fitment)
    → Apply review (quick vs incomplete)
    → RO line (ordinary)
         ├─ Source / quote / matrix / manual / customer-supplied
         ├─ Fitment confirmed
         └─ Ready for customer scope
    → Authorize / invoice (gates)
```

Applying canned job never decrements stock or creates PO ([VENDOR_AND_INVENTORY_BOUNDARIES.md](VENDOR_AND_INVENTORY_BOUNDARIES.md)).

## Customer-supplied

Reuse `PartLineSource::CustomerSupplied`. Template may default part_source suggestion; apply sets customer-supplied posture; cost typically N/A for shop COGS; sell may be install labor only. Do not coerce shop cost to 0 as a stand-in.

## Fitment

Phase 1: soft flag / sourcing_notes + UI “fitment unconfirmed”. Phase 3: applicability filters on template. Do not claim VIN fitment from historical similarity alone.

## Historical RO protection

No retroactive rewrite of lines already stored with zero from the bug. Forward-only fix. Optional reporting note that legacy zeros may mean unknown.
