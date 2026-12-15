# I0 automated test evidence

**Branch:** `feature/canned-jobs-i0-integrity`  
**Base:** `origin/main` @ `23229430e53741b40bc9bcbf951b093071aa5ec9`  
**Environment:** isolated worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity` (sqlite `:memory:` via Pest)

## Command

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest"
```

## Result

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 44 |
| Assertions | 141 |
| Duration | 50.036 s (wall ~51.3 s) |
| Failures | 0 |
| Errors | 0 |
| Skips | 0 |

Captured after fitment gate fix (informational `Unknown` non-blocking; only `required_unresolved` blocks) and historical prepare `labor_hours_overridden` so shop quarter-hour rounding cannot rewrite allocated hundredths.


**Implementation PR:** [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381)
**Head SHA:** `f344c854a3fc23e6bf1a82200cfc18d85b39b666`
