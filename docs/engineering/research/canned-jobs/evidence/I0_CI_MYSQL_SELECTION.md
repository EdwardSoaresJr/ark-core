# I0 CI — disposable MySQL test selection

**Issue:** Focused SQLite CI (`Tests` / focused job) selected `tests/Integration/MySql/CannedJobsI0MysqlIntegrityTest.php` because the file was added on the branch. Without `ARK_TEST_MYSQL=1` the disposable guard correctly threw, producing **one new failure** outside the 58 documented baseline failures.

**Correction:** Align with sibling `tests/Integration/MySql/*` tests — skip unless `ARK_TEST_MYSQL=1`. Guard in `DisposableMySqlIntegration` unchanged.

| Runner | Config | MySQL I0 test |
| --- | --- | --- |
| Focused / full Pest (SQLite `phpunit.xml`) | no `ARK_TEST_MYSQL` | **skipped** |
| `composer test:mysql` + `phpunit.mysql.xml` | `ARK_TEST_MYSQL=1` + disposable credentials | **executed** |

**Not done:** adding to `.github/regression-known-failures.txt`; removing the test; weakening the DB guard; changing application source.

**Baseline note:** The 58 other failures reported in the focused/regression comparison remain documented in `.github/regression-known-failures.txt` and are out of scope for this I0 CI fix.
