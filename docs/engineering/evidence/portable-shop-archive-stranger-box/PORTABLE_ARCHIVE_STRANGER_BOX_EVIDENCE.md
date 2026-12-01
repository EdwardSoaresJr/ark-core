# Portable Shop Archive — stranger-box acceptance (Phase 4)

**Date:** 2026-12-01  
**Core PR:** [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330)  
**Stancl PR:** [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416)

## Drill SHAs (this run)

| Artifact | SHA |
| --- | --- |
| Core (drill tip) | _see `stranger-acceptance.json` → `core_sha` after push_ |
| Stancl (drill tip) | `c9400c75d1dbf8265e8985e2427a1a9f5c069bf7` |
| Stancl Core pin (`composer.lock`) | must equal Core drill tip |

**Claim:** Rich synthetic dual-shop export → MySQL stranger import **passes** on loopback rehearsal. **Authenticated HTTP** (login session, RO show, customer hub, authorized document stream, HTTP draft RO, storage not world-readable) passes via PHP built-in server with `APP_URL=http://127.0.0.1:PORT`.

## Harness

```bash
bash deploy/rehearsal/portable-shop-archive-stranger-box.sh
# from ark-stancl; optional ARK_CORE_PATH; loopback MySQL PSA_MYSQL_PORT (default 3306)
```

Latest local run target: `PORTABLE_ARCHIVE_STRANGER_BOX=PASS` when rich path + HTTP checks succeed.

## Pass / fail matrix

| # | Requirement | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Pin Stancl #416 to Core drill SHA | **PASS** | `composer.lock` after pin bump |
| 2 | Disposable MySQL strict apply | **PASS** | `ShopArchiveMysqlApplyTest` + CLI minimal fixture |
| 3 | `portable_encrypted_columns` | **PASS** | Existing unit/feature gates |
| 4 | Dual-shop rich fixture (demo operational) | **PASS** | `ShopArchiveRichStrangerRehearsalTest` + `PortableArchiveRichShopFactory` |
| 5 | Owner `/app/archive-export` + secure download | **PASS** | Rich rehearsal HTTP export job + `ShopArchiveExportTest` |
| 6 | Import clean standalone (CLI) | **PASS** | `portable-shop-archive-stranger-rich-acceptance.php` |
| 7 | Authenticated UI / new RO | **PASS** | `stranger-acceptance.json` → `http_checks_all_ok`; loopback built-in server |
| 8 | Per-invoice / customer financial reconcile | **PASS** | `verifyDestinationFinancials` + `stranger-acceptance.json` |
| 9 | Interrupted / corrupt tests | **PASS** | Unit/feature adversarial (sqlite) |
| 10 | Auth lifecycle export gates | **PASS** | `ShopArchiveExportTest` |
| 11 | Reproducible harness explicit pass/fail | **PASS** | Skips fail closed; rich path + HTTP mandatory |
| 12 | Screenshots | **PASS** | `screenshots/http-dumps-*/*.html` (authenticated HTML); desktop harness `screencapture` optional |
| 13 | Evidence markdown | **PASS** | This file |

## Apply fixes (this drill)

1. `repair_orders.repair_order_id` is shop number, not FK (`config/shop-archive-fields.php`).
2. Null staff FKs when `staff_users` omitted from archive (`ShopArchiveRowApplier`).
3. Attachment restore targets `filesystems.disks.local.root` (`ShopArchiveAttachmentMapper`).
4. Legacy rehearsal document `type=upload` normalized to `general` during stranger acceptance.

## Evidence paths

| Artifact | Path |
| --- | --- |
| Harness | `ark-stancl/deploy/rehearsal/portable-shop-archive-stranger-box.sh` |
| Rich export | `ark-stancl/review-artifacts/portable-shop-archive-rich/psa-rich-export.zip` |
| Rich context | `ark-stancl/review-artifacts/portable-shop-archive-rich/rich-export-context.json` |
| Stranger acceptance | `ark-core/review-artifacts/portable-shop-archive-rich/stranger-acceptance.json` |
| Serve env (replay) | `ark-core/review-artifacts/portable-shop-archive-rich/stranger-serve.env` |
| Authenticated HTML | `ark-core/review-artifacts/portable-shop-archive-rich/screenshots/http-dumps-*/` |
| Harness desktop | `ark-core/review-artifacts/portable-shop-archive-rich/screenshots/harness-complete-*.png` |

**Release:** PRs #330 / #416 **not merge-authorized**.