# DRAFT ADR-CJ-001: Extend WorkTemplate rather than rewrite

- **Status:** Owner-accepted direction (I0 / Phase 1 framing) — formal ADR promotion pending merge process  
- **Date:** 2026-12-14 (accepted 2026-12-15)  

## Context

ARK already ships WorkTemplate apply-and-detach with tests and RO provenance. A rewrite would recreate financial and workflow risk for little gain.

## Decision (proposed)

Evolve `WorkTemplate` / `WorkTemplateLine` and `ApplyWorkTemplateAction` incrementally. User-facing “Canned Jobs” may diverge from internal names.

## Consequences

Lower migration risk; existing tests remain valuable; package/requirement features added as additive schema.
