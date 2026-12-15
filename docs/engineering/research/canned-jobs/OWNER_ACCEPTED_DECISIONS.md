# Owner-accepted architectural decisions (I0 authorization)

**Recorded:** 2026-12-15  
**Authority:** Owner authorization — I0 Financial Integrity implementation only  
**Implementation PR:** [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381) (`feature/canned-jobs-i0-integrity`)  
**Discovery tip (unchanged):** `32437cc50751df4e516515d6125594e5489220e2` (hub on PR #378)

These decisions close the corresponding rows in [OPEN_DECISIONS.md](OPEN_DECISIONS.md) for product direction. Fixed package allocation and fee inclusion remain Phase 2 (not authorized to implement).

| ID | Decision | Owner acceptance |
| --- | --- | --- |
| D1 | User-facing terminology Phase 1: **Canned Jobs** | Accepted |
| D2 | First-class operational library in Phase 1 | Accepted (not in I0) |
| D5 | Support saving existing Repair Actions as reusable canned jobs | Accepted (not in I0) |
| — | Extend WorkTemplate and WorkTemplateLine | Accepted |
| — | Preserve apply-and-detach | Accepted |
| — | Preserve existing RO financial authorities | Accepted |
| — | Preserve historical estimates, invoices, financial snapshots | Accepted |
| D16 | Keep Engine Oil Service and Testing Packages separate | Accepted |
| D7 | Support dynamic, fixed, and mixed pricing **incrementally** | Accepted (Phase 1 = dynamic + legacy line prices; fixed/mixed Phase 2) |
| D9 | Never equate unknown acquisition cost with intentional zero | Accepted — implemented in I0 |
| — | Preserve Core independence from proprietary services | Accepted |
| — | Defer inventory relationships, purchasing automation, advanced vehicle applicability | Accepted |
| D8 / D22 | Fixed package allocation and fee inclusion | **Still Phase 2** — proportional is preferred working direction, **not** authorization to implement a package allocator |
| D10 | Known sell + unknown cost: customer presentation after explicit advisor acknowledgment; profitability unknown | Accepted — implemented in I0 |
| D11 / D12 | Unresolved sell/required fitment: machine-readable on ordinary RO lines; block customer quotes/auth/invoice inclusion | Accepted — implemented in I0 |
| D13 | Historical observation unit = complete eligible Repair Actions / work groups | Accepted — implemented in I0 |
| D14 | Multi-line prepare: proportional + residual; comparability beyond equal line count | Accepted — implemented in I0 |
| D15 | Server re-resolve Historical Work Recall; client hours/tier non-authoritative | Accepted — implemented in I0 |
| D20 | Legacy zero-cost RO lines: forward-only; do not silently reclassify as intentional zero | Accepted |
| D19 | I0 integrity before / separate from library UX | Accepted — this authorization |

## Explicitly out of I0

Canned Jobs library UI/navigation/categories, save-from-RO workflow, fixed package pricing/allocator, preferred vendors, sublet templates, inventory integration, merge, production deploy, SaaS dependency pin, ViziPay staging.
