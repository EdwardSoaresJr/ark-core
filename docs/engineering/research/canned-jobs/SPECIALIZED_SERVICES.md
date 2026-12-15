# Engine Oil Service & Testing Packages vs Canned Jobs

**Status:** recommendation for owner — not consolidation authorization.  
**Verified:** independent code inspection (no `WorkTemplate` / `created_from_template` under `Maintenance/` or `WorkAuthorization/`). Add Work UX only is shared (`workspace-modal/host.blade.php` tasks: concern, oil, testing, saved-work).

## What exists

| System | Authority | Line model | Side aggregate | Detach / lifecycle |
| --- | --- | --- | --- | --- |
| Canned Jobs (`WorkTemplate`) | `ApplyWorkTemplateAction` | Many labor/part/fee/note lines; **rejects** `Package` | Provenance: `created_from_template_id` | Apply-and-detach |
| Engine Oil Service | `AddEngineOilServiceAction` + Maintenance\* | One `RepairOrderLineType::Package` | `MaintenanceService` | Vehicle required; confirm install; cancel; sticker; extra quarts |
| Testing Package | `AuthorizeTestingPackageAction` | One `Package` line at **$0 until Pricing Policy** | `WorkAuthorization` | Permission + outcome; not execution/pricing owner |

### Financial boundaries (why consolidation is risky)

| | Engine Oil | Testing | WorkTemplate |
| --- | --- | --- | --- |
| Sell | Fixed package from `EngineOilShopDefaults` (shop default **8995** cents) — not `RepairOrderLinePricing` | Intentional $0 placeholder | Per-line via `RepairOrderLinePricing` / matrix / menu |
| Extras | `AddExtraOilQuartsAtCostAction` — part **at cost**, does not mutate package | Pricing deferred | N/A |
| Intent | Maintenance package + install proof | Diagnostic authorization / outcome | Reusable multi-line blueprint |

Testing Package intentional **$0 Package** must never be conflated with the WorkTemplate unknown-cost→zero defect.

## Key paths

- Maintenance: `app/Ark/Operations/Maintenance/` (`AddEngineOilServiceAction`, `ConfirmEngineOilInstalledAction`, `AddExtraOilQuartsAtCostAction`, `EngineOilShopDefaults`, `MaintenanceService`)
- Testing: `app/Ark/Operations/WorkAuthorization/` (`AuthorizeTestingPackageAction`, `RecordTestingPackageOutcomeAction`, `WorkAuthorization`)
- Templates: `app/Ark/Operations/WorkTemplates/`
- Tests: `MaintenanceEngineOilServiceTest`, `WorkAuthorizationTestingPackageTest`, `WorkTemplatesTest`

## Options

### A. Remain separate (Cursor lean)

| Benefit | Risk |
| --- | --- |
| No migration of `WorkAuthorization` / `MaintenanceService` | Slight UX overlap in Add Work |
| Preserves distinct Package vs component-line economics | Three entry points to learn |

### B. Specialized configurations of reusable jobs

| Benefit | Risk |
| --- | --- |
| One library | **High** — breaks outcomes, oil extras/sticker, Package line type, oil defaults authority |

### C. Reference canned jobs without sharing authority

| Benefit | Risk |
| --- | --- |
| Optional shared descriptions later | Dual maintenance if overused |

## Recommendation

**A for Phase 1–3.** Revisit **C** only for non-owning description reuse. Never merge Testing’s intentional $0 package line with unknown-cost handling for canned-job parts.
