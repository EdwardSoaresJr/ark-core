# Permissions matrix — Canned Jobs

**Status:** proposed — reuse `ArkCapability`; avoid fragmentation.  
**Today:** search/apply/recall → `RepairOrdersManage`; template CRUD → `SettingsManage` (`routes/web.php`, `routes/operations/settings.php`).  
**Related:** `PricingOverride` already gates overridden line pricing on RO.

## Proposed mapping (Cursor lean)

| Action | Capability | Notes |
| --- | --- | --- |
| View library / search | `RepairOrdersManage` **or** `RepairOrdersView` | Lean: anyone who can work ROs can view active jobs |
| Apply to RO | `RepairOrdersManage` | Unchanged |
| Create new canned job (library) | `RepairOrdersManage` | Advisors can author structure |
| Save as from Repair Action | `RepairOrdersManage` | Same |
| Edit title/lines/hours (non-policy) | `RepairOrdersManage` | |
| Change pricing policy / package subtotal / intentional zeros | `SettingsManage` **or** `PricingOverride` | Lean **PricingOverride** if we want advisors without full settings |
| Update existing job from RO | `SettingsManage` or `PricingOverride` | Explicit; higher bar than save-as-new |
| Retire / restore | `SettingsManage` | Shop-wide catalog hygiene |
| View profitability on preview | `FinancialView` or existing RO inspect rules | Don’t invent new |

## Role sketch

| Role | Typical |
| --- | --- |
| Owner / Admin | All |
| Manager | All except maybe staff admin |
| Advisor | View, apply, create, save-as; policy changes if PricingOverride granted |
| Technician | View + apply only (lean); suggest save-as optional later |
| Admin employee | Settings retire/restore as today |

## SaaS / Core

Same capabilities; tenant isolation remains shop DB. No SaaS-only permission service for fundamentals.

## Avoid

New capability per button (view/apply/create/edit/retire/policy/bulk/…). Prefer the table above; add **one** capability only if PricingOverride is semantically wrong for catalog policy (`canned_jobs.manage` — **owner decision D21**, default no).
