# Portable Shop Archive — stranger-box acceptance (Phase 4)

**Date:** 2026-12-01  
**Core PR:** [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330)  
**Stancl PR:** [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416)

## Drill SHAs (this run)

| Artifact | SHA |
| --- | --- |
| Core (drill tip) | `3a7add0843ed7c50d5979506ec6d42a6949fae7a` |
| Prior Core tip | `882698cd3ee3decebb56894aa0117e33927377e2` (MySQL normalize; superseded by sequence-reconcile fix) |
| Stancl (drill tip) | `58b6b25cb5c5b40ab90eff3be35f4a58df199714` |
| Stancl Core pin (`composer.lock`) | `3a7add0843ed7c50d5979506ec6d42a6949fae7a` |

**Claim:** **NOT** complete business portability. Foundation + synthetic gates pass; rich dual-shop export → authenticated standalone verification remains open.

## Harness

```bash
bash deploy/rehearsal/portable-shop-archive-stranger-box.sh
# from ark-stancl; optional ARK_CORE_PATH; loopback MySQL on PSA_MYSQL_PORT (default 3306)
```

Latest local run: `pass=4 fail=1 skip=3` → `PORTABLE_ARCHIVE_STRANGER_BOX=FAILED` (explicit: `ARK_TEST_MYSQL=1` not configured for `composer test:mysql` integration).

Log: `ark-core/review-artifacts/portable-shop-archive-stranger-box-run2.log`

## Pass / fail matrix

| # | Requirement | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Pin Stancl #416 to Core drill SHA | **PASS** | `composer.lock` → `3a7add08…`; pushed `58b6b25c` |
| 2 | Disposable MySQL strict apply (timestamps) | **PARTIAL** | CLI apply **PASS** on `ark_psa_stranger_harness`; `tests/Integration/MySql/ShopArchiveMysqlApplyTest.php` requires `ARK_TEST_MYSQL=1` (**FAIL** in harness when unset) |
| 3 | `portable_encrypted_columns` | **PASS (fixture)** | Production `config/shop-archive.php` map is **empty** (no live encrypted business column registered). Envelope path: `ShopArchivePortableSecretTest` + Stancl export `ShopArchivePortableFieldExporter` |
| 4 | Dual-shop rich fixture (bulk operational) | **FAIL** | PHPUnit sign-up shops only; `BulkOperationalDemoSeeder` not wired to export acceptance |
| 5 | Owner `/app/archive-export` + secure download | **PASS** | `ShopArchiveExportTest` (14 tests, 122 assertions local) |
| 6 | Import clean standalone (CLI) | **PASS** | `ark:shop-archive-import … --apply` on disposable DB, distinct `APP_KEY` |
| 7 | Authenticated UI / new RO / authorized media | **FAIL** | No disposable full-stack stranger host in this run |
| 8 | Per-invoice / customer financial reconcile E2E | **PARTIAL** | Preview + post-apply ledger on **minimal** fixture only |
| 9 | Interrupted / corrupt / missing attachment tests | **PASS** (unit/feature) | `ShopArchiveAdversarialTest`, command tests (sqlite) |
| 10 | Auth lifecycle (revoke, cross-tenant, former sub, RecoveryOwner spoof) | **PASS** | `ShopArchiveExportTest` incl. `test_changing_master_admin_email_without_recovery_identity_does_not_grant_export` |
| 11 | Reproducible harness explicit pass/fail | **PASS** | `deploy/rehearsal/portable-shop-archive-stranger-box.sh` |
| 12 | Screenshots | **FAIL** | Not captured |
| 13 | Evidence markdown | **PASS** | This file |

## Security checks

| Check | Result |
| --- | --- |
| `RecoveryOwnerIdentity` not spoofed by email edit alone | **PASS** (PHPUnit) |
| Download re-auth (token hash + authorized staff id) | **PASS** (existing export tests) |
| Archive confidentiality (private storage path, no secrets in customer JSONL probe) | **PASS** (`test_secrets_never_appear_in_portable_archive_payload`) |
| Production IP/host refused in harness | **PASS** (pattern guard in script) |

## CI (links at run time)

| PR | Check | Status (snapshot) |
| --- | --- | --- |
| [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330) | gitleaks | pending after `3a7add08` push |
| [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416) | `phpunit-shop-archive` | failed on prior pin (`882698cd`); re-run expected on `58b6b25c` |

## Genuine blockers (no merge claim)

1. **Rich synthetic export** — bulk operational seed → archive row counts, attachments, store credit, AR, refunds.
2. **`ARK_TEST_MYSQL` gate** — harness fails closed without disposable `ark_test_*` account for `composer test:mysql`.
3. **Authenticated stranger standalone** — `/setup` import + staff login + authorized routes (not `/storage`).
4. **Attachment path rewrite** — live document paths after import (see `shop-archive-e2e-gaps.md`).
5. **MySQL apply fix** — `3a7add08` required moving `AUTO_INCREMENT` reconcile outside the apply transaction (DDL implicit commit).

## Commands

```bash
# Stancl export gate
cd ark-stancl && git checkout feat/portable-shop-archive-phase4 && ./vendor/bin/phpunit --group shop-archive

# Core archive tests
cd ark-core && vendor/bin/pest tests/Unit/ShopArchive tests/Feature/ShopArchive

# Stranger CLI apply (loopback MySQL only)
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=ark_psa_stranger_harness DB_USERNAME=root \
  APP_KEY=base64:$(openssl rand -base64 32) \
  php artisan migrate:fresh --force && \
  php artisan ark:shop-archive-import storage/framework/shop-archive-import/retained-archive/psa-stranger-e2e-1796158808.zip --apply --force
```

## Evidence paths

| Artifact | Path |
| --- | --- |
| Harness script | `ark-stancl/deploy/rehearsal/portable-shop-archive-stranger-box.sh` |
| Harness log | `ark-core/review-artifacts/portable-shop-archive-stranger-box-run2.log` |
| Minimal fixture zip | `ark-core/storage/framework/shop-archive-import/retained-archive/psa-stranger-e2e-1796158808.zip` |
| This matrix | `docs/engineering/evidence/portable-shop-archive-stranger-box/PORTABLE_ARCHIVE_STRANGER_BOX_EVIDENCE.md` |

**Release:** PRs #330 / #416 **not merge-authorized**. Complete portability **not** proven.