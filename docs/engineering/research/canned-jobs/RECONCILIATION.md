# Reconciliation — ChatGPT preliminary research vs Cursor verification

ChatGPT hub: PR #378 / commit `582b59229bbcd579a65a8f3ef2d0b3abf4df4fca`.  
Cursor verification: Core `d593836c` code + local Herd browser + artisan apply experiments.

Classification legend: **Confirmed** · **Partially confirmed** · **Incorrect** · **Superseded** · **Requires further investigation**

| # | ChatGPT claim | Classification | Evidence |
| --- | --- | --- | --- |
| 1 | Unknown/null part cost substituted as `'0'` on apply | **Confirmed** | `ApplyWorkTemplateAction` part branch; live apply Front Brake Service → `part_cost_cents=0`, sell 0 |
| 2 | Same historical labor override applied to each labor blueprint (multi-line duplication risk) | **Confirmed** (defect) | Controlled apply: override 3.25h → both labor lines 3.25 (sum 6.50) |
| 3 | Apply-and-detach; template edits do not rewrite RO | **Confirmed** | Action docblock + architecture; provenance only |
| 4 | No vendor / part number / category / vehicle applicability on models | **Confirmed** | `WorkTemplate` / `WorkTemplateLine` fillable + migrations |
| 5 | Settings CRUD; no sublet in validation | **Confirmed** | `WorkTemplateSettingsController` Rule::in labor/part/fee/note |
| 6 | UI labels Common Jobs / Saved Work / Work Templates | **Confirmed** | Settings tab, flash strings, model comments; RO uses “Common Job” |
| 7 | Save from existing RO not verified | **Confirmed absent** | No save-as action/UI; creation is Settings (+ duplicate) |
| 8 | Fixed package pricing not a first-class policy | **Confirmed** | Only optional per-line `unit_price_cents`; menu labor override reason exists |
| 9 | Preview includes type/description/qty | **Confirmed**; prices omitted | `previewPayload()` — no cents |
| 10 | Historical recall observational / not OEM | **Confirmed** | `HistoricalMatchTier` comments + resolver filters |
| 11 | Extend WorkTemplate preferred over rewrite | **Confirmed as Cursor recommendation** | Migration risk + existing tests |
| 12 | Vendor Management preferred vendor vs acquisition | **Confirmed principle**; templates lack vendor fields | Vendor 1.0 on RO lines; templates untouched by #375 |
| 13 | Illustrative pricing examples A–F | **Partially confirmed** | Math sound as illustrations; `$165` matches local `default_labor_rate_cents`; `$185` / package prices are hypothetical — not live shop menu |
| 14 | UX wireframe first-class library | **Partially confirmed need** | Current Settings path is real; wireframe is proposal only — not implemented |
| 15 | Inflated GP from zero-cost parts | **Confirmed risk** | Browser after apply: 100% margin with zero-cost parts |
| 16 | Baseline SHA `9b229261` | **Superseded for “current main”** | Tip at verification `d593836c`; WorkTemplates code path unchanged for findings above |

## Overlooked by ChatGPT (Cursor additions)

1. **Live multi-labor duplication is not theoretical** — reproduced with sum doubling.
2. **`templateLaborHours` uses only the first labor line** — interacts poorly with multi-labor templates even before override.
3. **Search preview omits all money** — advisors cannot see price before apply.
4. **Demo seeder systematically creates null `part_cost_cents`** — trains zero-cost path.
5. **RO concern toolbar “Add Common Job”** is a second entry besides Add Work modal — click-path shorter than Settings.
6. **Vehicle history modal** often overlays RO and can obscure the Common Job picker (local UX friction; may be environment/state specific).
7. **Oil Service / Testing Package** sit beside Common Job in Add Work but are different authorities.
8. **LaborRateAuthorityTest** already encodes menu/package labor conflict messaging with RepairPal — fixed labor price on template is partially real.
9. **Permissions split**: SettingsManage vs RepairOrdersManage — advisors who can apply may be unable to create without settings capability (role mapping not fully matrix-tested in this pass).
10. **Tax/fee inheritance** follows ordinary RO concern billing / shop fee profile at recalculation — templates do not store tax flags.

## Disagreements / alternatives

| Topic | ChatGPT posture | Cursor posture |
| --- | --- | --- |
| Naming | Open decision | Prefer user-facing **Canned Jobs**; keep `WorkTemplate` internally |
| Library placement | Open | Prefer first-class operational library; Settings for defaults/permissions only |
| Package pricing | Compare allocation methods | Prefer **explicit package subtotal + auditable discount/allocation line** over silent labor absorption; reuse financial authority |
| Zero cost | Investigate | Treat as **verified defect-class risk**; require unresolved-cost state before implementation of “fix” |
| Multi-line recall | Verify | Treat as **verified defect**; fix in Phase 1 or with recall improvements — do not ship more recall UX until allocation defined |

## Status of ChatGPT docs

Preserve and extend — do not delete. This file records independent verification so owner/ChatGPT/Cursor share one hub.
