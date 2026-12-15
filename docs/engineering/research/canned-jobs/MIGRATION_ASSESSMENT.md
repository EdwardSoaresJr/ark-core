# Migration assessment (non-destructive) — updated

## Preserve

- `work_templates.id`, lines, retire/restore  
- `created_from_template_id` and all historical RO money  
- Existing per-line explicit prices as **legacy line prices**, not auto package subtotals  
- Oil/Testing data untouched  

## Forward-only integrity

| Issue | Migration stance |
| --- | --- |
| Historical RO parts already at cost 0 from null coercion | **Do not rewrite**; document possible unknown-as-zero legacy |
| Future applies | Persist null for unknown |
| Historical recall math | Code-only change; no data migration |

## Additive (when authorized)

See [PROPOSED_DATA_MODEL.md](PROPOSED_DATA_MODEL.md). Prefer nullable columns with safe defaults (`pricing_policy=dynamic`).

## Owner ambiguities

1. Backfill `cost_basis` on templates with null costs → `unknown`?  
2. Templates with only explicit labor rates → `legacy_line_prices` vs `dynamic`?  
3. Category taxonomy initial list?  
4. I0 hotfix before library or bundled Phase 1?

## SaaS

Same additive migrations via shared Core schema; no SaaS-only tables for fundamentals.
