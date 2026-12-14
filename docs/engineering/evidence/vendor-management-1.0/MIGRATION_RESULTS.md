# Legacy supplier harvest — local review DB

**Environment:** Herd `ark-vendors.test` / DB `ark_core_ro_financial`  
**Migration:** `database/migrations/2026_12_14_120000_create_vendors_and_line_vendor_id.php`

## Results (post-migrate)

| Metric | Count |
| --- | ---: |
| Vendor directory rows | 7 |
| Lines with `vendor_id` | 790 |
| Lines with non-empty `vendor_name` | 790 |

Harvest is idempotent: exact normalized-name duplicates within the shop collapse to one vendor; empty supplier text left alone; `vendor_name` retained as snapshot.

Additional review vendors created via Settings / inline picker: Worldpac (later deactivated), NAPA Auto Parts, RockAuto.
