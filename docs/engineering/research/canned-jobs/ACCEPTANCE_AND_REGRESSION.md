# Acceptance criteria & regression test matrix

**Status:** proposed tests for a future implementation PR — not written yet.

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
| AD2 | Dynamic labor picks current shop rate on new apply |
| AD3 | Explicit menu labor keeps MenuOrPackage reason; RepairPal conflict flash still works |
| AD4 | Closed RO cannot apply |
| AD5 | Tax/fees still via existing calculator |

## Product Phase 1

| ID | Case |
| --- | --- |
| P1 | Library route reachable; Settings not sole editor |
| P2 | Labels say Canned Jobs (user-facing) |
| P3 | Save-as strips VIN/customer/payment/tech |
| P4 | Preview does not show $0.00 as complete unknown cost |
| P5 | Duplicate/retire/restore still work |
| P6 | Oil/Testing still separate |

## Suites to extend

- `WorkTemplatesTest`  
- `HistoricalWorkRecallTest`  
- `LaborRateAuthorityTest`  
- Document/portal/authorization feature tests once gate hooks chosen  
- `RepairOrderPartsProcurementTest` for customer-supplied interaction  

## Non-goals for first test wave

Package allocator, inventory, VIN smart parts, SaaS multi-location libraries.
