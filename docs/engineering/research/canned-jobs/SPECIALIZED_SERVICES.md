# Engine Oil Service & Testing Packages vs Canned Jobs

**Status:** recommendation for owner — not consolidation authorization.

## What exists

| System | Authority | Behavior |
| --- | --- | --- |
| Canned Jobs (`WorkTemplate`) | ApplyWorkTemplateAction | Authors ordinary labor/part/fee/note lines; detach |
| Engine Oil Service | `App\Ark\Operations\Maintenance\*` (`AddEngineOilServiceAction`, extra quarts, sticker gates) | Maintenance service lifecycle, vehicle oil history, installed confirmation |
| Testing Package | `AuthorizeTestingPackageAction` + `WorkAuthorization` | Creates concern/work group/**Package** line at **$0 until Pricing Policy**, authorization outcome recording |

All three appear in Add Work modal — **different financial/lifecycle contracts**.

## Options

### A. Remain separate (Cursor lean)

Keep specialized workflows. Canned Jobs do not replace oil or testing.

| Benefit | Risk |
| --- | --- |
| No migration of WorkAuthorization / MaintenanceService | Slight UX overlap in Add Work |
| Preserves intentional $0 package placeholder semantics distinct from unknown cost bug | Advisors learn three entry points |

### B. Specialized configurations of reusable jobs

Encode oil/testing as canned jobs with flags.

| Benefit | Risk |
| --- | --- |
| One library | High — breaks authorization outcomes, oil extras, sticker gates, package line type |
| | Financial policy unfinished for testing ($0 line) |

### C. Reference canned jobs without sharing authority

Oil/testing may *suggest* a canned job id for estimate lines but keep their engines.

| Benefit | Risk |
| --- | --- |
| Optional reuse of descriptions | Dual maintenance if overused |

## Recommendation

**A for Phase 1–3.** Revisit C only if product wants shared descriptions. Never merge Testing Package’s intentional $0 package line with unknown-cost handling for parts.
