# DRAFT ADR-CJ-003: Unknown acquisition cost is not zero

- **Status:** Draft — not accepted  
- **Date:** 2026-12-14  

## Context

`ApplyWorkTemplateAction` currently substitutes `'0'` when template `part_cost_cents` is null. Local verification produced zero-cost parts and inflated margin presentation.

## Decision (proposed)

Unknown cost must remain an explicit unresolved state distinct from intentional zero. Advisors confirm before treating as priced. Do not rewrite historical lines that already stored zero; fix forward.

## Consequences

Requires UI affordances and apply-path changes when implementation is authorized; improves financial integrity.
