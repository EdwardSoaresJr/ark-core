# Open decisions — owner register

Research only; no owner approval implied. Cursor recommendations are labeled **Cursor lean**.

## Decision register

| ID | Question | Cursor lean | Owner |
| --- | --- | --- | --- |
| D1 | User-facing name | **Canned Jobs**; keep `WorkTemplate` | ☐ |
| D2 | Library placement | First-class ops library; Settings = permissions/defaults | ☐ |
| D3 | Who may create/edit | Advisors create/save; managers edit shop-wide pricing policy | ☐ |
| D4 | Save from RO | Yes — review strip PII/pricing exceptions | ☐ |
| D5 | Update existing from RO | Explicit confirm + elevated permission | ☐ |
| D6 | Categories | Lightweight categories Phase 1; tags later | ☐ |
| D7 | Dynamic vs fixed coexistence | Explicit `pricing_policy` on template | ☐ |
| D8 | Package allocation method | Explicit subtotal + auditable allocation (equal / labor-first / parts-first) | ☐ |
| D9 | Unknown cost | Unresolved state; never coerce to 0; gate? | ☐ |
| D10 | Gate unresolved before customer send/approve | Soft warn vs hard block — shop policy | ☐ |
| D11 | Vehicle applicability | Optional filters Phase 3; not separate types | ☐ |
| D12 | Preferred vendor on lines | Optional suggestion Phase 2 | ☐ |
| D13 | Sublet on templates | Yes Phase 2 | ☐ |
| D14 | Historical multi-line allocation | Proportional scale **or** primary-labor-only | ☐ |
| D15 | Tax/fee in packages | Inherit shop/concern; define fee-in-package flag | ☐ |
| D16 | Template versioning | Provenance + optional version later; no heavy VCS Phase 1 | ☐ |
| D17 | Inspection association | Link recommendation Phase 3; no auto-authorize | ☐ |
| D18 | Public menu / booking | Non-owning reference later; never auto-publish | ☐ |
| D19 | Phase 1 scope | Per RECOMMENDATION.md Phase 1 bundle | ☐ |
| D20 | Remediate historical zero-cost applies | Forward-only (no RO rewrite) | ☐ |

## Answers to required questions (research posture)

1. **What is implemented?** Full WorkTemplate CRUD, search, apply, historical recall, provenance, tests — see CURRENT_STATE / SOURCE_MAP.  
2. **Why incomplete?** Naming, Settings burial, no save-from-RO, no packages/requirements/vendors/applicability, silent zero costs, weak price preview, multi-labor recall bug.  
3. **WorkTemplate sound foundation?** **Yes** — extend (Option A).  
4. **Feature name?** Lean **Canned Jobs**.  
5. **Library home?** Lean dedicated operational library.  
6. **Save from RO?** Lean yes with review strip.  
7. **Dynamic + fixed?** Explicit policy; dynamic uses live authorities; fixed locks package until edited.  
8. **Unknown parts cost?** Unresolved ≠ zero.  
9. **Vehicle-dependent parts?** Requirement placeholders + sourcing workflow.  
10. **Vendor preferences?** Suggestion only; RO captures actual.  
11. **Future inventory?** Apply creates requirements only; later reserve/PO/consume.  
12. **Historical recall?** Keep; fix allocation; observational only.  
13. **Multi-line allocation problem?** **Yes — verified defect.**  
14. **Sublet?** Lean yes on templates.  
15. **Tax/fees?** Inherit; package flag for inclusion.  
16. **Auditable packages?** Persist allocation lines/cents; no hidden residual-only default without choice.  
17. **Template changes vs historical work?** Future applies only; never rewrite.  
18. **Permissions?** Split apply vs author vs price-policy edit.  
19. **Migration risks?** Low if additive; ambiguity on legacy explicit rates / null costs.  
20. **First release?** Phase 1 bundle in RECOMMENDATION.  
21. **Defer?** Inventory, smart OEM catalogs, public menus, heavy reporting, AI.  
22. **Differentiation?** Historical shop labor + financial honesty + modern RO model.

## Industry references (verify; not feature claims)

- Tekmetric smart/regular + package pricing docs  
- Shopmonkey canned service + canned orders  
- Shop-Ware cannery / AI parts matrix canned jobs  
- Mitchell 1 Manager SE canned jobs help  
- AutoLeap canned services (thinner public detail)

## Working preference (shared with ChatGPT seed)

Extend WorkTemplate; separate applicability from pricing policy; unknown ≠ zero; preferred vendor ≠ acquisition vendor; no premature inventory schema.
