# Portable Shop Archive — stranger-box acceptance (Phase 4)

**Date:** 2026-12-01  
**Core PR:** [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330)  
**Stancl PR:** [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416)

## Drill SHAs (this run)

| Artifact | SHA |
| --- | --- |
| Core (drill tip) | `fdacc516e827ffbe6ff9f72015cd384c0ed9e4b6` |
| Stancl (drill tip) | `6f90fb87434fc957513e448c30ac17fb064b1884` |
| Stancl Core pin (`composer.lock`) | must equal Core drill tip |

**Claim:** Rich synthetic dual-shop export → MySQL stranger import **passes** on loopback rehearsal. Full browser curl UI still blocked when `APP_URL` forces HTTPS on local `artisan serve`; credential auth attestation passes in acceptance script.

## Harness

```bash
bash deploy/rehearsal/portable-shop-archive-stranger-box.sh
# from ark-stancl; optional ARK_CORE_PATH; loopback MySQL PSA_MYSQL_PORT (default 3306)
```

Latest local run target: `PORTABLE_ARCHIVE_STRANGER_BOX=PASS` (see `review-artifacts/portable-shop-archive-rich/rich-run.log`).

## Pass / fail matrix

| # | Requirement | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Pin Stancl #416 to Core drill SHA | **PASS** | `composer.lock` after pin bump |
| 2 | Disposable MySQL strict apply | **PASS** | `ShopArchiveMysqlApplyTest` + CLI minimal fixture |
| 3 | `portable_encrypted_columns` | **PASS** | Existing unit/feature gates |
| 4 | Dual-shop rich fixture (demo operational) | **PASS** | `ShopArchiveRichStrangerRehearsalTest` + `PortableArchiveRichShopFactory` (DemoWorkflow + DemoReporting) |
| 5 | Owner `/app/archive-export` + secure download | **PASS** | Rich rehearsal HTTP export job + `ShopArchiveExportTest` |
| 6 | Import clean standalone (CLI) | **PASS** | `portable-shop-archive-stranger-rich-acceptance.php` |
| 7 | Authenticated UI / new RO | **PARTIAL** | `Auth::attempt` + new RO numbering in acceptance; browser curl blocked by https `APP_URL` |
| 8 | Per-invoice / customer financial reconcile | **PASS** | `verifyDestinationFinancials` + `stranger-acceptance.json` |
| 9 | Interrupted / corrupt tests | **PASS** | Unit/feature adversarial (sqlite) |
| 10 | Auth lifecycle export gates | **PASS** | `ShopArchiveExportTest` |
| 11 | Reproducible harness explicit pass/fail | **PASS** | Skips now fail closed; rich path mandatory |
| 12 | Screenshots | **PARTIAL** | Desktop `screencapture` on harness; no in-app browser shots |
| 13 | Evidence markdown | **PASS** | This file |

## Apply fixes (this drill)

1. `repair_orders.repair_order_id` is shop number, not FK (`config/shop-archive-fields.php`).
2. Null staff FKs when `staff_users` omitted from archive (`ShopArchiveRowApplier`).

## Evidence paths

| Artifact | Path |
| --- | --- |
| Harness | `ark-stancl/deploy/rehearsal/portable-shop-archive-stranger-box.sh` |
| Rich export | `ark-stancl/review-artifacts/portable-shop-archive-rich/psa-rich-export.zip` |
| Rich context | `ark-stancl/review-artifacts/portable-shop-archive-rich/rich-export-context.json` |
| Stranger acceptance | `ark-core/review-artifacts/portable-shop-archive-rich/stranger-acceptance.json` |
| Screenshot | `ark-core/review-artifacts/portable-shop-archive-rich/screenshots/` |

**Release:** PRs #330 / #416 **not merge-authorized**.