# RO financial controls & line-item editor unification

**Branch:** `feat/ro-financial-controls`  
**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/373  
**Feature tip:** latest commit on `feat/ro-financial-controls`  
**Base:** Core `295599dc` (VizyPay RC Core pin — unchanged)  
**Production deploy:** No  
**Stancl pin bump:** No  
**VizyPay immutable RC preserved:** Stancl `482cbe5a` / Core `295599dc`

## P1 closure — approved TAX_GROUP historical integrity

**Root cause:** `FinancialTreatmentResolver::resolveTax` resolved explicit `TAX_GROUP` overrides against live `ShopSettings`, so catalog rate/membership changes silently repriced customer-approved work (Junie: $214 → $223).

**Fix:** Stamp `tax_group_snapshot` (group identity, label, taxability, jurisdiction ids/rates/reporting) at selection, first calculator merge, and authorization. Resolver prefers the stamp (or promoted `last_resolved` components) over live catalog. Quantity/price revisions still recalculate through the existing authorization workflow — tax cents are not blindly frozen.

**Junie reproduction (corrected):**

| Stage | Subtotal | Tax | Total |
|---|---:|---:|---:|
| Customer-approved estimate | $200.00 | $14.00 | $214.00 |
| Global catalog changed (alt 4%→13%) | $200.00 | $14.00 | $214.00 |
| Approved RO recalculated | $200.00 | $14.00 | $214.00 |
| Final invoice generated | $200.00 | $14.00 | $214.00 |

New ROs selecting the updated group correctly receive 13% (H15). Regression: `ApprovedTaxGroupHistoricalIntegrityTest` H07–H17.

## Discovery matrix (summary)

| Capability | Before | After |
|---|---|---|
| Line create vs edit parity | Part/sublet/fee edit thinner than create | Typed edit partials; shared `RepairOrderLineRequestRules` |
| Tax jurisdictions / groups | Profiles embed components | Shop `tax_jurisdictions` library + profiles as tax groups |
| Inheritance | RO stamp + type taxability only | Shop → Concern → Line via `FinancialTreatmentResolver` |
| Shop fee eligibility | Profile + billing posture | Independent `shop_fee_mode` include/exclude (INCLUDE bypasses item-type filter) |
| Compact controls | Static preview; separate search field | Searchable tax combobox; live `financial-preview` from calculator |
| Custom tax | Selectable without editor | Authorized matrix (include/exclude/rate) + backend validation |
| Snapshots | Combined tax cents | Line `financial_treatment.last_resolved` + totals `tax_components` |
| Calculator | Combined rate HALF_UP | Per-jurisdiction HALF_UP sum; single engine retained |

## Acceptance matrix (automated)

| ID | Scenario | Status | Primary test |
|---|---|---|---|
| A | Custom tax rejected without pricing/settings authority; allowed with `settings.manage` | Pass | `FinancialTreatmentInheritanceTest` A01 |
| T | Custom calculates; empty custom rejected; inactive/unknown jurisdiction rejected; custom preserved on unrelated edit | Pass | T07–T09, T01–T06 |
| F | `FEE_INCLUDE` overrides `shop_fee_applies_to`; `FEE_EXCLUDE`; rollup fee lines untaxed; taxable shop fees independent | Pass | F01–F03 |
| C | Concern override; line wins over concern | Pass | C01, T04–T05 |
| H | Persisted estimate/invoice snapshots + terminal line cents survive catalog edits; alternate tax group stable | Pass | `FinancialHistoricalIntegrityTest` H01; `ApprovedTaxGroupHistoricalIntegrityTest` H07–H17 |
| P | `financial-preview` JSON matches calculator breakdown | Pass | P01 |
| M | Migration harvest from legacy `tax_profiles`; stamped RO tax survives catalog rewrite | Pass | migration golden |

## Rounding note

Per active jurisdiction: `taxable_base * rate / 100` with Brick `RoundingMode::HALF_UP`, then sum (accepted calculation method; not changed solely for documentation).

For **N** nonnegative jurisdiction components each rounded half-up, the maximum absolute **per-line** divergence from applying half-up once to the combined rate on the same taxable base is **⌊N/2⌋ cents**. Differences can accumulate across multiple lines. This is an arithmetic bound of independent half-up rounding — not a claim that component-level rounding is universally legally mandated.

**Historical protection:** explicit TAX_GROUP / custom treatments stamp calculation inputs (`tax_group_snapshot` / custom components). Customer authorization freezes missing stamps. Catalog edits must not silently reprice approved work; legitimate quantity/price changes follow the existing authorization workflow.

## Migrations

`2026_12_13_100000_tax_jurisdictions_and_financial_treatment.php`

- `shop_settings.tax_jurisdictions` JSON
- `repair_order_concerns.financial_treatment` JSON
- `repair_order_lines.financial_treatment` JSON
- Harvests jurisdictions from existing profile components; adds `jurisdiction_id` links without flattening rates

## Jurisdiction CRUD

Settings Tax tab: create / edit / deactivate jurisdictions; tax groups select from library by `jurisdiction_id`; destroy guarded when referenced. Covered by `ShopTaxJurisdictionCrudTest`.

## Automated tests

```
./vendor/bin/pest \
  tests/Feature/Operations/ApprovedTaxGroupHistoricalIntegrityTest.php \
  tests/Feature/Operations/RepairOrderLineEditParityTest.php \
  tests/Feature/Operations/FinancialTreatmentInheritanceTest.php \
  tests/Feature/Operations/FinancialHistoricalIntegrityTest.php \
  tests/Unit/Operations/EstimatePricing/ShopTaxJurisdictionLibraryTest.php \
  tests/Feature/Operations/ShopTaxJurisdictionCrudTest.php
→ 40 passed (336 assertions)
```

## Visual acceptance (local Herd)

| Item | Value |
|------|--------|
| **Review URL** | http://ark-ro-financial.test |
| **Login** | `admin@ark.test` / `password` (synthetic DB only) |
| **Guide** | [BROWSER_ACCEPTANCE.md](./BROWSER_ACCEPTANCE.md) |
| **Screenshots** | [browser/](./browser/) — jurisdictions, tax groups, searchable tax, live preview, custom treatment, shop fee, concern override, create/edit, estimate PDF, invoice PDF |

Owner final visual review on that URL; no production credentials used.

## Known limitations

- Compound tax sequencing beyond additive component rates not introduced
- Mobile line APIs remain labor/part subset
- Living (non-terminal) RO lines before final invoice can still diverge from shop catalog until authorization/invoice freeze
- Part “create” screenshot on demo RO shows Repair Action picker step; full financial compose is on line edit + create forms that include the shared controls partial

## Rollback

Revert branch / migration down drops new JSON columns only; existing cents and stamps remain.

## Release

**P1 CLOSED — READY FOR FINAL ACCEPTANCE** on PR #373 (narrow Junie delta audit). Not pinned to Stancl. VizyPay RC unchanged. Production **BLOCKED BEFORE CUTOVER** (not in scope).
