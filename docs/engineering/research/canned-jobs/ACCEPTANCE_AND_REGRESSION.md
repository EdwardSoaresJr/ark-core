# Acceptance criteria & regression test matrix

**Status:** I0 integrity rows shipped on main (`9001a417`). Product Phase 1 rows are proposed tests for future implementation PRs after architecture review.

## Integrity — unknown cost

| ID | Before (today) | After (proposed) |
| --- | --- | --- |
| UC1 | Template part `part_cost_cents=null` → RO `part_cost_cents=0` | Remains **null** |
| UC2 | Margin shows 100% with zero cost | GP/margin **Unknown** when cost null |
| UC3 | Intentional template cost 0 | Remains 0; labeled intentional |
| UC4 | Customer-supplied apply | Uses `PartLineSource::CustomerSupplied`; no fake shop cost |
| UC5 | Concern with unresolved included sell | Customer estimate send / auth blocked for that concern; other concerns ok |
| UC6 | Internal draft | Still editable |

## Integrity — historical recall

| ID | Before | After |
| --- | --- | --- |
| HR1 | Multi-labor samples counted per line | Counted per **work group** |
| HR2 | Default hours = first labor only | Sum of labor quantities |
| HR3 | Override 3.25 on 1.00+0.50 → 3.25+3.25 | → **2.17+1.08** (proportional) |
| HR4 | Client posts hours=9.99 tier=exact | Rejected unless matches server (±ε) or override capability |
| HR5 | Possible tier | No auto-prepare |
| HR6 | Unequal labor line counts | Display-only (lean) |
| HR7 | Copy never says OEM/book | Assert UI strings |

## Apply-and-detach / finance

| ID | Case |
| --- | --- |
| AD1 | Edit template after apply does not change RO lines |
| AD2 | Dynamic labor on a new apply uses `LaborAuthority` for **that RO**. Unstamped living ROs may use live fallback. Stamped ROs keep frozen rates after a later shop default change. |
| AD3 | Explicit menu labor keeps MenuOrPackage reason; RepairPal conflict flash still works |
| AD4 | Closed RO cannot apply |
| AD5 | Tax/fees still via existing calculator |

## Product Phase 1

| ID | Case |
| --- | --- |
| P1 | Library route reachable; Settings not sole editor |
| P2 | Labels say Canned Jobs (user-facing) |
| P3 | Save-as strips VIN/customer/payment/tech; free-text review |
| P4 | Preview does not show $0.00 as complete unknown cost |
| P5 | Duplicate/retire/restore still work |
| P6 | Oil/Testing still separate |
| P7 | Create without manage cannot edit/retire existing jobs |
| P8 | `pricing.override` cannot change catalog prices |
| P9 | Current `settings.manage` authors keep catalog access after upgrade |
| P10 | Advisors without new grants do not gain catalog write |
| P11 | Direct HTTP respects the same matrix as the UI |
| P12 | RO-context preview matches apply under a frozen pricing profile |
| P13 | Library-without-RO preview is labeled indicative |
| P14 | Twelve default categories exist; uncategorized templates remain |
| P15 | Category edits do not change labor rates, matrices, tax, or reports |
| P16 | Quick apply refused or forced to review when readiness is incomplete |
| P17 | Duplicate requires `canned_jobs.create`; without pricing the copy stores blank money |
| P18 | Save-as requires create + `repair_orders.manage`; no separate save-as capability |
| P19 | Manage without pricing preserves prices when money fields are omitted |
| P20 | Forged catalog price changes or blank-money clears without pricing return 403 |
| P21 | Manage may change hours/qty without rewriting stored unit prices |
| P22 | Staff extras cannot be self-granted or granted beyond the actor’s held allowlisted caps |
| P23 | Second deploy/sync does not restore revoked canned-job grants |
| P24 | Live category-minima example is recorded; preview still equals apply on current LaborAuthority |
| P25 | Catalog index is reachable with canned-job caps and without `repair_orders.manage` |
| P26 | Apply/picker still require `repair_orders.manage` |
| P27 | Create-only save shows confirmation and no edit action |
| P28 | Manage-only reorder preserves each line id’s prices |
| P29 | Stale, forged-id, or forged-price updates roll back with no write |
| P30 | Non-admin Staff actor cannot assign Admin; role-default editor is absent in 1a |

## Suites to extend

- `WorkTemplatesTest`  
- `HistoricalWorkRecallTest`  
- `CannedJobsI0IntegrityTest`  
- `AllocateHistoricalLaborHoursTest`  
- `AdditiveAuthorizationSyncTest`  
- `StaffNavigationTest`  
- `StaffMemberManagementTest`  
- `LaborRateAuthorityTest`  
- Document/portal/authorization feature tests  
- `RepairOrderPartsProcurementTest` for customer-supplied interaction  

## Non-goals for first test wave

Package allocator, inventory, VIN smart parts, SaaS multi-location libraries.
