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

## Additive (authorized for I0)

I0 ships `2026_12_15_000100_add_line_pricing_readiness_to_repair_order_lines.php` on PR [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381):

- `acquisition_cost_basis`, `selling_price_basis`, `fitment_status` (nullable strings)
- `unknown_cost_acknowledged_at`, `unknown_cost_acknowledged_by_user_id`

Non-destructive. No rewrite of historical RO lines or template identities. Legacy null readiness bases are grandfathered as complete by `BillableWorkReadiness`.

Further additive library schema remains Phase 1 product — see [PROPOSED_DATA_MODEL.md](PROPOSED_DATA_MODEL.md). Capability backfill plan: [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md). Prefer nullable columns with safe defaults (`pricing_policy=dynamic`).

## Owner ambiguities (remaining)

1. Backfill `cost_basis` on templates with null costs → `unknown`? (I0 uses RO-line bases at apply time; template backfill still open)  
2. Templates with only explicit labor rates → `legacy_line_prices` vs `dynamic`?  
3. ~~Category taxonomy initial list?~~ → **Owner accepted the 12 Phase 1 names (D6). Schema still pending architecture review.**  
4. ~~I0 hotfix before library or bundled Phase 1?~~ → **I0 authorized and implemented separately (#381)**

## SaaS

Same additive migrations via shared Core schema; no SaaS-only tables for fundamentals.
