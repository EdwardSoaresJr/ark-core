# I0 CI — disposable MySQL test selection

**Issue:** Focused SQLite CI (`Tests` / focused job) selected `tests/Integration/MySql/CannedJobsI0MysqlIntegrityTest.php` because the file was added on the branch. Without `ARK_TEST_MYSQL=1` the disposable guard correctly threw, producing **one new failure** outside the 58 documented baseline failures.

**Correction (`7ed3d4b4`, on main via #381):** Align with sibling `tests/Integration/MySql/*` tests — skip unless `ARK_TEST_MYSQL=1`. Guard in `DisposableMySqlIntegration` unchanged.

| Runner | Config | MySQL I0 test |
| --- | --- | --- |
| Focused / full Pest (SQLite `phpunit.xml`) | no `ARK_TEST_MYSQL` | **skipped** |
| `composer test:mysql` + `phpunit.mysql.xml` | `ARK_TEST_MYSQL=1` + disposable credentials | **executed** |

**Not done:** adding to `.github/regression-known-failures.txt`; removing the test; weakening the DB guard; changing application source.

## Final CI results (merge gate)

GitHub Actions run [`49654172997`](https://github.com/EdwardSoaresJr/ark-core/actions/runs/49654172997) (post-fix HEAD `7ed3d4b4`):

| Job | Result |
| --- | --- |
| focused | **pass** — 2,575 passed · 119 skipped · **58** failed (baseline only) · 18,603 assertions |
| lint / security / targeted / communications-boundary / gitleaks | **pass** |
| regression `pest` | skipped (no `full-regression` label) |

Focused log: MySQL I0 test warned/skipped with `Disposable MySQL integration requires ARK_TEST_MYSQL=1`.

**Baseline note:** The 58 failures remain documented in `.github/regression-known-failures.txt` and are out of scope for I0.
