# Architecture reconciliation — Cursor × ChatGPT

**Status:** Discovery reconciliation, preserved as history. I0 shipped. Phase 1 owner direction is recorded in [OWNER_ACCEPTED_DECISIONS.md](OWNER_ACCEPTED_DECISIONS.md). This file is not the Phase 1 review packet.  
**Inputs:** ChatGPT Architecture Review (PR #378 comment `7719266242`); Cursor discovery tip `11bcf03b`; Core main at verification `d593836c` (WorkTemplates behavior unchanged).  
**Working preferences (design only):** extend WorkTemplate/Line; UI name **Canned Jobs**; first-class library; apply-and-detach; preserve historical RO/snapshots; reuse labor/parts/tax/fee authorities; Core+SaaS without proprietary deps.

## Agreement with ChatGPT

| Topic | Alignment |
| --- | --- |
| Option A extend WorkTemplate | Agree |
| Canned Jobs user-facing name | Agree |
| Operational library | Agree |
| Save-from-Repair Action | Agree |
| Apply-and-detach | Agree |
| Reuse RO financial authorities | Agree |
| Phase 1 integrity (recall + unknown cost) | Agree — **must ship before misleading UX** |
| Per-line explicit prices ≠ inferred package subtotal | Agree |
| Preferred vendor = suggestion only | Agree |
| No inventory side effects on apply | Agree |
| Three recall issues (samples, default hours, apply duplication) | Agree — see [HISTORICAL_LABOR_ALLOCATION_SPEC.md](HISTORICAL_LABOR_ALLOCATION_SPEC.md) |
| Unknown cost / sell / fitment are independent | Agree — see [UNRESOLVED_PARTS_LIFECYCLE.md](UNRESOLVED_PARTS_LIFECYCLE.md) |
| Incomplete internal draft OK; no misleading GP; scope-gated customer send | Agree |
| Proportional package allocation as initial comparison | Agree as **Phase 2 candidate default** |

## Cursor refinements (defaults for owner discussion)

1. **Historical observation unit** = one comparable **Repair Action (work group)** with summed sold labor hours among eligible lines — not one row per labor line. Never truncate mid-group when applying sample caps.  
2. **Multi-line prepare** = proportional allocation of median group hours to template labor lines by template default hours, with deterministic hundredth residual; advisor may override. Fixed/menu labor rates stay on their lines. If template structure is not comparable to historical groups, **history display only** — do not auto-prepare.  
3. **Server-side recall provenance** on apply: re-resolve recall server-side; ignore or hard-validate client-supplied hours/tier (see allocation spec).  
4. **Smallest safe unresolved architecture (Phase 1):** stop null→`'0'` coercion; persist `part_cost_cents = null` as unknown; do not invent sell from zero cost; treat margin as unknown when cost unknown; gate **customer-facing quote / authorization / posting** for concerns that include unresolved *included* billable requirements — not the whole RO. Prefer creating ordinary RO lines (so advisors can keep drafting) over a parallel “requirement stub” table in Phase 1. If a line cannot be represented safely without zero coercion, **block that line at apply review** rather than materialize free parts.  
5. **Oil Service / Testing Package** remain separate specialized authorities in Phase 1–2; optional later non-owning reference — do not consolidate for uniformity ([SPECIALIZED_SERVICES.md](SPECIALIZED_SERVICES.md)).  
6. **Integrity-first sequencing:** a thin integrity patch (recall + unknown cost) may precede library UX if owner wants earlier risk reduction; otherwise ship as one Phase 1 bundle so library never teaches the broken paths ([IMPLEMENTATION_SEQUENCING.md](IMPLEMENTATION_SEQUENCING.md)).

## Out of scope still

Application code, migrations, merges, SaaS pins, ViziPay, inventory implementation, Junie audit coupling.

## Document map (this round)

| Doc | Purpose |
| --- | --- |
| [HISTORICAL_LABOR_ALLOCATION_SPEC.md](HISTORICAL_LABOR_ALLOCATION_SPEC.md) | Corrected recall model + examples |
| [UNRESOLVED_PARTS_LIFECYCLE.md](UNRESOLVED_PARTS_LIFECYCLE.md) | Cost/sell/fitment lifecycle + gates |
| [PRICING_POLICY_COMPARISON.md](PRICING_POLICY_COMPARISON.md) | Dynamic / fixed / mixed + allocation |
| [ADVISOR_WORKFLOWS.md](ADVISOR_WORKFLOWS.md) | Library + apply + save-as UX |
| [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md) | Capability mapping |
| [PROPOSED_DATA_MODEL.md](PROPOSED_DATA_MODEL.md) | Additive schema proposals |
| [MIGRATION_ASSESSMENT.md](MIGRATION_ASSESSMENT.md) | Non-destructive plan (updated) |
| [ACCEPTANCE_AND_REGRESSION.md](ACCEPTANCE_AND_REGRESSION.md) | Tests / before-after cases |
| [IMPLEMENTATION_SEQUENCING.md](IMPLEMENTATION_SEQUENCING.md) | Phases + dependencies |
| [OPEN_DECISIONS.md](OPEN_DECISIONS.md) | Updated register |
| [draft-adrs/](draft-adrs/) | Updated drafts |

Discovery review is complete. I0 is merged. Phase 1 architecture review of the capability mapping is pending; see [README.md](README.md).
