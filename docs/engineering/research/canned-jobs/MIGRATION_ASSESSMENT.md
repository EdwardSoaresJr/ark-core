# Migration assessment (non-destructive)

## Preserve

- Existing `work_templates.id` and line rows  
- `created_from_template_id` provenance on work groups  
- All historical RO lines, approvals, financial snapshots  
- Retire/restore semantics  

## Do not auto-convert

- Every template → fixed-price package  
- Every part → inventory item  
- Null cost → intentional zero (opposite: treat as unresolved going forward)  
- Demo seed realism ≠ production template quality  

## Likely additive migrations (when implementation authorized)

- Nullable policy columns on templates/lines  
- Optional category table or enum  
- Optional preferred_vendor_id (FK vendors)  
- Optional applicability JSON / normalized keys reusing vehicle identity infra  

No destructive rewrite required for Option A.

## Ambiguities for owner

1. Templates with explicit labor `unit_price_cents` — treat as fixed rate, fixed package, or legacy menu?  
2. Templates with null part costs — backfill unresolved flag without changing historical RO lines already applied as zero?  
3. Multi-labor templates already used with historical recall — any remediation of past ROs? (**Recommend: no rewrite; fix forward only.**)  
4. SaaS multi-location libraries later — out of Core Phase 1.

## Data inspection policy

Local / sanitized only. No production customer export into public docs.
