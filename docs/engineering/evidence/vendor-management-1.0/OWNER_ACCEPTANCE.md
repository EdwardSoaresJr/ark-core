# Vendor Management 1.0 — Owner acceptance

**Branch:** `feature/vendor-management-1.0`  
**Herd:** http://ark-vendors.test  
**Login:** `admin@ark.test` / `password`

## Review URLs

| Step | URL |
| --- | --- |
| Vendors directory | http://ark-vendors.test/app/settings/vendors |
| Add vendor | http://ark-vendors.test/app/settings/vendors/create |
| RO #16 part editor | http://ark-vendors.test/app/repair-orders/16?editing_line=77 |

## Demonstrated (browser)

1. Settings → Vendors lists harvested + created vendors.
2. Created **Worldpac** via Settings (name-only); later deactivated (excluded from Active filter).
3. Migration harvest linked ~790 lines with `vendor_id` from legacy `vendor_name`.
4. Edit Part modal: searchable vendor trigger (ops-fin-dropdown); Escape / outside-click / toggle close.
5. Inline create: searched RockAuto → Add New Vendor → persisted to directory (independent of line save).
6. Selected **RockAuto** on line 77; all part fields preserved (description, cost 54.00, sell 99.90, qty, part #, order note).
7. Saved part; reopened — Vendor remains **RockAuto** (`vendor_id=7`, snapshot name).
8. RockAuto appears in Settings Vendors directory.
9. Deactivated Worldpac; Active list excludes it; historical line associations unchanged.

Screenshots: `browser/01`–`08`.

## Owner walkthrough still useful

- Add Sublet with vendor (selector wired; exercise in UI).
- Dirty-state: open/dismiss selector without change vs change vendor (JS coverage includes dropdown/dirty slice).
- Continuous Chrome screen recording (screenshots + live Herd URL provided; full video not captured in agent session).

## Boundaries

No production deploy. No Stancl pin change. No Forward activation. No PO/inventory workflows.
