# Parts pricing

Canonical automatic parts pricing for ARK Core. Hosted shops use the same Core calculator through the pinned Core commit.

## Methods

Each parts matrix definition may carry a pricing method. A missing method means **Parts Matrix**. Existing shops keep bracket pricing until an owner activates another method on that matrix.

| Method | Behavior |
| --- | --- |
| Parts Matrix | Existing cost brackets and markup percentages. |
| Target Gross Margin | Selling price = acquisition cost / (1 - target margin). |
| Progressive Pricing | Linear interpolation of selling price between configured reference points. |

Gross profit = selling price - acquisition cost.  
Gross margin = gross profit / selling price.  
Markup = gross profit / acquisition cost.  
A markup percentage is not a gross margin percentage. Aggregate gross margin is total gross profit divided by total eligible parts revenue, never an average of line margin percentages.

Unknown or zero acquisition cost is not treated as a normally priced progressive part. Those lines follow the existing cost and sell rules.

## Progressive mathematics

Reference points are not brackets. Selling price is interpolated linearly between adjacent points. Costs above the last point continue that point's selling-price-to-cost ratio. The engine never caps an expensive part at the last reference selling price.

The zero-cost origin is mathematical only.

Gross profit adjustment is stored as a parameter and applied once:

adjusted selling price = acquisition cost + baseline gross profit × adjustment / 100

Valid adjustment range is 50% to 150%. The same cost and configuration always produce the same cents. Money uses decimal arithmetic and half-up rounding to cents.

A higher acquisition cost must never produce a lower automatic selling price. Invalid curves are rejected. Points are not reordered or repaired silently.

Progressive configuration is bounded so validation stays finite: at most 30 reference points, and no reference cost or selling price above $999,999.99. Costs above the last reference point still extrapolate. Validation checks every cent on short segments and a fixed sample grid on longer segments. It does not walk every cent up to an arbitrarily large last reference cost.

## Resolution

1. Customer-supplied and explicitly overridden sell prices stay operational exceptions.
2. The repair order's frozen commercial profile selects the matrix definition, including its pricing method. The add-part sell field names that method instead of calling every automatic price a matrix price.
3. Concern billing posture and billing class choose which matrix applies.
4. The shop default matrix applies only when no more specific assignment exists.
5. Fluids, warranty, RepairPal, and other assigned matrices keep their own method. Changing the default retail method does not change those matrices.

Saving a draft does not change live prices. Activation stamps living repair orders with the current commercial profile, then stores the new method for later work. Activation does not recalculate existing line amounts.

## Snapshots

New part lines store `parts_pricing_provenance`: method, matrix, revision, acquisition cost, computed sell, stored sell, and override status. Estimate snapshots include that provenance. Later settings edits do not rewrite historical selling prices or acquisition costs.

## Historical simulation

The owner simulation can use completed sold work, posted sales, or payment-based collected work. Completed sold work includes posted sales and unposted paid closes (`close_variant_key=paid`), without counting a repair order twice. Unposted paid-close revenue is completed sold work. It is not verified collected revenue. Posted sales uses the reporting definition based on `posted_at`. Payment-based collected work requires `payment_status=paid`. The simulation does not write repair orders or invoices.

Default reference policy:

- Reprice known-cost lines on the selected matrix, including historical overrides, and report that policy.
- Keep recorded selling prices for RepairPal, warranty, internal, comeback, and warranty-no-markup lines. Those preserved channels remain in the overall simulated weighted margin at their recorded selling prices.
- Compare the draft result with the currently active configuration for the same period and population.
- Price fluids with the fluids matrix.
- Price a line on the matrix recorded on that line. A missing matrix key uses the shop default. A reconstruction that ignores recorded matrix keys will not match this simulation.
- Exclude unknown cost, zero cost, customer-supplied parts, missing quantity, and returns from weighted margin, and report those counts and revenue.
- Keep a recorded $0 selling price. Included package components, such as an oil filter billed at $0 with the oil change, stay $0 and are not repriced as standalone sales. Known acquisition cost on those lines remains in eligible profitability.

Simulation results are not a forecast. Quantities and costs stay historical.

