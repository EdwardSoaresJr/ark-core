# Pricing policy comparison

**Status:** proposed design — not accepted.  
**Rule:** no second financial engine — templates author inputs; `RepairOrderLinePricing`, concern billing, tax, shop fees, `EstimateTotalsCalculator` remain authoritative after apply.

Illustrative figures only. Local verification used **$165/hr** shop rate; **$185** is a hypothetical rate change.

## Policy types

### Dynamic

Labor hours without explicit rate → current concern/shop labor defaults. Parts without explicit sell → matrix (or manual posture). Template edits do not rewrite historical ROs. Rate change to $185 affects **new** applies only.

### Fixed (package)

Explicit package **selling subtotal** (pre-tax) that remains until intentionally updated. Component costs remain visible internally. **Not** inferred from today’s per-line `unit_price_cents` (legacy fixed **rate/sell**, ChatGPT + Cursor agree).

### Mixed

e.g. fixed diagnostic labor charge + dynamic parts; or fixed labor package + matrix parts. Each line declares participation in package vs dynamic.

## Package allocation methods (Phase 2 decision)

Target package sell `P`. Eligible component sells before package: `cᵢ`, `C = Σ cᵢ`.

| Method | Idea | Labor revenue effect | Parts revenue effect | Tech metrics risk |
| --- | --- | --- | --- | --- |
| Proportional | `cᵢ' = P * cᵢ / C` (exact cents residual) | Scales with share | Scales with share | Moderate |
| Equal | Split P across n lines | Distorts if unequal value | Distorts | Higher |
| Labor-first | Prefer cutting/boosting labor to hit P | Labor absorbs variance | Parts stabler | High for flat-rate tech |
| Parts-first | Prefer parts | Inverse | Parts absorb | Medium |
| Explicit package discount line | Keep component list prices; add discount line so net = P | Cleaner attribution if discount nontaxable rules defined | Same | Lower distortion |
| Lump-sum customer display | Customer sees one total; internal lines itemized | Display-only | Display-only | None if internals honest |

**Cursor lean for Phase 2 default:** proportional allocation across **eligible** package lines with exact-cent residual **or** explicit package discount line when tax treatment needs transparency — **not** silent labor-only absorption. Owner chooses D8.

Fees: decide `fee_in_package` boolean. Tax: run existing tax engine on post-allocation line cents / postures — do not fork tax logic.

## Worked examples (illustrative)

### Diagnostic dynamic — $165 then $185

1.00h, no template rate → new apply $165 vs $185. Historical RO unchanged.

### Pre-purchase fixed $199.99 / pre-trip $129.99

Configured hours e.g. 1.5. Nominal labor at $165 = $247.50 ≠ package. Package holds $199.99 until edited. Internal cost/hours remain for GP. Allocation per chosen method.

### Vehicle-dependent brakes

Dynamic labor + parts after sourcing. Unknown cost must not show as $0 GP 100%. After quote: matrix/manual per authority.

### Oil + extra fluid

Dynamic or fixed-up-to-N-qty. Extra qty priced by policy (dynamic retail vs package exclusion). Prefer aligning later with Maintenance oil authority rather than duplicating surplus-oil engine in Phase 1.

### Sublet

Cost/sell on sublet line; preferred vendor suggestion; tax/fee per shop rules. Templates gain sublet type in Phase 2.

### Customer-supplied parts

Install labor dynamic/fixed; part sell usually $0 shop sell; not shop COGS.

### Mixed taxable / nontaxable package

Allocate then tax parts/labor per jurisdiction flags. Example from PRICING_EXAMPLES F remains valid as illustration.

### RepairPal / program pricing

Existing menu labor conflict messaging (`LaborRateAuthorityTest`) stays. Fixed package on program concern needs owner rule: package wins vs program rate vs advisor confirm — lean **advisor confirm** when conflict (extend existing flash pattern).

## Effects summary

| | Dynamic | Fixed package | Mixed |
| --- | --- | --- | --- |
| Labor revenue | Tracks rate | May diverge from rate×hours | Per-line |
| Parts revenue | Matrix/manual | Allocated or dynamic subset | Split |
| Gross profit | Needs real costs | Needs real costs; package ≠ cost | Same |
| Tech billed hours | Hours independent of $ rate | Hours still stored | Same |
| Tax/fees | Existing | After allocation | Existing |

## Phase boundary

- **Phase 1:** dynamic + legacy per-line explicit rates/sells; contextual preview via existing calculator; no new package allocator.  
- **Phase 2:** package_subtotal + allocation method + fee inclusion + customer lump-sum option.
