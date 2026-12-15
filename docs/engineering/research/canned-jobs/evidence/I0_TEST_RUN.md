# I0 automated test evidence

**Branch:** `feature/canned-jobs-i0-integrity`  
**Base:** `origin/main` @ `23229430e53741b40bc9bcbf951b093071aa5ec9`  
**Environment:** isolated worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity` (sqlite `:memory:` via Pest)  
**Starting reviewed HEAD:** `a4dcf20edc63724c78bb4755254e57f267f1fb49`  
**Remediation ledger:** [I0_REMEDIATION_LEDGER.md](./I0_REMEDIATION_LEDGER.md)

## Command (post-remediation)

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"
```

## Result

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 56 |
| Assertions | 186 |
| Duration | 52.148 s |
| Failures | 0 |
| Errors | 0 |
| Skips | 0 |

Includes ChatGPT remediation coverage: shared posting guard, acknowledgment eligibility, portal live re-check, historical description comparability, hundredth allocation, and aggregate GP honesty (unknown cost ≠ $0 COGS).

## Prior result (pre-remediation evidence, preserved)

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 44 |
| Assertions | 141 |
| Duration | 50.036 s |
| Head | through fitment gate + `labor_hours_overridden` prepare |

## Broader related filter (not a merge gate)

```bash
php artisan test --filter="RepairOrderPosting|GenerateInvoice|PortalEstimateAuthorization|AcknowledgeUnknown|HistoricalWorkRecall|WorkTemplate|OilService|TestingPackage|PartsMatrix|BillableWork"
```

86 passed / 3 failed — failures are pre-listed in `.github/regression-known-failures.txt` (including portal remaining-balance deposit, which also fails on clean `a4dcf20e`).
