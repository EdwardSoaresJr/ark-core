# Pricing architecture — canned jobs × ARK financial authority

**Principle:** templates must not become a second calculator. They author inputs; `RepairOrderLinePricing`, concern billing posture, tax jurisdictions, shop fees, and `EstimateTotalsCalculator` remain authoritative after apply.

## Current apply path (verified)

```text
WorkTemplate + WorkTemplateLine
        │
        ▼
ApplyWorkTemplateAction
  • labor: shop laborDefaultsForConcern(billing_posture, customer)
    ± historical hours override
    ± explicit template unit_price_cents → menu/package labor rate
  • part: part_cost from template OR '0'
    ± explicit sell → manual; else matrix/manual-by-posture
  • fee: explicit unit price (default 0)
  • note: audience rules
        │
        ▼
RepairOrderLinePricing::attributesFor(...)
        │
        ▼
Persist RepairOrderLine cents + labor input attrs
        │
        ▼
EstimateTotalsCalculator::recalculateRepairOrder
        │
        ▼
Documents dirty · estimate mutation · optional invoice refresh
```

## Authority interaction today

| Authority | Template interaction |
| --- | --- |
| Shop labor rate / categories | Used when labor line has **no** explicit `unit_price_cents` |
| Explicit template labor price | Stored as unit/labor rate with `LaborRateOverrideReason::MenuOrPackage` |
| Customer / program rates (e.g. RepairPal) | Conflict messaging if menu price differs (`LaborRateAuthorityTest`) |
| Parts matrix | Used when part has no explicit sell and posture allows matrix |
| Manual part sell | When template `unit_price_cents` set |
| Part cost | Copied when present; **null → 0** (risk) |
| Shop fees / tax | Not stored on template; applied via RO concern + shop settings at recalculation |
| Concern financial overrides | Existing concern kept when attaching; new concern gets inherited billing attributes |
| Historical snapshots / approved RO | Not rewritten by later template edits |

## Dynamic vs fixed (current reality)

| Intent | How shops approximate today | Gap |
| --- | --- | --- |
| Dynamic diagnostic | Labor hours only; null rate → current shop rate | Works for new applies |
| Fixed inspection | Explicit labor `unit_price_cents` as rate × hours, or fee line | Not a true package subtotal; allocation opaque |
| Vehicle-dependent brakes | Desc + qty placeholders; null costs | Becomes zero-cost sell/cost |
| Package oil | Not modeled | No included-qty / extra-qty policy |

## Missing acquisition cost — financial risk

**Verified:** null `part_cost_cents` → input `'0'` → persisted `part_cost_cents = 0` with sell often `0` (matrix may still suggest sell if mode matrix and cost 0 — local demo produced sell 0).

Risks:

- Appears as intentional free/zero-cost part  
- Inflates gross margin (browser showed 100% margin)  
- Can reach customer approval/invoice without sourcing review  

**Proposed behavior (not implemented):** distinct unresolved cost state; advisor confirmation; never coerce unknown→zero. Intentional zero remains explicit.

## Fixed-price packages — candidate strategies (fit ARK)

Evaluate against auditability and existing line model:

| Approach | Pros | Cons |
| --- | --- | --- |
| A. Explicit package subtotal + visible package discount/allocation lines | Auditable; tax can follow component rules | Needs clear customer presentation option |
| B. Equal-weighted / labor-first / parts-first distribution (Tekmetric-like) | Familiar industry | Must persist allocation method + resulting line cents |
| C. Force labor residual only | Simple | Distorts labor revenue & tech metrics |
| D. Lump-sum customer display with full internal lines (Shopmonkey Lump Sum) | Customer clarity | Display layer only — still need internal integrity |

**Cursor recommendation:** A or A+B with **persisted allocation result on apply**, never silent rewrite of finalized snapshots. Do not absorb differences only into labor without owner choice.

## Tax and fees

Templates should **inherit** concern/shop taxability and fee profiles at apply — not duplicate tax engines. Package allocation must define whether fees are inside package price. Historical tax snapshots on posted work remain untouched.

## Historical financial protection

Retain: apply-and-detach; no live sync; cents on lines are the RO truth after advisor edits.

## Vendor Management 1.0

On apply today, template parts do not set `vendor_id`. Future preferred vendor on blueprint should become a **suggestion** resolved into RO line vendor fields when known; deactivated vendors remain historical-only (existing Vendor integrity).
