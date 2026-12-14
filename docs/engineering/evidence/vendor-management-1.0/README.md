# Vendor Management 1.0 — Evidence pack

## Production baseline (do not regress)

- Core: `800d0e7901f09aaf4c63d9d38bb53750162f670d`
- Stancl: `b11435f88201c876a785bf9f5bfb01576328a8a8`
- VizyPay certification RC and production payment config: untouched

## Local review

| | |
| --- | --- |
| Host | http://ark-vendors.test |
| Login | `admin@ark.test` / `password` |
| Branch | `feature/vendor-management-1.0` |
| Worktree | `/Users/edwardsoares/Herd/ark-core-vendors` |

## Key URLs

- Vendors directory: http://ark-vendors.test/app/settings/vendors
- RO #16 Edit Part: http://ark-vendors.test/app/repair-orders/16?editing_line=77

## Automated tests

```bash
php bin/pest tests/Unit/Operations/VendorNameNormalizerTest.php tests/Feature/Operations/Vendors --compact
# 10 passed

node --test resources/js/ark-vendor-selector.test.js \
  resources/js/ark-line-financial-dropdown.test.js \
  resources/js/ark-workspace-modal-dismissal.test.js \
  resources/js/ark-ro-workspace-memory.test.js \
  resources/js/ark-workspace-dirty.test.js
# 27 passed (financial integrity slice + vendor selector)
```

## Architecture (summary)

See [DISCOVERY.md](./DISCOVERY.md) and [FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md](./FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md).

- Shop-scoped `vendors` table (not Directory suppliers).
- `repair_order_lines.vendor_id` + snapshot `vendor_name`.
- Non-destructive harvest migration; deactivate over delete.
- Settings CRUD + RO part/sublet searchable selector with inline create.

## Browser screenshots

Under `browser/`.

## Boundaries

No production deploy. No Stancl pin change. No Forward. No PO/inventory workflows.
