# I0 automated test evidence

**Branch:** `feature/canned-jobs-i0-integrity`  
**Base:** `origin/main` @ `23229430e53741b40bc9bcbf951b093071aa5ec9`  
**Environment:** isolated worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Architecture review HEAD:** `e06a0167cbe932c62cad9ccfe31273ec574fc79c`  
**Remediation ledger:** [I0_REMEDIATION_LEDGER.md](./I0_REMEDIATION_LEDGER.md)

## Command (sqlite)

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"
```

## Result (sqlite `:memory:` via phpunit.xml) — post F8 GP presentation correction

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 63 |
| Assertions | 269 |
| Duration | 56.699 s |
| Failures | 0 |
| Errors | 0 |
| Skips | 0 |

Includes F8: Gross profit Incomplete + Known-cost contribution (partial) rendered-label assertions for mixed known/unknown parts and labor.

## MySQL disposable

```bash
ARK_TEST_MYSQL=1 \
ARK_TEST_MYSQL_HOST=127.0.0.1 \
ARK_TEST_MYSQL_PORT=3306 \
ARK_TEST_MYSQL_USERNAME=ark_test_i0 \
ARK_TEST_MYSQL_PASSWORD='<local disposable>' \
ARK_TEST_MYSQL_DATABASE_PREFIX=ark_test_i0 \
composer test:mysql -- --filter=CannedJobsI0MysqlIntegrityTest
```

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 1 |
| Assertions | 7 |
| Duration | 9.689 s |
| Engine | MySQL 8.4.8 |

Narrow helper only — not full-suite MySQL acceptance.

## Broader related filter (not a merge gate)

```bash
php artisan test --filter="RepairOrderPosting|GenerateInvoice|PortalEstimateAuthorization|AcknowledgeUnknown|HistoricalWorkRecall|WorkTemplate|OilService|TestingPackage|PartsMatrix|BillableWork"
```

86 passed / 3 failed — failures pre-listed in `.github/regression-known-failures.txt` (portal remaining-balance deposit; Oil sticker print Process exception; PartsMatrixTune). Same failures on clean `49954440`. Not claimed green.

## Prior results (preserved)

| Stage | Tests | Assertions | Notes |
| --- | --- | --- | --- |
| Pre-remediation | 44 | 141 | fitment + prepare |
| First remediation (`49954440`) | 56 | 186 | shared posting, ack, portal, historical, parts GP |
| Re-review candidate | 62 | 250 | labor GP, zero-sell, portal PDF, expected values |
| F8 presentation correction | 63 | 269 | Gross profit Incomplete + partial contribution labels |

## Focused-test reconciliation (Cursor 63 vs Junie 62)

| Source | Selection | Count |
| --- | --- | --- |
| Cursor | Five-suite filter (Integrity + AllocateHistorical + HistoricalRecall + WorkTemplates + EstimateInstrument) | **63** / 269 |
| File breakdown | Integrity 21 + Allocate 8 + Historical 18 + WorkTemplates 15 + Instrument 1 | 63 |
| Junie report | Claimed `CannedJobsI0IntegrityTest.php` → 62 | Not authoritative — current file has 21 tests; titles differ |

Independent QA D/B results: [junie-independent-qa/adversarial_results.json](./junie-independent-qa/adversarial_results.json).

## Evidence type distinction

| Kind | Role |
| --- | --- |
| Pest / MySQL helper | Automated regression only |
| Scripted closeout JSON | State-transition companion |
| Interactive browser | Visual/advisor UX |
| Junie Independent QA | **PASS** — report + adversarial ledger under `junie-independent-qa/` |
