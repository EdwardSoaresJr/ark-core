# Junie Independent QA handoff — I0 Financial Integrity (PR #381)

**Status:** OUTSTANDING — Junie cannot be invoked from the Cursor remediation environment.  
**Branch:** `feature/canned-jobs-i0-integrity`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Candidate HEAD:** PR #381 branch tip. Code remediation commit: `f2aee659e8fa4ee010ec97714cffc9e5bb585d18`.

Do **not** summarize Cursor test counts as Independent QA. Challenge the implementation.

## Mission

Independently reproduce original ChatGPT defects, attempt bypasses, and verify corrections on the final committed candidate.

## Reproduce / bypass attempts

1. **Labor GP display:** RO with billed labor > 0, assigned technician with `labor_cost_cents = null`, known parts. Expect Margin Incomplete / Labor margin Incomplete — never 100% labor margin. Then set `labor_cost_cents = 0` and confirm established zero rate is allowed. Confirm owner-assigned tech with a configured rate is not treated as free labor.
2. **Parts unknown cost:** Part A $100/$60 + Part B $200/unknown. Expect known Parts GP $40, not $240.
3. **postWhenReady vs post:** Invoice + pay complete RO, then force approved line to unresolved sell. Expect identical I0 blocking reason containing `Selling price is unresolved` on `blockingReason`, `readyToPost`, FinancialPresenter `canPost` / `postBlockingReason`, `post()` 422, and soft `postWhenReady` (payment ledger untouched). Resolve and post.
4. **Ack bypass:** Attempt acknowledge on verified / intentional-zero / customer-supplied / unresolved-sell / cross-RO lines. Expect reject without mutation.
5. **Zero sell:** Create part with unit price `0` without `intentional_zero_sell`. Expect `selling_price_basis=unresolved`, not intentional zero. Explicit intentional flag must remain legitimate.
6. **Portal existing token:** Issue token on complete estimate, mutate line unresolved, reopen portal HTML. Expect blocked banner, no authorize form, suppressed quote totals, `estimatePdfAvailable=false`, no acquisition-cost text. PDF routes refuse with customer-safe message. Fix line and confirm restore. Do not revoke legitimate historical issued documents.
7. **Deferred unresolved:** Deferred unresolved part must not block approved finalization/posting.
8. **Historical:** Single-labor template vs different-description historical group — reference only, no prepare. Multi-labor 1.00+0.50 median 3.25 → 2.17/1.08.
9. **Independent expected values:** Re-calculate the twelve cases in `CannedJobsI0IntegrityTest` without reading projection internals as oracle.

## Verification commands

```bash
cd /Users/edwardsoares/Herd/ark-core-i0-integrity
git checkout feature/canned-jobs-i0-integrity
git pull
git rev-parse HEAD   # must match PR #381 head

php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"

ARK_TEST_MYSQL=1 \
ARK_TEST_MYSQL_HOST=127.0.0.1 \
ARK_TEST_MYSQL_PORT=3306 \
ARK_TEST_MYSQL_USERNAME=ark_test_i0 \
ARK_TEST_MYSQL_PASSWORD='<local disposable>' \
ARK_TEST_MYSQL_DATABASE_PREFIX=ark_test_i0 \
composer test:mysql -- --filter=CannedJobsI0MysqlIntegrityTest
```

Optional scripted E2E (fictional sqlite `database/i0_browser.sqlite`):

```bash
php scripts/i0-browser-e2e-closeout.php
```

## Out of scope for Junie

Merge, deploy, SaaS pin, Canned Jobs library UX, inventory, Oil/Testing merge, Business Planner.

## Report format

Separate findings file: reproduced / not reproduced, bypass succeeded / blocked, residual risks. Do not paste Cursor ledger as your QA.
