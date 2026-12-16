# Open decisions — owner register (updated)

Owner-accepted architectural direction for I0 / Phase 1 product framing is recorded in [OWNER_ACCEPTED_DECISIONS.md](OWNER_ACCEPTED_DECISIONS.md). I0 implementation: PR [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381).

| ID | Decision | Cursor lean | Needs owner | Owner |
| --- | --- | --- | --- | --- |
| D1 | User-facing name | Canned Jobs | — | ✅ Accepted |
| D2 | Library placement | First-class ops library | Phase 1 product | ✅ Accepted (not I0) |
| D3 | Delegated catalog management | create / manage / pricing approved; duplicate+save-as under create | Independent packet review | ✅ Mapping approved |
| D4 | Independent catalog pricing | `canned_jobs.pricing` ≠ `pricing.override` | Independent packet review | ✅ Mapping approved |
| D5 | Save-as from Repair Action | Yes + strip PII | — | ✅ Accepted |
| D6 | Categories Phase 1 | Organizational keys; 12 initial names | Architecture review of schema | ✅ Direction accepted |
| D7 | Phase 1 pricing | Dynamic + legacy line prices only; **no** inferred packages | — | ✅ Accepted |
| D8 | Phase 2 package allocation | Proportional exact cents preferred working direction; **not** implement now | Phase 2 | ☐ Deferred |
| D9 | Unknown cost representation | `part_cost_cents` null; stop →0 | — | ✅ I0 shipped |
| D10 | Known sell + unknown cost on customer docs | Allow sell with GP unknown + acknowledge | — | ✅ I0 shipped |
| D11 | Unresolved customer send/auth gate | Concern-scoped block of incomplete included scope | — | ✅ I0 shipped |
| D12 | Phase 1 unresolved architecture | Ordinary RO lines + honesty + gates (not stub table) | — | ✅ I0 shipped |
| D13 | Historical observation unit | Work group sold-hour sum | — | ✅ I0 shipped |
| D14 | Multi-line prepare | Proportional + residual; comparability beyond equal line-count | — | ✅ I0 shipped |
| D15 | Server validate recall hours/tier | Re-resolve; reject tampered client | — | ✅ I0 shipped |
| D16 | Oil / Testing | Remain separate | — | ✅ Accepted |
| D17 | Sublet on templates | Phase 2 | Medium | ☐ Deferred |
| D18 | Preferred vendor on template | Phase 2 suggestion | Medium | ☐ Deferred |
| D19 | Sequencing | **I0 integrity** authorized separate from library | — | ✅ I0 merged `9001a417` |
| D20 | Legacy zero-cost RO lines | Forward-only; no rewrite | — | ✅ Accepted |
| D21 | New ArkCapability | Three caps approved | Independent packet review | ✅ Mapping approved |
| D22 | Fee inside fixed package | Decide with D8 | Phase 2 | ☐ Deferred |
| D23 | Program/RepairPal vs fixed package | Advisor confirm on conflict | Medium | ☐ Phase 2 |

## Remaining architecture-review items

- Independent re-review of the 1a guardrails on PR #383. Implementation stays unauthorized until that review accepts them.
- Role-default editor deferred until owner/admin authorization is specified and tested.
- ADR CJ-007: stamped labor category minima. Separate from 1a. Not a pricing-engine rewrite.
- Pre-existing `EstimateTotalsCalculator` tax fallback when context tax is null. Separate audit.
- Optional later cleanup of the unwired Dragon Assist POST. Not a Phase 1 feature.

## Still deferred

Inventory, smart OEM catalogs, public menus, AI, live sync, heavy versioning, fixed package allocator.
