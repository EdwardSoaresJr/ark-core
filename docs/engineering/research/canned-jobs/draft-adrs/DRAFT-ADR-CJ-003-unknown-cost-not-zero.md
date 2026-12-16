# DRAFT ADR-CJ-003: Unknown acquisition cost is not zero

- **Status:** Owner-accepted — implemented in PR #381 (I0)  
- **Date:** 2026-12-14 (accepted / implemented 2026-12-15)  

## Context

`ApplyWorkTemplateAction` substitutes `'0'` when template `part_cost_cents` is null. Verified RO lines store cost 0 and inflate margin. Unknown cost, unknown sell, unresolved fitment, intentional zero, and customer-supplied are independent.

## Decision (proposed)

1. Persist unknown cost as **null**, never coerce to zero.  
2. Intentional zero only when explicitly set.  
3. Reuse ordinary RO lines; present GP as unknown when cost null.  
4. Gate customer estimate/authorization/posting for **incomplete included scope** on a concern — not the entire RO.  
5. Known sell + unknown cost: warning + owner policy (D10).  
6. No retroactive rewrite of legacy zero rows.  
7. Prefer this over a parallel requirements table in Phase 1; fall back to resolve-before-apply if gates cannot hook safely.

## Consequences

Apply/pricing/presentation/document/authorization audits required; extends existing nullable cost model.
