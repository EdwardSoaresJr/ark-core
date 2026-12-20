# Communications remediation performance comparison

Local in-process HTTP measurement on a copy of the acceptance-audit SQLite fixture. This is not production proof and not a hosted remeasure.

The earlier remediation table recorded warm email times of 389.7 ms and 382.0 ms after request-scoped mail readiness reuse. That memoization was later removed because it made Phase A email readiness stale. After removal, the same fixture returned to 1647.7 ms and 1757.9 ms. Query time stayed about 10 ms. The cost was repeated `Schema::hasColumn('shop_settings', …)` during installation-mail readiness. Each check was about 190 ms on this SQLite file, and email readiness ran that check several times.

Mail and mailbox readiness now use `SchemaPresence`, which remembers a positive column answer for the active database. Host blocking rules are unchanged. The next process still inspects schema once.

| Path | Audit after runtime | Warm rerun after schema cache |
| --- | ---: | ---: |
| All list | 115.0 ms / 94 queries | 25.5 ms / 72 queries |
| SMS conversation 1 | 234.0 ms | 44.8 ms |
| Call conversation 4 | 41.9 ms | 37.0 ms |
| Vendor email conversation 5 | 1133.9 ms / 147 queries | 36.2 ms / 141 queries |
| Inbound email conversation 6 | 1564.4 ms / 168 queries | 38.6 ms / 156 queries |

Cold first open of vendor email conversation 5 after a schema flush was 408.6 ms on this fixture. Warm repeats stayed under 50 ms.

Owner requirement 15 remains sub-500 ms conversation loading. These local numbers are under that ceiling on this fixture only. Hosted p50 was not remeasured, and this workstream did not use production to remeasure it. Do not extrapolate production performance from this SQLite fixture.

`CommunicationsWorkspaceProjection` is 3829 lines. The measured email delay was repeated schema inspection, not the projection line count. The projection was not split solely to reduce file size.
