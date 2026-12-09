# Inbox performance recovery — post-canonical-init

**Date:** 2026-12-09  
**Base Core (live):** `215bd9947bc7ee56d3ce685346662a67507d84bc`  
**Base Stancl (live):** `5412aa35617579b843cc0e98ba53a0b15ab6a90e`  
**Dataset:** post-init LugsNPlugs dump `lnp-post-init-20261209T164137Z.sql.gz` → isolated MySQL `ark_lnp_inbox_perf_*`  
**Counts:** 1339 conversations (263 redirects), 2505 messages, 2200 calls, 1334 active bindings  

No production mutation. No production deployment in this step.

## Root cause

Warm Inbox projection on production spent **~4.3s p50** (read-only profile `total_ms=4717.9`, `sql_ms=4298`).

Three queries each ~1.3–1.4s dominated wall clock:

1. `ConversationWork::counts()` / needs lane with `excludeIdentityOnlyCustomerHubs`
2. `ownerCounts()` unassigned/mine re-scan of the same discoverability predicate
3. Inbox list `SELECT` with the same predicate

Inside `excludeIdentityOnlyCustomerHubs`, the **correlated** fallback:

```sql
EXISTS (
  SELECT 1 FROM call_sessions
  JOIN customers ON customers.id = conversations.customer_id
  WHERE call_sessions.customer_id IS NULL
    AND (normalized_from = customers.phone OR normalized_to = customers.phone)
)
```

scanned call legs per authority row. On ~2.2k call sessions that alone was ~1.6s per lane scan and only admitted **13** additional hubs. Bucket label `call_sessions ≈ 4220ms` on the production profile.

Not a second grouping system, not missing indexes on redirects/bindings, and not message relocation. Canonical init is preserved.

## Correction (bounded query only)

1. **Phone-match arm** — materialize matching customer ids via indexed `customers ⋈ call_sessions` union + `pluck`, then `whereIn` integer list (same membership, sargable lane WHERE).
2. **`counts()`** — one discoverable-authority scan with conditional `SUM(CASE…)` for needs/waiting/resolved (archive/spam stay cheap status counts).
3. **`ownerCounts()`** — one lane scan with conditional mine/unassigned aggregates instead of two full re-filters.

No ListDedupe revival. No UI/architecture change. No paid infrastructure.

## Before / after (projection wall clock)

### Production (read-only, live pin) — before

| Path | p50 |
| --- | ---: |
| Inbox list warm | **4343 ms** |

Raw: `inbox-perf-recovery/before-prod-readonly.txt`

### Isolated post-init restore (same dataset, local MySQL) — before tip `215bd994`

| Path | warm p50 | warm p95 |
| --- | ---: | ---: |
| List all | 527.4 ms | 534.6 ms |
| Needs | 512.0 ms | 515.3 ms |
| Open Garrett | 577.1 ms | 582.3 ms |
| Open Posson | 588.4 ms | 589.9 ms |
| Switch Bradt | 566.8 ms | 572.8 ms |
| Channel SMS | 528.7 ms | 535.9 ms |

### Isolated post-init restore — after correction

| Path | warm p50 | warm p95 | queries (list) |
| --- | ---: | ---: | ---: |
| List all | **96.1 ms** | 97.3 ms | 43 |
| Needs | **79.0 ms** | 81.7 ms | 86 |
| Open Garrett | **136.0 ms** | 137.9 ms | ~190 |
| Open Posson | **141.3 ms** | 142.0 ms | — |
| Switch Bradt | **124.9 ms** | 125.8 ms | — |
| Channel SMS | **95.8 ms** | 95.9 ms | — |

List SQL time ~50 ms (top query ~12 ms activity join). All measured paths **under 500 ms** on the production-equivalent dataset.

Raw: `inbox-perf-recovery/after-local-restore.txt`, `after-query-breakdown.txt`

## Canonical preservation

| Check | Result |
| --- | --- |
| Posson / Bradt / Garrett on first page | **once each** (hubs 938 / 954 / 1049) |
| Phone siblings 860 / 935 / 1048 | hidden |
| Garrett | open / shop; present in Needs |
| Thread events | Posson 50, Bradt 18, Garrett 22 |
| Redirects / bindings | 263 / 1334 unchanged by profiling |
| Lane counts vs per-lane applyLane | needs 247, waiting 24, resolved 548, all 819 — **equal** |

Raw: `inbox-perf-recovery/canonical-verify.txt`

## Tests

`php artisan test --filter='InboxActivitySemantics|CommunicationsInboxPerformance|UnifiedInboxStage2'` → **29 passed**

## Deploy posture

Correction is implemented on branch `fix/inbox-perf-canonical-init` against live Core tip. **Not deployed.** Production recovery requires an authorized Core→Stancl pin deploy after review. Canonical initialization rows stay as-is (additive; this change is read-path only).
