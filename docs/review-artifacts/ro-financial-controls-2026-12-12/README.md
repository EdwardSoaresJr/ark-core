# RO financial controls & line-item editor unification

**Branch:** `feat/ro-financial-controls`  
**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/373  
**Feature SHA:** `6c8c1b2ed99113f9841844ef48175733c2fc6039`  
**Base:** Core `295599dc` (VizyPay RC Core pin — unchanged)  
**Production deploy:** No  
**Stancl pin bump:** No  
**VizyPay immutable RC preserved:** Stancl `482cbe5a` / Core `295599dc`

## Discovery matrix (summary)

| Capability | Before | After |
|---|---|---|
| Line create vs edit parity | Part/sublet/fee edit thinner than create | Typed edit partials; shared `RepairOrderLineRequestRules` |
| Tax jurisdictions / groups | Profiles embed components | Shop `tax_jurisdictions` library + profiles as tax groups |
| Inheritance | RO stamp + type taxability only | Shop → Concern → Line via `FinancialTreatmentResolver` |
| Shop fee eligibility | Profile + billing posture | Independent `shop_fee_mode` include/exclude |
| Snapshots | Combined tax cents | Line `financial_treatment.last_resolved` + totals `tax_components`; itemized presentation when configured |
| Calculator | Combined rate HALF_UP | Per-jurisdiction HALF_UP sum; single engine retained |

## Exact create/edit gaps closed

- Part edit: metadata, cores, customer description, sourcing (reuse create partial)
- Sublet edit: labels + markup %
- Fee edit: Fee description / Amount
- Package edit: dedicated package fields
- Labor/note: unchanged (already shared)

## Migrations

`2026_12_13_100000_tax_jurisdictions_and_financial_treatment.php`

- `shop_settings.tax_jurisdictions` JSON
- `repair_order_concerns.financial_treatment` JSON
- `repair_order_lines.financial_treatment` JSON
- Harvests jurisdictions from existing profile components; adds `jurisdiction_id` links without flattening rates

## Calculation / rounding

Per active jurisdiction: `taxable_base * rate / 100` with Brick `RoundingMode::HALF_UP`, then sum. Documented ±$0.01 sum-of-lines policy preserved. Deposits/payments do not alter taxable base.

## Automated tests

```
pest RepairOrderLineEditParityTest FinancialTreatmentInheritanceTest ShopTaxJurisdictionLibraryTest
→ 14 passed

pest EstimateFinancialAuthorityTest
→ 24 passed
```

## Visual acceptance

Browser screenshot pack pending owner Herd/staging pass (automated UI field assertions cover A01–A02). Override chips and compact tax/fee controls are in worksheet + editors.

## Known limitations

- Full Playwright screenshot gallery not captured in this slice (needs owner visual pass on Herd)
- Settings jurisdiction library is harvested + displayed; dedicated jurisdiction CRUD UI beyond profile components is incremental
- Custom tax treatment UI is gated by pricing/settings authority; advanced rate matrix editor is compact (selection + request fields)
- Compound tax sequencing beyond additive component rates not introduced
- Mobile line APIs remain labor/part subset

## Rollback

Revert branch / migration down drops new JSON columns only; existing cents and stamps remain.

## Release

**IMPLEMENTED** (Core feature branch). Not pinned to Stancl. VizyPay RC unchanged. Production **BLOCKED BEFORE CUTOVER** (not in scope).
