# I0 Financial Integrity — implementation handoff

**PR:** [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381) **MERGED**  
**Merge SHA:** `9001a41711faacf01245cc8a540c5bf667ece4ef`  
**Accepted application SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`  
**Hub:** reconciled on PR [#383](https://github.com/EdwardSoaresJr/ark-core/pull/383). Discovery origin: [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378).  
Closure: [evidence/I0_CLOSURE.md](evidence/I0_CLOSURE.md).

## What shipped

1. **Unknown acquisition cost** — `ApplyWorkTemplateAction` keeps null `part_cost_cents`; `AcquisitionCostBasis` distinguishes unknown / verified / intentional zero / N/A; profitability presentation treats unknown ≠ zero COGS.
2. **Unresolved sell** — `SellingPriceBasis` distinguishes established / unresolved / intentional zero; unresolved persists with machine-checkable basis (storage may still use 0 cents with unresolved basis — not intentional free).
3. **Fitment** — `FitmentStatus`; only `required_unresolved` gates customers; informational `unknown` does not (applicability deferred).
4. **Gates** — `BillableWorkReadiness` on estimate token, send estimate link, concern authorization, invoice snapshot, posting. Known sell + unknown cost requires `acknowledge-unknown-cost`. Unrelated complete concerns remain authorizable when unresolved scope is deferred. Testing Package `$0` Package lines excluded.
5. **Historical Work Recall** — work-group sold-hour observations; summed template defaults; proportional multi-line allocate (`AllocateHistoricalLaborHours`); server re-resolve in `ApplyWorkTemplateController`; prepared hours marked `labor_hours_overridden` so shop quarter rounding cannot rewrite exact hundredths; structure comparability uses signatures not line-count alone.

## Migration

`database/migrations/2026_12_15_000100_add_line_pricing_readiness_to_repair_order_lines.php`

Additive nullable columns: `acquisition_cost_basis`, `selling_price_basis`, `fitment_status`, `unknown_cost_acknowledged_at`, `unknown_cost_acknowledged_by_user_id`. Non-destructive. Legacy null bases grandfathered as complete by readiness checks. Historical RO money untouched.

## Automated tests

See [evidence/I0_TEST_RUN.md](evidence/I0_TEST_RUN.md) on the I0 branch (also mirrored below).

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest"
# 44 passed, 141 assertions, ~50.0s
```

## Phase 1 handoff requirements

Capability mapping is approved. Independent review of the committed packet is pending. Packet: [README.md](README.md). Implementation unauthorized.

- 1a capability foundation (D3/D4/D21)
- 1b library rename + first-class nav + categories + search
- 1c contextual preview/apply; RO preview uses frozen profiles
- 1d save-as from Repair Action (PII strip) using I0 readiness honesty
- Apply review UX for incomplete jobs (gates already server-side)
- Do not regress null≠0 or historical proportional prepare
- Still no package allocator until D8/D22 owner implementation authorization

## Known limitations

- Advisor UI for unknown-cost acknowledgment is a route + server gate; polished worksheet UX is Phase 1  
- Fitment “required unresolved” is representable but not auto-inferred from blank part numbers (deferred applicability)  
- Historical comparability is description/signature based — not full template versioning  
- Legacy RO lines already coerced to cost 0 remain ambiguous; not rewritten  

## Restrictions honored

No merge, no production deploy, no SaaS pin, no ViziPay, no inventory, no fixed package allocator, no interference with Junie SaaS audit.

## Browser acceptance

See implementation PR evidence: docs/engineering/research/canned-jobs/evidence/I0_BROWSER_ACCEPTANCE.md (commit a4dcf20edc63724c78bb4755254e57f267f1fb49).
