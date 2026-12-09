# Alt-A regression closure — 2026-12-08

Gate remains **BLOCKED** (not READY FOR RELEASE). No production migrate / reconcile / deploy / merge.

## Candidate tips (pre-closure SHAs from assignment)

| Stage | PR | SHA |
| --- | --- | --- |
| 1 | #355 | `7f00359a1e40f32b730a01d737a4e5fd9b94520f` |
| 2 | #356 | `eb32cdcc8145d6ecd2f5799a7bb0cd99aaeb252b` |
| 3 | #357 | `fe8b4a5629c492f1e9da46d8c4f67b27f7429e6e` |

Stage 3 tip after this closure commit is recorded in [README.md](./README.md).

## Root causes and corrections

### 1. Ann Cox historical call on RO #1563

- **Cause:** `ConversationCanonical::resolve()` trusted a stale in-memory `canonical_conversation_id = null` after adoption/redirect had already written the DB redirect. Timeline storage ids stayed on the pre-redirect endpoint and missed identity-stamped calls on the hub.
- **Fix:** Re-read stored redirect when the Eloquent instance still shows null (`ConversationCanonical::queryCanonicalId`).
- **Owner:** `ConversationCanonical` (authority resolution).

### 2. Long-thread older-history pagination (51 vs 100)

- **Cause:** `ConversationRelationshipTimelineResolver::resolveBefore` / `resolveForCustomerBefore` fetched `forConversation($limit)` then filtered `occurred_at < $before` in PHP. With a cursor inside the newest page, only ~THREAD_PAGE+1 older rows remained.
- **Fix:** `ConversationTimeline::forConversationBefore()` applies `occurred_at < $before` in SQL; resolver uses it.
- **Owner:** `ConversationTimeline` + relationship timeline resolver.

### 3. Conti unified discussion / channel badges

- **Cause:** Stage 2 correctly retires presentation `ListDedupe` under canonical authority, but SMS/Email badges were never re-attached on the authority list row. Conti HTML correctly showed one hub row with `data-comms-row-channel`, missing multi-channel badges.
- **Fix:** `CommunicationsWorkspaceProjection::attachCanonicalChannelBadges()` batches authority + redirected endpoint surfaces and sets `channel_badges` when more than one message surface exists (not presentation collapse of sibling list keys).
- **Tests:** Conti ListDedupe expectations updated with documented retirement of presentation collapse; acceptance asserts hub key + `data-comms-row-channel-badge`.

### 4. Feature-code Inbox threading

- **Cause:** Stage 2 removes completed call Inbox list kinds. Tests still expected `call:{id}` rows and phone-endpoint list keys after customer overlap.
- **Fix:** Tests assert no call kinds, feature-code dials never listed, and overlap rows use the canonical authority key. Product behavior unchanged from Stage 2 contract.

### 5. Progressive `list_append` cursor (count 0)

- **Cause:** Fixture inserted messages without advancing `conversations.last_communication_at`. First page emitted message-fallback `sort_at` while append keyset used the SQL activity clock → empty page.
- **Fix:** `progressiveConversation()` touches `ConversationCommunicationActivity` after insert (same clock as `ConversationRecorder`). Not a product pagination bug when the clock is stamped.

## Local integrated suites (Stage 3 working tree)

```
php artisan test --compact \
  tests/Feature/Communications/CanonicalTimelineOwnershipAcceptanceTest.php \
  tests/Feature/Communications/CanonicalChannelExtensibilityContractTest.php \
  tests/Feature/Communications/CommunicationsInboxPerformanceTest.php \
  tests/Feature/Communications/CanonicalMentionDeepLinksStage3Test.php \
  tests/Feature/Communications/CanonicalConversationAuthorityStage1Test.php \
  tests/Feature/Communications/UnifiedInboxStage2Test.php \
  tests/Feature/Communications/CanonicalAuthorityCorrectionsTest.php \
  tests/Feature/Communications/CommunicationsContextIntegrityTest.php \
  tests/Feature/Communications/CommunicationsWorkspaceThreadPagingTest.php \
  tests/Feature/Communications/CommunicationsProgressiveLoadingTest.php \
  tests/Feature/Communications/CommunicationsInboxFeatureCodeTest.php \
  tests/Feature/Communications/UnifiedCustomerConversationProjectionTest.php \
  tests/Feature/Communications/UnifiedCustomerDiscussionAcceptanceTest.php
```

Result: **81 passed** — `suites-regression-closure.log`  
Perf gate: **6 passed** — `perf/regression-closure-perf.log` (≤160 query budget retained)

## Stacked PR integrity

| Stage | Base | Required checks (tip before closure) | Notes |
| --- | --- | --- | --- |
| 1 #355 | main | boundary/gitleaks/lint/security/targeted pass; **focused FAIL (86)** | Focused delta vs main pulls Stage-1-touched surfaces plus many unrelated station/shop/fabric failures. Ann Cox / feature-code / list_append appear here because Stage 1 alone does not carry Stage 2 list semantics or this closure. |
| 2 #356 | Stage 1 | boundary/gitleaks/lint/security/targeted pass; **focused FAIL (20)** | Conti badge/ListDedupe, Ann Cox, queue/shell, and related regressions remain without Stage 3 closure. |
| 3 #357 | Stage 2 | All required checks **pass** on `fe8b4a56` | Closure commit must re-validate focused/targeted after push. |

**Recommendation:** Treat the three stages as an **atomic integration release** for owner acceptance. Intermediate stages cannot independently satisfy the full behavioral contract against their stated bases without either (a) carrying later-stage Inbox semantics backward or (b) weakening focused selection. Do not weaken Stage 1/2 tests to force green; restack closure onto an integration tip (or merge Stage 1←2←3 locally for the acceptance candidate) and require the complete Stage 3 tip green vs main for the relevant suite (local evidence above).

## Preview

https://lnpa031.ark-a03-1.test/app/communications/inbox

## Not authorized

Production migrate, reconcile, deploy, merge.