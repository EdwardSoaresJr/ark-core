# Historical labor allocation specification

**Status:** proposed design — not accepted.  
**Sources:** `ResolveHistoricalWorkRecall.php`, `ApplyWorkTemplateAction.php` (labor override), `ApplyWorkTemplateController::resolveLaborOverride`, `HistoricalMatchTier`, discovery verification (override 3.25 → two lines each 3.25).

Guidance is **shop sold-labor experience**, never published OEM/book time.

## Current defects (three related)

| # | Location | Behavior |
| --- | --- | --- |
| 1 | `ResolveHistoricalWorkRecall::candidateLaborLines` + `buildProjection` | Each labor **line** is an independent sample; median/sample count over-count multi-labor actions |
| 2 | `templateLaborHours` | Uses **first** labor line quantity only |
| 3 | `ApplyWorkTemplateAction::createLineFromBlueprint` | Same override hours copied onto **every** labor blueprint |

Verified: template 1.00 + 0.50 with override 3.25 → lines 3.25 + 3.25 (**sum 6.50**). Correct proportional target for median group 3.25: **2.17 + 1.08**.

## Corrected observation model

1. Eligible historical **work groups** where `created_from_template_id` matches the template (same provenance rule as today).  
2. Same RO eligibility: posted, concern Approved, not lost-close, other RO, vehicle match tiers unchanged.  
3. For each eligible work group, compute  
   `group_sold_hours = sum(quantity of labor lines in that work group with quantity > 0)`.  
4. Sample list = **work groups** (one observation each). When capping (e.g. 100), take newest groups **whole** — never drop some lines of a group.  
5. Median / min / max over `group_sold_hours`.  
6. Template default hours = **sum** of template labor line quantities (not first only).

Vehicle tier classification: use the RO vehicle vs historical RO vehicle as today; attach tier to the group observation.

## When auto-prepare is allowed

| Condition | Behavior |
| --- | --- |
| Tier Exact | May prepare (existing `mayPrepareLabor`) |
| Tier Likely | May prepare only with advisor confirm (existing) |
| Tier Possible / None | Display history only; keep template defaults |
| Template has **no** labor lines | No labor prepare |
| Historical groups’ labor *structure* not comparable (see below) | Display only |

### Comparability (proposed)

Comparable if historical work group labor line **count** equals template labor line count **or** owner accepts “aggregate-only” mode (single prepared total on primary labor — decision D14).

**Cursor lean:** Phase 1 require equal labor-line count for auto-prepare; otherwise show median group hours as informational only.

If template content changed since historical applies, provenance still valid for “same canned job id” but structure may diverge — use comparability rule; do not invent mapping across renamed lines.

## Allocation methods (evaluate)

Let `H` = prepared hours (median group hours after confirm).  
Let template labor defaults be `t₁…tₙ` with `T = Σ tᵢ` (`T > 0`).

### A. Proportional (Cursor lean for Phase 1)

`hᵢ = round_half_up(H * tᵢ / T, 2)` then assign residual hundredths so `Σ hᵢ = H` exactly (largest remainder / last-line residual — pick one deterministic rule and test it).

Example: `t = [1.00, 0.50]`, `H = 3.25` → raw `[2.166…, 1.083…]` → **2.17 + 1.08**.

### B. Primary labor

Put all `H` on first (or designated) labor line; leave others at template defaults **or** zero add — **Cursor: not default**; distorts multi-step jobs.

### C. Advisor-controlled

UI shows proposed `hᵢ`; advisor edits before apply; server validates `Σ hᵢ` within tolerance of `H` or allows explicit override with `PricingOverride`-class authority.

**Cursor lean:** A for auto-prepare; C always available on review step.

## Worked examples

### 1. Single labor line

Template: 1.50h diagnostic. Median group: 1.80h Exact.  
Prepare: **1.80** on that line. Rate from shop defaults unless template has explicit menu rate.

### 2. Multiple labor lines (proportional)

Template: Labor A 1.00, Labor B 0.50. Median group: 3.25.  
Prepare: **2.17 + 1.08**. Not 3.25+3.25.

### 3. Different rates / categories

After hours allocated, each line still resolves rate via `laborDefaultsForConcern` / explicit template `unit_price_cents` independently. Hours allocation must **not** copy a single rate across categories.

### 4. Diagnostic + repair labor

Template: Diag 1.00 (category Diagnostic), Repair 2.00 (Mechanical). `T=3`. `H=4.50` → 1.50 + 3.00. Categories/rates unchanged per line.

### 5. Fixed / menu labor charge

Template labor has explicit `unit_price_cents` (menu). Hours may still prepare from history; unit rate remains menu (`LaborRateOverrideReason::MenuOrPackage` path today). Do not convert menu rate into dynamic shop rate silently.

### 6. Rounding to hundredths

`H=1.00`, `t=[1,1,1]` → 0.33, 0.33, 0.34 (residual on last) **or** largest-remainder — document chosen rule in tests.

### 7. Insufficient / incompatible samples

No eligible groups → None; show template defaults.  
Possible tier only → no prepare.  
Unequal labor line counts → no prepare (lean); show median group hours as text.

### 8. Template contents changed over time

Old ROs may have 1 labor line; template now has 2. Comparability fails → display-only. Do not scale unrelated structure. Historical RO lines never rewritten.

## Server-side provenance validation

**Today:** `ApplyWorkTemplateController::resolveLaborOverride` trusts request `historical_labor_hours` + `historical_match_tier` (+ confirm for Likely). Client can submit arbitrary hours if tier string is exact/likely.

**Proposed:**

1. Server calls `ResolveHistoricalWorkRecall` for `(RO, template)`.  
2. Accept client hours only if within ε (e.g. 0.01) of server median **or** advisor explicit override with capability.  
3. Reject client tier better than server tier.  
4. Likely still requires `historical_labor_confirmed`.  
5. Persist event payload with server tier + allocated hours per line id.

## Presentation

UI copy: “Shop historical sold labor (median of comparable completed jobs)” — never “book time” / “OEM”.

## Regression cases (see ACCEPTANCE_AND_REGRESSION.md)

- Multi-line duplicate apply must fail after fix.  
- Group-level median vs line-level median diverge on multi-labor fixtures.  
- Tampered client hours rejected.
