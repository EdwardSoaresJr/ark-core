# Portable Shop Archive — stranger-box E2E (synthetic, honest)

**Date:** 2026-12-01  
**Core PR:** [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330)  
**Stancl PR:** [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416)  

**Core SHAs:** `216afa717ab89e2a8ae861b40dcd97d288cd05db` (initial foundation) → `b41bd3f8a27f67b657e7466cb748d8d71ba97101` (autoload fix for Stancl dist pin)  
**Stancl SHAs:** `24caf08cc045fcf7ae04eed6ebc1eac5c5b12cc2` → `2142e65fccd9e59256aa2387fdbc7575c380ee1c` (pin + docs) → *(pending push)* CI workflow autoload step + pin `b41bd3f8…`  

**Claim:** Phase 4 export scaffolding + Core importer are **not** complete business portability. This document records what was exercised locally without production hosts or customer data.

## Scope attempted

| Step | Target |
| --- | --- |
| Two synthetic SaaS shops | Stancl PHPUnit `CommercialFixtures::signUp` (multiple tenants in one suite) |
| Owner export via `/app/archive-export` | `ShopArchiveExportTest::test_owner_can_request_and_download_complete_portable_archive` |
| Secure download | Tokenized GET; cross-tenant denied (`test_cross_tenant_download_is_denied`) |
| Clean standalone Core import | `ark:shop-archive-import` on disposable MySQL `ark_psa_stranger_e2e` with **different** `APP_KEY` than SaaS |
| Authenticated UI / new RO / screenshots | **Not run** (no disposable full-stack stranger host in this session) |

## Pass / fail matrix

| Goal | Result | Notes |
| --- | --- | --- |
| Core #330 HEAD verified | **PASS** | `gh pr view 330` → `216afa71…`; advanced to `b41bd3f8…` for Stancl CI |
| Stancl pin matches Core tip | **PASS** (after second pin bump) | `composer.lock` → `b41bd3f8a27f67b657e7466cb748d8d71ba97101` |
| Stancl `@group shop-archive` (local) | **PASS** | 13 tests, 115 assertions on first run after pin `216afa71` |
| Stancl shop-archive CI | **FAIL** then **FIX PENDING** | Dist zip lacks `tests/`; `AppServiceProvider` no longer imports `Tests\`; workflow uses `--no-autoloader` + strip `autoload-dev` |
| Core ShopArchive pest suite | **PASS** | 13 tests, 28 assertions (sqlite in-memory) |
| SaaS export zip structure | **PASS** | `manifest.json`, `checksums.sha256`, `payload/tables/*.jsonl` |
| Core preview of live SaaS zip | **PASS** | `stage: preview_validated`, `ready_for_apply: true` |
| SaaS zip operational row counts | **EMPTY** | Sign-up-only shops → 0 customers/ROs in archive (no bulk seed in export tests) |
| MySQL apply on stranger DB (fixture archive) | **FAIL** | `SQLSTATE[22007]`: ISO `2026-12-01T12:00:00Z` rejected for `created_at` (sqlite apply tests pass; MySQL does not) |
| Import apply + auth + RO + media + financials UI | **NOT RUN** | Blocked on rich export seed + MySQL datetime apply + attachment path rewrite |
| Cross-tenant leak after import | **NOT PROVEN** | DB isolation tests export-side only |
| Fingerprints / money / attachment hashes end-to-end | **PARTIAL** | Core reconciliation on preview only; no post-apply compare |

## Blockers (do not claim complete portability)

1. **Rich synthetic export** — PHPUnit signup shops do not populate customers, ROs, ledger, or attachments; `stancl:demo-shop` requires a Super Admin operator not present in this workspace.
2. **MySQL datetime apply** — JSONL timestamps exported from fixtures (and possibly ISO strings) fail MySQL strict mode on `ark:shop-archive-import --apply`; importer tests use sqlite.
3. **Attachment path rewrite** — Documented in [shop-archive-e2e-gaps.md](../../../installation/shop-archive-e2e-gaps.md); public `/storage` serving not exercised.
4. **Full stranger host** — No second Docker/Herd site with fresh `APP_KEY`, installer `/setup` import, and staff login in this run.
5. **Stancl CI dist autoload** — Pinned Core GitHub zip does not ship `tests/`; coordinated Core + workflow fix required (in flight).

## Commands (non-Docker / Herd)

### Stancl export gate (local)

```bash
cd /Users/edwardsoares/Herd/ark-stancl
git checkout feat/portable-shop-archive-phase4
composer install
./vendor/bin/phpunit --group shop-archive
```

### Core validate SaaS zip (preview only)

```bash
cd /Users/edwardsoares/Herd/ark-core
git checkout feat/portable-shop-archive-phase4
php artisan ark:shop-archive-import /path/to/export.zip --preview
```

### Stranger MySQL apply (attempted; failed on datetimes)

```bash
mysql -h127.0.0.1 -uroot -e "CREATE DATABASE IF NOT EXISTS ark_psa_stranger_e2e"
cd /Users/edwardsoares/Herd/ark-core
DB_DATABASE=ark_psa_stranger_e2e php artisan migrate:fresh --force
php artisan ark:shop-archive-import /path/to/minimal-fixture.zip --apply --force
```

Docker parity: use the same commands inside a clean Core container with an isolated MySQL service; mount the zip read-only. Phase 3A full-application drill ([#417](https://github.com/EdwardSoaresJr/ark-stancl/pull/417)) covers **SQL backup** stranger-box, not portable archive.

## Evidence paths (local)

| Artifact | Path |
| --- | --- |
| Stancl export zips (PHPUnit) | `ark-stancl/storage/app/private/shop-archive-exports/{tenant}/*.zip` |
| Core import staging | `ark-core/storage/framework/shop-archive-import/` |
| Disposable MySQL DB | `ark_psa_stranger_e2e` (may be dropped by operator) |
| This matrix | `docs/engineering/evidence/portable-shop-archive-stranger-box/PORTABLE_ARCHIVE_STRANGER_BOX_EVIDENCE.md` |

## Related: Stancl PR #417 (Phase 3A SQL recovery)

Not a portable-archive proof. Authenticated recovery acceptance **passed** on restored Docker stack with documented skips:

| Item | Verdict for #417 merge |
| --- | --- |
| Public `/storage/phase3a-drill/…` **403** | **Not a merge blocker** — rehearsal nginx denies unauthenticated storage; attachment integrity checked via reconcile **hashes**, not browser URLs |
| Store-credit customer HTTP **SKIP** | **Not a merge blocker** for Phase 3A scope — synthetic seed lacks `store_credit_balance_cents > 0`; financial aggregates still reconciled in JSON compare |

Recommend merging #417 only when its own CI + operator drill evidence is acceptable; it does **not** unblock Phase 4 portable archive merge.

## Release state

**NOT** complete portability. Draft PRs #330 / #416 remain **not merge-authorized**.