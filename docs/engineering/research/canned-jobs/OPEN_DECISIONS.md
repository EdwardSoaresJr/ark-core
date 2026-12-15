# Open decisions — owner register (updated)

Working design preferences (not accepted ADRs): extend WorkTemplate; UI **Canned Jobs**; first-class library; apply-and-detach; reuse financial authorities; Core+SaaS without proprietary deps.

ChatGPT Architecture Review (`7719266242`) incorporated. Cursor defaults labeled **Cursor lean**.

| ID | Decision | Cursor lean | Needs owner | Owner |
| --- | --- | --- | --- | --- |
| D1 | User-facing name | Canned Jobs | Low (agreed direction) | ☐ |
| D2 | Library placement | First-class ops library | Low | ☐ |
| D3 | Create/save-as permission | `RepairOrdersManage` | Medium | ☐ |
| D4 | Pricing policy / update-from-RO permission | `PricingOverride` (else SettingsManage) | **Yes** | ☐ |
| D5 | Save-as from Repair Action | Yes + strip PII | Low | ☐ |
| D6 | Categories Phase 1 | Lightweight `category_key` | Medium | ☐ |
| D7 | Phase 1 pricing | Dynamic + legacy line prices only; **no** inferred packages | Low (agree ChatGPT) | ☐ |
| D8 | Phase 2 package allocation | Proportional exact cents **or** discount line; not silent labor absorb | **Yes** | ☐ |
| D9 | Unknown cost representation | `part_cost_cents` null; stop →0 | Low | ☐ |
| D10 | Known sell + unknown cost on customer docs | Allow sell with GP unknown + acknowledge | **Yes** | ☐ |
| D11 | Unresolved customer send/auth gate | Concern-scoped block of incomplete included scope | **Yes** | ☐ |
| D12 | Phase 1 unresolved architecture | Ordinary RO lines + honesty + gates (not stub table) | **Yes** | ☐ |
| D13 | Historical observation unit | Work group sold-hour sum | Low (agree ChatGPT) | ☐ |
| D14 | Multi-line prepare | Proportional + residual; equal line-count required | **Yes** | ☐ |
| D15 | Server validate recall hours/tier | Re-resolve; reject tampered client | Low | ☐ |
| D16 | Oil / Testing | Remain separate | Low | ☐ |
| D17 | Sublet on templates | Phase 2 | Medium | ☐ |
| D18 | Preferred vendor on template | Phase 2 suggestion | Medium | ☐ |
| D19 | Sequencing | Phase 1 bundle integrity+library; I0 hotfix optional | **Yes** | ☐ |
| D20 | Legacy zero-cost RO lines | Forward-only; no rewrite | Low | ☐ |
| D21 | New ArkCapability | Avoid; reuse existing | Medium | ☐ |
| D22 | Fee inside fixed package | Decide with D8 | **Yes** | ☐ |
| D23 | Program/RepairPal vs fixed package | Advisor confirm on conflict | Medium | ☐ |

## Recommended defaults (justification)

- **D9/D12/D15/D13:** Verified defects and attack surface; smallest honest fix.  
- **D7:** Avoid fake package math before owner picks D8/D22.  
- **D11:** Prevents customer-facing free/incomplete parts without blocking whole RO.  
- **D16:** Separate lifecycle/financial contracts (Testing $0 package ≠ unknown cost).  
- **D19:** Don’t teach broken apply via new library; allow I0 if production urgency.

## Still deferred

Inventory, smart OEM catalogs, public menus, AI, live sync, heavy versioning.
