# Canned Jobs — research & design hub

**Status:** discovery complete → **architecture reconciliation / product design**. Not accepted ADRs. No implementation authorization.  
**Research dates:** 2026-12-14 discovery; 2026-12-14/15 reconciliation.  
**SHAs:** discovery tip `11bcf03b`; ChatGPT review against Core `d593836c`; this design pass extends the same hub on PR #378.

Working preferences (design only): extend WorkTemplate/Line; UI **Canned Jobs**; first-class library; apply-and-detach; preserve historical finances; reuse labor/parts/tax/fee authorities; Core+SaaS without proprietary deps.

## Start here (design round)

1. [ARCHITECTURE_RECONCILIATION.md](ARCHITECTURE_RECONCILIATION.md)  
2. [OPEN_DECISIONS.md](OPEN_DECISIONS.md)  
3. [IMPLEMENTATION_SEQUENCING.md](IMPLEMENTATION_SEQUENCING.md)  
4. [RECOMMENDATION.md](RECOMMENDATION.md)  

## Design specifications

| Doc | Topic |
| --- | --- |
| [HISTORICAL_LABOR_ALLOCATION_SPEC.md](HISTORICAL_LABOR_ALLOCATION_SPEC.md) | Group observations, proportional hours, server validation |
| [UNRESOLVED_PARTS_LIFECYCLE.md](UNRESOLVED_PARTS_LIFECYCLE.md) | Unknown cost/sell/fitment vs zero vs customer-supplied |
| [PRICING_POLICY_COMPARISON.md](PRICING_POLICY_COMPARISON.md) | Dynamic / fixed / mixed + allocation methods |
| [ADVISOR_WORKFLOWS.md](ADVISOR_WORKFLOWS.md) | Library, apply, save-as |
| [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md) | ArkCapability mapping |
| [PROPOSED_DATA_MODEL.md](PROPOSED_DATA_MODEL.md) | Additive schema |
| [SPECIALIZED_SERVICES.md](SPECIALIZED_SERVICES.md) | Oil Service & Testing Packages |
| [ACCEPTANCE_AND_REGRESSION.md](ACCEPTANCE_AND_REGRESSION.md) | Before/after tests |
| [MIGRATION_ASSESSMENT.md](MIGRATION_ASSESSMENT.md) | Non-destructive plan |

## Discovery (preserved)

| Doc | Topic |
| --- | --- |
| [CURRENT_STATE.md](CURRENT_STATE.md) | Verified behavior |
| [SOURCE_MAP.md](SOURCE_MAP.md) | Inventory |
| [EXISTING_UI_REVIEW.md](EXISTING_UI_REVIEW.md) | Browser walkthrough |
| [INDUSTRY_COMPARISON.md](INDUSTRY_COMPARISON.md) | Competitors |
| [PRICING_ARCHITECTURE.md](PRICING_ARCHITECTURE.md) | Apply path |
| [PRICING_EXAMPLES.md](PRICING_EXAMPLES.md) | Illustrative math |
| [HISTORICAL_WORK_RECALL.md](HISTORICAL_WORK_RECALL.md) | Earlier recall review |
| [VENDOR_AND_INVENTORY_BOUNDARIES.md](VENDOR_AND_INVENTORY_BOUNDARIES.md) | Vendor 1.0 / inventory |
| [PROPOSED_ARCHITECTURE.md](PROPOSED_ARCHITECTURE.md) | Options A/B |
| [RECONCILIATION.md](RECONCILIATION.md) | ChatGPT discovery vs Cursor |
| [UX_CONCEPTS.md](UX_CONCEPTS.md) | Early wireframes |
| [draft-adrs/](draft-adrs/) | Draft ADRs |
| [evidence/](evidence/) | Screenshots |

Out of scope: app code, migrations, merges, ViziPay, inventory build, Junie audit coupling.

**Awaiting ChatGPT and Owner Review.**
