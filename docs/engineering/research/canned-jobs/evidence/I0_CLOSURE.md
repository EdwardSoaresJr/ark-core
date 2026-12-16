# I0 Financial Integrity — Closure Report

**Status:** CLOSED ON MAIN  
**Merge commit:** `9001a41711faacf01245cc8a540c5bf667ece4ef`  
**Merged PR:** [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381)  
**Accepted application SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`  
**Last application source change:** `4c2a269fc9809b8b57d44b9d469a9187127bc654` (F8 partial GP presentation)  
**CI selection fix (tests/docs only):** `7ed3d4b4066983b9bb76593ac12ecdc58a34951c`  
**Architecture review:** PASS  
**Junie Independent QA:** PASS  

## Canonical main verification

| Check | Result |
| --- | --- |
| `origin/main` tip | `9001a41711faacf01245cc8a540c5bf667ece4ef` |
| `49d21cdd` ancestor of main | Yes |
| `4c2a269f` (F8) ancestor of main | Yes |
| `7ed3d4b4` (MySQL skip) ancestor of main | Yes |
| F8 labels present on main | `Gross profit: Incomplete` + `Known-cost contribution (partial)` |
| MySQL test skip present on main | `->skip(getenv('ARK_TEST_MYSQL') !== '1', …)` |

## What I0 delivered

1. Unknown acquisition cost ≠ zero COGS (`AcquisitionCostBasis`, null `part_cost_cents`)
2. Unresolved vs intentional-zero sell (`SellingPriceBasis`)
3. Fitment readiness + customer gates (`BillableWorkReadiness`)
4. Unknown-cost acknowledgment before customer estimate when sell is known
5. Shared posting authority (`RepairOrderPosting::blockingReason` for `post` / `postWhenReady` / `readyToPost` / FinancialPresenter)
6. Historical work-group recall + hundredths allocation + server re-resolve
7. Labor cost incompleteness (null technician rate ≠ 100% margin)
8. Incomplete gross profit presentation (F8)
9. Portal live readiness re-check + PDF gate; customer-safe copy
10. Disposable MySQL helper + SQLite-focused CI skip alignment

## MySQL test-runner correction (final CI)

**Problem:** Focused SQLite CI selected `tests/Integration/MySql/CannedJobsI0MysqlIntegrityTest.php` and failed the disposable DB guard (`ARK_TEST_MYSQL=1` required) — one **new** failure beyond the documented baseline.

**Fix (`7ed3d4b4`):** Skip unless `ARK_TEST_MYSQL=1`, matching sibling Integration/MySql tests. `DisposableMySqlIntegration` guard unchanged. Not added to known-failure baseline.

### Final focused CI (run `49654172997`)

| Metric | Value |
| --- | --- |
| Job | focused — **pass** |
| Passed | 2,575 |
| Skipped | 119 (includes I0 MySQL test) |
| Failed | **58** (documented baseline only) |
| Assertions | 18,603 |
| MySQL I0 test | Skipped: `Disposable MySQL integration requires ARK_TEST_MYSQL=1` |

Other required checks on that run: lint, security, targeted, communications-boundary, gitleaks — **pass**. Full-suite `pest` (regression.yml) — **skipped** (no `full-regression` label).

### Local verification (pre-merge)

| Suite | Result |
| --- | --- |
| I0 focused filter (sqlite) | 63 passed / 269 assertions |
| `composer test:mysql -- --filter=CannedJobsI0MysqlIntegrityTest` | 1 passed / 7 assertions |
| MySQL test without `ARK_TEST_MYSQL` | 1 skipped |

### Baseline failures (out of scope)

58 historical failures remain in `.github/regression-known-failures.txt`. Not attributed to I0; not fixed in this program.

## Production / SaaS Core pin

| Control | Status |
| --- | --- |
| Production deploy | **Not performed** |
| SaaS Core pin advance | **Not performed** |
| VizyPay staging | **Unchanged** |
| Hosted shop release | **Not run** |

Observed local Stancl `composer.lock` Core archive reference remains pre-I0 (`6aeb5644…`) — consistent with “pin not advanced.” Re-verify on `ark-saas-prod-1` only under a separate deploy authorization.

## Evidence index

| Artifact | Path |
| --- | --- |
| Remediation ledger | [I0_REMEDIATION_LEDGER.md](./I0_REMEDIATION_LEDGER.md) |
| Test run | [I0_TEST_RUN.md](./I0_TEST_RUN.md) |
| CI MySQL selection | [I0_CI_MYSQL_SELECTION.md](./I0_CI_MYSQL_SELECTION.md) |
| Browser | [I0_BROWSER_ACCEPTANCE.md](./I0_BROWSER_ACCEPTANCE.md) |
| Junie QA report | [junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md](./junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md) |
| Adversarial ledger | [junie-independent-qa/adversarial_results.json](./junie-independent-qa/adversarial_results.json) |
| Release prep | [junie-independent-qa/I0_RELEASE_PREPARATION.md](./junie-independent-qa/I0_RELEASE_PREPARATION.md) |
| Discovery hub (docs PR) | [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378) — still open; sequencing/ADRs live there |

## Explicitly deferred (not I0)

Canned Jobs library UX/nav/categories · save-as from RO · fixed/mixed package allocator · preferred vendors · sublet templates · inventory · Oil/Testing merge · Business Planner financial integration · production deploy · SaaS pin.

## Release state

**I0: MERGED TO MAIN.** Production cutover requires a separate **Deploy the approved release** authorization naming artifact + target.