A target blended margin recommendation searches the gross-profit adjustment and returns a draft. The owner must activate it. The target scope is either repriceable retail parts or the entire simulated population, including preserved channels.

## Multi-scenario owner comparison

Parts Pricing settings compare the same historical population and date range across:

1. Actual historical selling prices
2. Currently active Parts Matrix
3. Progressive Pricing
4. Configurable category pricing strategy using the draft or requested category policies
5. Category pricing strategy that preserves historical manual overrides
6. Target Gross Margin pricing
7. Category pricing strategy adjusted toward a configurable blended margin target

`php artisan ark:parts-pricing:scenario-compare` runs the same read-only comparison from the command line.

Each scenario uses the same comparison population. It reports total parts revenue, revenue eligible for profitability analysis, excluded revenue, preserved selling prices, known acquisition cost, verified gross profit, and weighted gross margin. Verified gross profit is eligible revenue minus known acquisition cost. Weighted gross margin is verified gross profit divided by eligible revenue. Unknown-cost, zero-cost, customer-supplied, missing-quantity, and return lines stay in total revenue and stay out of eligible revenue, verified profit, and margin. RepairPal, warranty, internal, comeback, and warranty-no-markup lines keep recorded selling prices and remain in the eligible population when acquisition cost is known. The comparison also reports difference against historical sales and active pricing, repair-order increase/decrease/unchanged counts, average and median repair-order impact, cost-range distribution, exceptional repair orders and lines, billing-channel totals, and missing-cost or excluded-line disclosures. Parts Matrix remains a fully supported pricing method beside Target Gross Margin and Progressive Pricing.

A selected scenario can be saved as an editable draft. Comparison and draft creation never activate pricing or change repair orders. Category policies stay inactive until an owner activates them.

Category classification prefers assigned matrix keys and structured supplier metadata. Description heuristics apply only when those are absent. Filters stay distinct from fluids. Conventional starting batteries stay distinct from high-voltage or hybrid battery assemblies. Oil lines, oil-filter housings, ignition coils, spark plug wire sets, and other ambiguous descriptions stay unclassified and do not trigger category pricing. Manual sell overrides remain available in the repair order UI. Advisors are not required to enter an extra commodity category. Comparison can keep those recorded override prices when historical override repricing is off.

## Category pricing

Suggested categories include spark plugs, brake pads, brake rotors, batteries, wiper blades, oil filters, air filters, cabin filters, fluids, hardware/seals/gaskets, general replacement parts, and engines/transmissions/high-cost assemblies. That list is a starting catalog. Owners may add categories. No markup percentage is mandatory.

Each category may inherit the assigned matrix, use Parts Matrix, Target Gross Margin, Progressive Pricing, or preserve historical prices. Unconfigured categories keep current assigned-matrix behavior, so live prices stay unchanged until activation. Draft category policies can be simulated as a combined strategy before activation. Activation stamps living repair orders with the current commercial profile, including category policies, and does not rewrite stored line amounts.

Schema changes are additive: `parts_category_policies`, `parts_category_pricing_draft`, and `parts_category_pricing_revisions`.

Markup (gross profit ÷ acquisition cost) and gross margin (gross profit ÷ selling price) stay labeled separately in settings and this comparison.

## Presets

Named presets can be loaded into a draft. Loading a preset does not activate it. The recommended progressive curve is a preset, not a shop default.

## Rollback

Deactivate by activating Parts Matrix on that matrix, or by activating inherit policies for every category. Stored line prices remain. The previous method fields stay in revision history on `shop_settings.parts_pricing_revisions` and `shop_settings.parts_category_pricing_revisions`. Schema changes are additive: `parts_pricing_draft`, `parts_pricing_revisions`, `parts_category_policies`, `parts_category_pricing_draft`, `parts_category_pricing_revisions`, and `repair_order_lines.parts_pricing_provenance`.

## Administrative boundary

Shop owners with settings permission configure their own matrices. New shops receive the existing default Parts Matrix definitions. Platform templates must not overwrite an existing tenant's pricing. Landlord does not receive tenant acquisition costs or simulation results through this feature.
