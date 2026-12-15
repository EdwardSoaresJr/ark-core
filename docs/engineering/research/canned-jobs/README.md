# Canned Jobs — research & design hub

**Status:** discovery + architecture reconciliation complete → **I0 implementation in review**.  
**Research dates:** 2026-12-14 discovery; 2026-12-14/15 reconciliation; 2026-12-15 I0 authorization.  
**SHAs:** discovery/design tip `32437cc50751df4e516515d6125594e5489220e2`; ChatGPT review against Core (see PR #378 comments).

| Track | PR | Notes |
| --- | --- | --- |
| Research / design hub | [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378) | Docs only — preserved discovery evidence |
| **I0 Financial Integrity** | [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381) | Implementation — head `f344c854a3fc23e6bf1a82200cfc18d85b39b666` |

Owner-accepted direction: [OWNER_ACCEPTED_DECISIONS.md](OWNER_ACCEPTED_DECISIONS.md). I0 handoff: [I0_IMPLEMENTATION.md](I0_IMPLEMENTATION.md).

Working preferences: extend WorkTemplate/Line; UI **Canned Jobs**; first-class library (Phase 1 product, not I0); apply-and-detach; preserve historical finances; reuse labor/parts/tax/fee authorities; Core without proprietary deps. Fixed package allocator **not** authorized.

## Start here

1. [OWNER_ACCEPTED_DECISIONS.md](OWNER_ACCEPTED_DECISIONS.md)  
2. [I0_IMPLEMENTATION.md](I0_IMPLEMENTATION.md)  
3. [ARCHITECTURE_RECONCILIATION.md](ARCHITECTURE_RECONCILIATION.md)  
4. [OPEN_DECISIONS.md](OPEN_DECISIONS.md) (remaining Phase 1/2 items)  
5. [IMPLEMENTATION_SEQUENCING.md](IMPLEMENTATION_SEQUENCING.md)  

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
| [draft-adrs/](draft-adrs/) | Draft ADRs (owner-accepted for I0 scope) |
| [evidence/](evidence/) | Screenshots + I0 test evidence (on I0 branch) |

**Awaiting ChatGPT Architecture Review and Junie Independent QA** on PR #381.
