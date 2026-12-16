# DRAFT-ADR-CJ-007 — Stamped labor category minima

**Status:** Proposed correction for architecture review. Not a silent Phase 1 change.  
**Context:** `LaborPricingProfile` stamps `labor_categories.minimum_hours`. `LaborAuthority::resolveForLine` still reads live `ShopSettings` category minima.

**Proposed decision:** For ROs with a labor stamp that includes category rows, resolve line `minimum_hours` from the stamp. Leave unstamped legacy ROs on live settings. Do not backfill. Do not change this inside a Canned Jobs preview calculator.

**Until accepted:** Canned Jobs preview and apply continue to call current `LaborAuthority`, so they match each other. Tests document the live-minima example in [PHASE_1_FINANCIAL_PREVIEW.md](../PHASE_1_FINANCIAL_PREVIEW.md).
