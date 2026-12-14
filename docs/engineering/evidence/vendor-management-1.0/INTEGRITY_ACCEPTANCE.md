# Vendor Management 1.0 — Final integrity acceptance

**Branch:** `feature/vendor-management-1.0`  
**Prior reviewed SHA:** `dd688a3f3c56a16a89b7a5d2addc0a63caa3350a`  
**Herd:** http://ark-vendors.test (`admin@ark.test` / `password`)

## Historical vendor snapshot

| Check | Result |
| --- | --- |
| Directory rename (RockAuto → RockAuto West) | Line 77 still shows acquisition name **RockAuto** |
| Open/edit unrelated fields / open-save with same `vendor_id` | Snapshot stays **RockAuto**; sell **$99.90** / cost **$54.00** unchanged |
| Explicit vendor change | Updates `vendor_id` + snapshots current directory name |
| Deactivated vendor on existing line | Remains associated; new selection of inactive rejected |
| Finalized invoice / financial snapshots | Untouched (line pricing path only; no invoice rewrite) |

Implementation: `ResolveLineVendor::forLine()` preserves `existingLine.vendor_name` when `vendor_id` is unchanged.

## Legacy integration compatibility

| Path | Behavior |
| --- | --- |
| PartsTech / dealer quote (`vendor_name` only) | Exact active normalized match may set `vendor_id`; unresolved names kept as text; **no auto-create** |
| Stale FK vs new import name | Clears `vendor_id` when acquisition string no longer matches linked vendor / snapshot |
| PartsTech + dealer quote create | Persist `vendor_id` from pricing resolution when matched |
| Open/save existing part with legacy text | Preserved via snapshot rules |

## Vendor-only pricing preservation

Pest + Herd: changing vendor only keeps cost, sell, matrix key, qty. Matrix-priced line 77 cancel/dismiss after vendor inspect left sell at **$99.90**.

## Browser (Herd)

- Edit Part: historical **RockAuto** after directory rename; Escape dismiss without mutating price.
- Add Sublet: **Machine shop rotor resurface** + **Denver Warehouse** (`vendor_id=2`); cost $35 / sell $65.
- Sublet line card now shows vendor badge (parity with parts).
- Screenshots under `browser/` plus this note.

Continuous Chrome recording: not captured by the agent session; owner can record on Herd if desired.

## Regression

```bash
php bin/pest tests/Feature/Operations/Vendors tests/Unit/Operations/VendorNameNormalizerTest.php --compact
# 16 passed

node --test resources/js/ark-vendor-selector.test.js \
  resources/js/ark-line-financial-dropdown.test.js \
  resources/js/ark-workspace-modal-dismissal.test.js \
  resources/js/ark-ro-workspace-memory.test.js \
  resources/js/ark-workspace-dirty.test.js
# 27 passed

bash scripts/assert-public-lineage.sh  # ok
php scripts/assert-no-communications.php --routes <route-list.json>  # baseline report, exit 0
```

## Future inventory

Unchanged: `FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md` many-to-many design. No PO/stock tables in this PR.

## Boundaries

No production deploy. No Stancl pin change. No Forward. VizyPay RC preserved.
