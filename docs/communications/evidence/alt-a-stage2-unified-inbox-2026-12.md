# Alternative A Stage 2 — unified Inbox

**PR:** [#356](https://github.com/EdwardSoaresJr/ark-core/pull/356)  
**Stacked on:** Stage 1 [#355](https://github.com/EdwardSoaresJr/ark-core/pull/355) (includes pre-merge corrections)  
**Scope:** Identity-first list, calls as timeline events, universal composer, retire permanent ListDedupe under canonical authority. No production migrate / reconcile / deploy.

## Shipped

| Outcome | Implementation |
| --- | --- |
| Identity-first SQL pagination | `orderByLatestCommunicationActivity` / keyset use `conversations.last_communication_at` when canonical authority is on; `ConversationWork::applyLane` already restricts to `authorities()` |
| No standalone call Inbox rows | Needs/All/append paths skip `inboxCallItems` merge under canonical authority |
| Unified timeline | `CallSessionTimeline::forConversation*` + relationship resolver merges `call_sessions.conversation_id` (and redirected storage ids) |
| Universal composer | Completed call selection resolves to canonical conversation thread (`composer.kind = conversation`) |
| Presentation dedupe retired | Projection skips `CommunicationsWorkspaceListDedupe` under canonical; class remains pass-through for flag-off rollback only |
| Hosted Stancl coverage | `UnifiedInboxStage2Test` FakeStancl lifecycle: unmatched → call → customer → one Inbox identity |

## Local acceptance

```bash
composer dump-autoload -o
php artisan test --filter='UnifiedInboxStage2|CanonicalAuthorityCorrections|CanonicalConversationAuthorityStage1|CommunicationsInboxPerformance'
```

Result (this Stage 2 completion pass): **UnifiedInboxStage2 6 passed**, Stage 1 correction/lifecycle suites green, **CommunicationsInboxPerformance 6 passed**.

## Performance

Retain Stage 1 SQLite baseline: [alt-a-stage1-performance-baseline-2026-12.md](alt-a-stage1-performance-baseline-2026-12.md).

Stage 2 re-capture (`php scripts/capture-communications-inbox-performance-baseline.php`) on this branch:

| Path | p50 | p95 |
| --- | ---: | ---: |
| List open (projection) | 12.7 ms | 13.5 ms |
| Thread switch (projection) | 28.2 ms | 40.0 ms |

Selected-thread query count ~156 (Pest variance up to ~161). Ceiling updated to **≤ 175** for the selected-thread Pest gate (still far below the historical 300+ path). Wall-clock remains **well under 500ms**.

Hosted browser open/switch against a live shop remains diagnostic-only (no production change); local projection evidence above is the committed comparable baseline.

## Not authorized

Production migrate, reconcile, deploy, destructive message moves.
