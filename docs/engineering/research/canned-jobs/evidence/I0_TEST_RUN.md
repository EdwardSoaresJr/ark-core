# I0 automated test evidence

**Branch:** `feature/canned-jobs-i0-integrity`  
**Base:** `origin/main` @ `23229430e53741b40bc9bcbf951b093071aa5ec9`  
**Environment:** isolated worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Starting reviewed HEAD:** `49954440338770f6eb4138bd0ae1269898b43cd8`  
**Remediation ledger:** [I0_REMEDIATION_LEDGER.md](./I0_REMEDIATION_LEDGER.md)

## Command (final candidate — sqlite)

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"
```

## Result (sqlite `:memory:` via phpunit.xml)

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 62 |
| Assertions | 250 |
| Duration | 56.337 s |
| Failures | 0 |
| Errors | 0 |
| Skips | 0 |

Includes re-review coverage: labor cost incompleteness, intentional zero-sell, portal blocked quote/PDF, posting exact blocking reason, and independent expected-value matrix.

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
| Duration | 9.226 s |
| Engine | MySQL 8.4.8 |

## Broader related filter (not a merge gate)

```bash
php artisan test --filter="RepairOrderPosting|GenerateInvoice|PortalEstimateAuthorization|AcknowledgeUnknown|HistoricalWorkRecall|WorkTemplate|OilService|TestingPackage|PartsMatrix|BillableWork"
```

86 passed / 3 failed — failures pre-listed in `.github/regression-known-failures.txt` (portal remaining-balance deposit; Oil sticker print Process exception; PartsMatrixTune). Same failures on clean `49954440`.

## Prior results (preserved)

| Stage | Tests | Assertions | Notes |
| --- | --- | --- | --- |
| Pre-remediation | 44 | 141 | fitment + prepare |
| First remediation (`49954440`) | 56 | 186 | shared posting, ack, portal, historical, parts GP |
| Final re-review candidate | 62 | 250 | labor GP, zero-sell, portal PDF, expected values |
