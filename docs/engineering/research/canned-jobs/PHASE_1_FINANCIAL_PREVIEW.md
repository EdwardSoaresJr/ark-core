# Phase 1 financial authority and preview contract

**Status:** Architecture contract for independent review. I0 invariants remain mandatory.  
**No second calculator.**  
**Do not silently redefine existing RO financial snapshot semantics.**  
**Correction for review:** [required LaborAuthority minima correction](#required-correction-for-architecture-review). That correction is separate from Phase 1a and does not authorize a pricing-engine rewrite. The nullable tax fallback is the same: tracked, not changed in 1a.

## I0 invariants (must not regress)

- Unknown acquisition cost ≠ $0 COGS; margin/GP Incomplete when costs unknown.
- Unresolved sell ≠ intentional zero.
- Known sell + unknown cost requires acknowledgment before customer estimate.
- Fitment `required_unresolved` blocks customer documents; informational unknown does not invent applicability.
- Shared posting/invoice/auth/token gates via `BillableWorkReadiness`. `RepairOrderPosting` remains the posting authority.
- Historical recall: work-group observations, hundredths allocation, server re-resolve.
- Apply-and-detach: editing a template never rewrites existing RO money.
- Terminal ROs cannot be edited or applied to.
- Issued estimates/invoices stay snapshots.

## Frozen vs live policies on an existing RO

New ROs stamp profiles in `RepairOrder` `creating` when the corresponding attribute is absent. Existing ROs are never backfilled.

| Policy | Where stored | Frozen when | Still live |
| --- | --- | --- | --- |
| Labor rates | `labor_pricing_profile.rates` | Stamp schema ≥ 2 (`hasFrozenRates()`). `LaborAuthority::resolvePolicyRate` uses frozen cell rates. | Unstamped / schema 1 rates: as-of `opened_at` policy, then live policy resolver. |
| Labor rounding | `labor_pricing_profile.rates[*].rounding_rule` | Stamp schema ≥ 3 (`hasFrozenRounding()`). `LaborAuthority::resolveRoundingRule` uses frozen cell rounding. | Schema 1–2: live `labor_rounding` matrix, then **live** category `rounding_rule`. |
| Category `minimum_hours` | Copied into `labor_pricing_profile.labor_categories` at stamp | **Stored on the stamp, not read by `LaborAuthority::resolveForLine`.** Resolve uses live `ShopSettings::laborCategoryByKey()['minimum_hours']`. | **Live today** on every new labor resolve, including stamped ROs. |
| Category name / existence / default category | Live `ShopSettings::laborCategories()` | Stamp stores names, but resolve looks up the live category. Missing live key falls back to live default. | Live. |
| Work-type / operation-class map | Live `LaborWorkTypeMatrix` + `operations` table | Frozen rate lookup uses that live map to pick a stamp cell. | Live map can change which frozen cell is selected. |
| Apply default labor category | Live `ShopSettings::laborDefaultsForConcern` → `laborDefaultsForBillingPosture` | Rate shown in that helper may still be a live policy rate; apply then re-resolves through `LaborAuthority` with the RO. | Live category key for customer-pay (shop default category). Warranty/comeback keys are constants. |
| Billing-class minimum fees | `labor_pricing_profile.billing_minimums` | `ApplyBillingClassMinimumsAction` uses the stamp. | Unstamped legacy ROs have no billing-class minimums. |
| Parts matrices / commercial discounts | `commercial_pricing_profile` schema 2 matrices | Stamped ROs: `RepairOrderPricingContext::partsMatrixByKey` and `RepairOrderConcern::defaultPartsMatrix` refuse live shop matrices. | Living unstamped ROs may fall back. Terminal unstamped ROs must not invent commercial rules. |
| Tax | `tax_profile` | Context uses stamp when present. | Living unstamped: live fallback. Terminal missing stamp: context leaves tax null; `EstimateTotalsCalculator::recalculateRepairOrder` currently does `$pricingContext->taxProfile() ?? TaxProfile::fromShopSettings($settings)`. That calculator fallback is a pre-existing snapshot risk. Phase 1 must not widen it. |
| Shop fees | `shop_fee_profile` | Context uses stamp when present. | `RepairOrderPricingContext::shopFeeProfile()` falls back to live settings if the context fee is null. |
| Existing line rate snapshot | `repair_order_lines.labor_rate_cents` | `LaborAuthority` preserves snapshot when category unchanged and no reprice/override. | New lines resolve as above. |
| Issued documents | estimate/invoice snapshots | Historical documents stay frozen. | Recalc of an open RO uses current line money + RO profiles. |

Preview and apply must call the same `RepairOrderLinePricing` + `LaborAuthority` + `EstimateTotalsCalculator` path. Until a reviewed correction lands, preview **matches current apply**, including live category minima. Phase 1 must not add a library-only frozen-minima calculator that apply would not use.

## Live minimum-hours dependency

`LaborAuthority::resolveForLine`:

```php
$category = $settings->laborCategoryByKey($categoryKey) ?? $settings->defaultLaborCategory();
$minimumHours = (float) $category['minimum_hours'];
$afterMinimum = max($adjustedHours, $minimumHours);
```

`LaborPricingProfile::fromShopSettings` already copies `minimum_hours` into `labor_categories`. Nothing in `resolveForLine` reads that frozen copy.

Consequence: after an RO is opened and stamped, a later shop change to mechanical minimum hours can change billed hours on **new** canned-job labor lines and on later labor re-resolves that do not preserve an hours override. Rate cents can still be frozen. That is current Core behavior, not a canned-job invention.

## Independently calculated examples

Assumptions unless noted:

- Customer-pay concern, mechanical category.
- Stamp schema 3, frozen mechanical rate **$165.00/hr**, frozen rounding **quarter**, frozen category minimum **0.50**.
- Shop default labor rate at open: **$165.00**.
- Template labor **0.25** entered hours, blank catalog labor rate (dynamic).
- Normal adjustment, modifiers allowed.
- Quarter rounding ceils to 0.25.

### Example A — frozen rate vs later shop rate

Billed hours at apply: `max(0.25, 0.50) = 0.50`, quarter stays **0.50**.  
Labor sell: `0.50 × 16500 = 8250` cents = **$82.50**.

Shop later changes default/mechanical rate to **$180.00**.

| Context | Current Core preview | Current Core apply | After rate-only shop change |
| --- | --- | --- | --- |
| Stamped RO | $82.50 | $82.50 | still **$82.50** if frozen rates are honored |
| Unstamped living RO | live rate | live rate | **$90.00** (`0.50 × 18000`) |
| Library, no RO | indicative live | n/a | indicative live; labeled not a quote |

Phase 1c tests must show stamped preview equals apply and ignores the later $180 default.

### Example B — live minima vs stored stamp minima

Same RO and 0.25 entered hours. Shop later changes mechanical `minimum_hours` from **0.50** to **1.00**. Frozen rate still $165.00.

Independent math:

| Minima source | Billed hours | Labor sell |
| --- | --- | --- |
| Frozen stamp minimum 0.50 | `max(0.25, 0.50) = 0.50` | **$82.50** |
| Live shop minimum 1.00 (current `LaborAuthority`) | `max(0.25, 1.00) = 1.00` | **$165.00** |

Current preview and apply both follow live minima, so they match each other at **$165.00**. They do **not** match the hours the stamp recorded. Phase 1 documentation must show this. Phase 1 must not quietly switch apply to frozen minima without a reviewed correction, because that would change existing RO resolve semantics.

### Example C — frozen rounding

Entered hours **1.10**, live and frozen minimum **0.00**, frozen rounding quarter.

- Frozen quarter: ceil 1.10 → **1.25**. Sell `1.25 × 16500 = 20625` = **$206.25**.
- If rounding were live half after a shop change: ceil 1.10 → **1.50**. Sell **$247.50**.

Schema 3 stamps should keep **1.25 / $206.25** for preview and apply. Schema 1–2 stamps still read live rounding and can move.

### Example D — hours change without catalog price change

Catalog labor menu rate stored **$185.00**. Manage user without pricing changes hours from 1.00 to 1.50. Stored unit/menu rate stays 18500. Apply later bills `1.50 × 18500 = 27750` = **$277.50** as menu/package labor. That is allowed structural editing.

### Example E — tax stamp

Stamped labor taxable, combined rate **8%**, labor sell **$82.50**.  
Tax: `round(8250 × 0.08) = 660` cents = **$6.60**.  
Shop later changes tax to 10%. Stamped RO preview/apply totals stay on **8% / $6.60** when `tax_profile` is present.

## Required correction for architecture review

**Finding:** stamped labor profiles freeze rates (schema ≥ 2) and rounding (schema ≥ 3) and store category `minimum_hours`, but `LaborAuthority` still bills new labor lines with **live** category minima.

**Proposed correction, separate from Canned Jobs UX:** when the RO has a labor stamp that includes `labor_categories`, resolve `minimum_hours` (and category existence/name for that key) from the stamp. Keep unstamped legacy ROs on live settings. Do not backfill old stamps.

**Phase 1 rule until that correction is accepted and shipped:** preview and apply keep calling current `LaborAuthority`. Tests record the live-minima behavior. Canned Jobs must not invent a second hours engine.

A second, pre-existing review item: `EstimateTotalsCalculator` tax fallback to live shop settings when context tax is null. Phase 1 preview must not add another fallback.

## Preview contract

| Context | Calculator | Label |
| --- | --- | --- |
| Library, no RO | Existing helpers + current shop defaults | **Indicative.** Not a customer quote. |
| RO picker / review | `RepairOrderLinePricing` + `LaborAuthority` + `RepairOrderPricingContext` for that RO | Must match apply. |
| Apply | `ApplyWorkTemplateAction` → `RepairOrderLinePricing::attributesFor` | Same authority. |

`WorkTemplate::previewPayload()` omits prices today. Phase 1c extends the projection and does not compute money in JavaScript.

Unknown cost, unresolved sell, intentional zero, incomplete profitability, fitment review, customer authorization readiness, and immutable historical ROs stay on the I0 gates.

Living ROs without a stamp may still use `allowsLiveCommercialFallback`. Terminal ROs must not invent live commercial rules.
