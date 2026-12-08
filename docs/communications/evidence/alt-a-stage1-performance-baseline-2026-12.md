# Alternative A — Stage 1 Communications Inbox performance baseline

Captured **before** canonical-authority Stage 1 product changes on branch `feat/comms-alt-a-stage1-canonical-authority`.

## Provenance

| Field | Value |
| --- | --- |
| Git HEAD | `d54174d6be700e48223318b4ffc0cb088eefd997` |
| Captured | 2026-12-07 (local) |
| PHP | 8.4.28 (cli) |
| Database | `sqlite` in-memory (`APP_ENV=testing`, `phpunit.xml` parity) |
| Projection entrypoint | `CommunicationsWorkspaceProjection::inbox(..., filter: 'needs')` |
| Query helper | `tests/Support/QueryBudget.php` → `measureQueries()` (SQLite schema introspection stripped) |
| Automated capture | `php scripts/capture-communications-inbox-performance-baseline.php` |
| Pest suite | `php artisan test --filter=CommunicationsInboxPerformance` → **6 passed**, 29 assertions (~20s) |

## Measured query budgets (projection)

Fixtures mirror `tests/Feature/Communications/CommunicationsInboxPerformanceTest.php`.

| Scenario | Fixture | Measured queries | Attachment queries | Vehicle single-id reloads | Test ceiling (must not exceed) |
| --- | --- | ---: | ---: | ---: | ---: |
| **List load** | 20 conversations in “needs”, 3 messages each; no selection | **37** | 1 | 0 | &lt; 80 |
| **Selected thread** | Same list context + one thread with **40** timeline events | **153** | 10 | 0 | ≤ 160 (commented verified baseline ~146) |
| Poll signature only | `pollSignature('needs')` | **5** | — | — | (HTTP poll gates below) |

**Interpretation:** Selected-thread work is dominated by list + thread hydration; measured **153** queries sits inside the **160** regression ceiling with headroom, not at the owner-contract **500ms** wall-clock ceiling (see below).

## Wall-clock (single local batch, projection only)

One capture run: **21** iterations each for list-open and thread-switch (switch alternates between the 40-message thread and a lighter thread). Values are **microseconds** of `CommunicationsWorkspaceProjection::inbox()` CPU time on SQLite in-memory; not full HTTP render.

| Path | p50 | p95 | min | max |
| --- | ---: | ---: | ---: | ---: |
| List open (no selection) | 12.0 ms | 12.3 ms | 11.5 ms | 12.4 ms |
| Thread switch (selected `inbox`) | 26.7 ms | 39.0 ms | 24.0 ms | 39.3 ms |

Raw microseconds from capture JSON (same HEAD):

- List open p50 / p95: `11961.667` / `12336.375`
- Thread switch p50 / p95: `26710.917` / `39043.292`

These numbers are **environment-sensitive** (local Herd, single process). Stage 1+ PRs should re-run the script and compare trends; do not treat SQLite micro-benchmarks as production MySQL latency.

## Related Pest gates (unchanged path / HTTP)

`CommunicationsInboxPerformanceTest` also asserts (suite green at this SHA):

| Test | Assertion |
| --- | --- |
| Compound poll signature unchanged | Fragment JSON `unchanged: true`, **&lt; 25** queries |
| Background poll (list moved, thread stamp stable) | Thread omitted from fragment, **&lt; 100** queries |
| RO-linked list scaling | No growth in per-row `vehicles` single-id reloads when RO conversations increase |
| RO-linked selected thread | No growth in `vehicles` single-id reloads when message timeline lengthens |

Full HTTP inbox budgets (thin shell / realistic RO fixture) live in `tests/Feature/Operations/QueryBudgetTest.php` (≤ 210 / ≤ 235 queries at this era); not re-captured in the projection script above.

## Regression policy

The owner architectural contract requires **sub-500ms** conversation open/switch in production. **500ms is a ceiling, not permission to regress.** Stage 1 work must not increase projection query counts toward test ceilings without justification, and must not push open/switch latency materially upward from this documented baseline.

## Artifacts added for re-measurement

- `tests/Support/CommunicationsInboxPerformanceBaseline.php` — shared fixture + `captureCommunicationsInboxPerformanceBaseline()`
- `scripts/capture-communications-inbox-performance-baseline.php` — isolated test bootstrap, JSON snapshot to stdout

Re-capture after changes:

```bash
php scripts/capture-communications-inbox-performance-baseline.php
php artisan test --filter=CommunicationsInboxPerformance
```