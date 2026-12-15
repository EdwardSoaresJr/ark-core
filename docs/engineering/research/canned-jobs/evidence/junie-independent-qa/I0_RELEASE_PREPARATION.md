# I0 Final Release Preparation — PR #381

**Prepared:** 2026-12-15  
**Branch tip (final):** PR #381 HEAD (docs-only after accepted application SHA; this file introduced in `8d0f60e4`)  
**Accepted application SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`  
**Last application source change:** `4c2a269fc9809b8b57d44b9d469a9187127bc654` (F8 GP presentation)  
**Commits after accepted application SHA:** docs-only Junie QA evidence (`361e0fce`) — **zero** `app/` / `resources/` / `database/` diff  
**Canonical main:** `23229430e53741b40bc9bcbf951b093071aa5ec9` (unchanged merge-base; merge-tree clean)

## Evidence locations

| Artifact | Path |
| --- | --- |
| Junie Independent QA report | [I0_JUNIE_INDEPENDENT_QA_REPORT.md](./I0_JUNIE_INDEPENDENT_QA_REPORT.md) |
| Machine-readable D/B ledger | [adversarial_results.json](./adversarial_results.json) |
| Handoff checklist (pre-QA) | [../I0_JUNIE_QA_HANDOFF.md](../I0_JUNIE_QA_HANDOFF.md) |
| Remediation ledger | [../I0_REMEDIATION_LEDGER.md](../I0_REMEDIATION_LEDGER.md) |
| Automated test evidence | [../I0_TEST_RUN.md](../I0_TEST_RUN.md) |
| Browser evidence | [../I0_BROWSER_ACCEPTANCE.md](../I0_BROWSER_ACCEPTANCE.md) |

## Independent QA acceptance results

Reviewed SHA in Junie report and JSON: `49d21cddf47e468787d8fe537696caa5abae610d`

| Matrix | Coverage | Result |
| --- | --- | --- |
| D1–D17 | All 17 present in `adversarial_results.json` | **PASS** each |
| B1–B12 | All 12 present in `adversarial_results.json` | **PASS** each |
| A–G interactive checklist | Report section checked | **PASS** (all marked complete) |
| Junie classification | Report | **PASS** — approved for merge (owner still required) |

## Focused-test count reconciliation (Cursor 63 vs Junie 62)

| Source | Selection | Count |
| --- | --- | --- |
| **Cursor** | Filter `CannedJobsI0IntegrityTest\|AllocateHistoricalLaborHoursTest\|HistoricalWorkRecallTest\|WorkTemplatesTest\|RepairOrderEstimateInstrumentProjectionTest` | **63** tests / **269** assertions |
| Breakdown | CannedJobsI0IntegrityTest **21** + AllocateHistoricalLaborHours **8** + HistoricalWorkRecall **18** + WorkTemplates **15** + RepairOrderEstimateInstrumentProjection **1** | 63 |
| **Junie report** | Stated command: `pest tests/Feature/Operations/CannedJobsI0IntegrityTest.php` → claimed **62** passed | Does **not** match current file (21 tests); listed test titles also do not match current `test('…')` names in that file |

**Reconciliation:** Cursor’s **63** is the authoritative focused multi-suite count on this branch. Junie’s **62** Pest transcript is **not** used as a count source of truth. Independent QA pass/fail for defects and bypasses is taken from `adversarial_results.json` + the D/B/A–G matrices in the Junie report (all PASS at accepted application SHA). Cursor MySQL disposable helper remains **1/7** (narrow; not full-suite MySQL).

## Main compatibility

- `origin/main` = `23229430` = merge-base with this branch  
- No intervening main commits since branch point  
- `git merge-tree` against `origin/main`: clean (no conflicts)  
- Broader known failures (portal remaining-balance deposit; Oil sticker Process; PartsMatrixTune) remain listed in `.github/regression-known-failures.txt` — not introduced by I0; not new vs clean remediation base

## Application source freeze

```text
git diff --stat 49d21cdd..361e0fce -- app/ resources/ database/
# (empty)
```

## Release recommendation

**READY FOR OWNER MERGE APPROVAL** — Architecture PASS + Junie Independent QA PASS + docs evidence on branch tip.  

**Do not merge/deploy/SaaS-pin without explicit owner authorization.** Subsequent Canned Jobs phases not started.

**Release: PR OPEN. Final release approval pending.**
