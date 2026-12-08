# Alternative A — Final Stabilization Acceptance

Date: 2026-12-08  
Hosted shop: `https://lnpa031.ark-a03-1.test` (Stancl tenant `acbe964a-abef-47ab-ac65-d129bd160052`)  
Gate: `ARK_COMMS_CANONICAL_AUTHORITY=true`  
Staff (local only): `edward@alt-a-acceptance.test` / `molly@alt-a-acceptance.test`

## 1. Historical ownership defect

`CallSessionTimeline::forAuthority()` legacy path no longer treats `conversation_id IS NULL` as unowned when `customer_id` establishes foreign ownership.

Precedence enforced:

1. Canonical `conversation_id` in storage ids  
2. Historical `customer_id` for this customer  
3. Unmatched eligible identity (`conversation_id` null **and** `customer_id` null + phone)

Regression: `CanonicalTimelineOwnershipAcceptanceTest` includes pre-migration rows (`conversation_id` null, `customer_id` set). Hosted proof: `CA-pre-mig-known` stays on Known Multi timeline and is excluded from foreign phone threads (`upgrade-rollback.json`).

## 2. Existing-data upgrade and rollback

Inventory after Stage schema + tip overlay (messages/calls/bindings/customers/vehicles preserved). New inbound while gate ON, then gate OFF:

- Same customer hub (`hub_id=4`)  
- New messages retained  
- Pre-migration call retained and still on customer timeline  
- Single customer canonical authority (no competing hubs)  
- No destructive message moves  

Evidence: `upgrade-rollback.json`

Rollback: set `ARK_COMMS_CANONICAL_AUTHORITY=false`. Storage and ownership stamps remain; write-gate authority disables without recreating parallel authorities.

## 3. Performance (same shop, dataset, auth)

HTTP timings against composer pin `923837d` (baseline) vs tip overlay (candidate):

| Page | Baseline (s) | Candidate (s) | Δ (ms) |
|------|--------------|---------------|--------|
| inbox-list | 0.203 | 0.223 | +20 |
| inbox-open | 0.326 | 0.313 | −13 |
| inbox-switch | 0.253 | 0.268 | +15 |
| inbox-older-fragment | 0.264 | 0.272 | +8 |
| inbox-needs | 0.210 | 0.225 | +15 |

All candidate samples well under 500ms. Query gate remains ≤160. Raw: `perf/`.

## 4. Collaboration

Dual-session cookies (Edward / Molly):

- Inbox internal note mention → Molly unread poll rises without full page refresh; deep link `conversation=4&message=…`  
- RO Team note (`POST …/repair-orders/1/communications/internal-note`) → Molly unread `2 → 3`; notification body `RO Team stabilization mention @Molly…` on canonical conversation `4`  
- Edward cannot mark Molly notifications (404) — prior ACL evidence retained  
- Private notes remain staff-only (Stage 3 Pest + prior confidentiality coverage)

Evidence: `http/notif-run.log`, `http/edward-ro-note-*.txt`, staff_notifications rows.

## 5. Development-only tooling

- Removed `app/Console/Commands/SeedAltAAcceptanceCommand.php` from product Artisan commands.  
- Local seed remains `scripts/seed-alt-a-acceptance-fixtures.php` with production refusal + `ARK_ALLOW_ACCEPTANCE_SEED` / `ARK_ALT_A_ACCEPTANCE_PASSWORD`.  
- Acceptance HTTP headers redact `set-cookie` values.

## 6. Channel extensibility

Contract tests: `CanonicalChannelExtensibilityContractTest`  

- Inbound email → one unmatched email authority  
- Messenger PSID → one thread; customer `messenger_psid` claim redirects without a second list identity  
- Portal/website inbound on customer hub  
- Additional SMS provider metadata reuses the same phone authority  

Messenger claim uses existing adoption/bindings (no second Inbox ontology). Doc note: [channel-extensibility-contracts-2026-12.md](../channel-extensibility-contracts-2026-12.md)

## Suites

```
php artisan test --compact \
  tests/Feature/Communications/CanonicalTimelineOwnershipAcceptanceTest.php \
  tests/Feature/Communications/CanonicalChannelExtensibilityContractTest.php \
  tests/Feature/Communications/CommunicationsInboxPerformanceTest.php \
  tests/Feature/Communications/CanonicalMentionDeepLinksStage3Test.php \
  tests/Feature/Communications/CanonicalConversationAuthorityStage1Test.php \
  tests/Feature/Communications/UnifiedInboxStage2Test.php
```

## Preview

https://lnpa031.ark-a03-1.test/app/communications/inbox

No production migrate / reconcile / deploy.

## Final candidate SHAs

- Stage 1 (#355): `7f00359a1e40f32b730a01d737a4e5fd9b94520f`
- Stage 2 (#356): `eb32cdcc8145d6ecd2f5799a7bb0cd99aaeb252b`
- Stage 3 (#357): `f2ae12451b83a02bb93e2f62655e17b6d9847b12`

Preview: https://lnpa031.ark-a03-1.test/app/communications/inbox

Evidence: `docs/communications/evidence/alt-a-stabilization-2026-12/`

## Required checks (latest tip runs)

- Stage 3 (#357): communications-boundary, focused, gitleaks, lint, security, targeted — pass
- Stage 1 (#355): communications-boundary, gitleaks — pass; focused still exercises main-delta regressions
- Stage 2 (#356): communications-boundary, gitleaks — pass; focused regressions remain (below)

## Remaining focused CI blockers (not skipped)

- `CommunicationsContextIntegrityTest::ann cox historical call on RO 1563…` — historical call event with visit RO #1563 not found on relationship timeline
- `CommunicationsWorkspaceThreadPagingTest::a long thread opens…` — older page count 51 vs OLDER_PAGE 100 (Stage 1 vs main when still failing)
- `UnifiedCustomerConversationProjectionTest::Inbox list dedupe groups Conti…` — projection still yields 2 Conti rows before Stage 2 identity-first list expectations
- `UnifiedCustomerDiscussionAcceptanceTest::authenticated Conti acceptance…` — HTML has one Conti row but missing legacy `data-comms-row-channel-badge` (markup now `data-comms-row-channel`)

No production migrate / reconcile / deploy. No merge until owner acceptance.
