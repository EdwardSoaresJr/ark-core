# Alternative A — Final Integration Acceptance (local hosted)

Date: 2026-12-08  
Hosted shop: `https://lnpa031.ark-a03-1.test` (Stancl tenant `acbe964a-abef-47ab-ac65-d129bd160052`)  
Gate: `ARK_COMMS_CANONICAL_AUTHORITY=true`  
Staff: `edward@alt-a-acceptance.test` / `molly@alt-a-acceptance.test` (local acceptance password via seed script; not committed)

## Candidate tips (stacked)

Recorded after this acceptance commit lands on Stage 3; Stage 1/2 SHAs update when ownership fixes are pushed there.

| Stage | PR | Branch tip (pre-acceptance reference) |
|-------|-----|----------------------------------------|
| 1 | #355 | `d7ad0a6a78e4efe5303d2a32f30d5ee35c696112` |
| 2 | #356 | `680a6811dda7d619073d4723d8c7acec4d31fd99` |
| 3 | #357 | `b1ecec6c41a30750f6ba1b3e1c70450a3a20757c` |

Local preview URL for owner acceptance:

`https://lnpa031.ark-a03-1.test/app/communications/inbox`

## 1. Historical ownership

Code: `CallSessionTimeline::forAuthority`, `ConversationRelationshipTimelineResolver`, `ConversationTimeline`, `UnifiedOperationalTimeline`.

Pest: `CanonicalTimelineOwnershipAcceptanceTest` (+ Stage 1/2 suites) — **passed**.

Hosted thread bodies (not list chrome):

- Reassign Alpha (`conversation=8`): contains `History stays with Alpha`; does **not** contain Beta body.
- Reassign Beta (`conversation=9`): contains `New history for Beta only`; does **not** contain Alpha body.

Legacy phone fallback only attaches unowned eligible call evidence; foreign `conversation_id` ownership wins.

Stage 1 reassignment/bindings remain transactional (existing Stage 1 tests green).

## 2. Performance

Selected-thread query budget restored to **≤160** (`CommunicationsInboxPerformanceTest`).

Hosted Stancl browser-equivalent HTTP timings (Edward session, identical shop data):

| Page | time_total (s) |
|------|----------------|
| inbox-list | 0.150 |
| inbox-open-hub | 0.149 |
| inbox-switch-adopted | 0.155 |
| inbox-switch-warranty | 0.148 |
| inbox-needs | 0.218 |
| inbox-waiting | 0.204 |
| inbox-resolved | 0.203 |
| inbox-all | 0.214 |

All well under 500ms. Raw: `http/inbox-timings.txt`, `http/run.log`.

## 3. Actual notification delivery

Dual isolated cookie jars (`scripts/alt-a-dual-session-notification-acceptance.sh`):

1. Edward posts Inbox internal note with `mentioned_user_ids[]=Molly` via normal `internal-note` route.
2. Molly’s unread-count JSON (same endpoint as the 25s Inbox poll) rises **without** a full page refresh (`0 → 2` on first successful run after tinker seed note).
3. Molly opens Notifications; read action deep-links to  
   `/app/communications/inbox?filter=all&conversation=4&message=15`.
4. Thread shows the staff-only note; customer SMS bodies do not include internal notes.
5. Edward marking Molly’s notification → **404** (ACL).
6. Second mention creates a distinct notification (idempotent dedupe key per message+user).

Browser (Molly session): `screenshots/alt-a-molly-notifications.png` shows persistent mention list; Inbox shows `Notifications (2)`.

RO Team mention path: covered by Stage 3 Pest (`CanonicalMentionDeepLinksStage3Test` / collaboration B2). Hosted RO seed skipped (tenant RO create requires full commercial stamp fields); Inbox composer path proven on Stancl.

## 4. Integrated browser scenarios

Seed: `ARK_ALLOW_ACCEPTANCE_SEED=true php scripts/seed-alt-a-acceptance-fixtures.php (local/non-prod only)`

Observed on hosted Inbox list + threads:

- Known Multi (multi-channel customer) — composer SMS / Email / Internal note
- Adopted Caller (unknown → customer)
- warranty@supplier-alt-a.test (no customer)
- Reassign Alpha / Beta (reassigned contact histories)
- Needs/Waiting/Resolved/All filters (HTTP 200 + timings)
- Live interrupt toasts for inbound SMS while browsing
- Staff mentions + Notifications indicator
- Sanitized historical portal fixtures remain listed alongside Alt-A seeds

Screenshot: `screenshots/alt-a-known-multi-composer.png`

## Rollback

Set `ARK_COMMS_CANONICAL_AUTHORITY=false`. Redirect reads stay available; write-gate authority disables. Communications received after enable remain in storage (no destructive moves). Config comment in `config/ark-communications.php`.

## Suites run

```
php artisan test --compact \
  tests/Feature/Communications/CanonicalTimelineOwnershipAcceptanceTest.php \
  tests/Feature/Communications/CommunicationsInboxPerformanceTest.php \
  tests/Feature/Communications/CanonicalMentionDeepLinksStage3Test.php \
  tests/Feature/Communications/CanonicalConversationAuthorityStage1Test.php \
  tests/Feature/Communications/UnifiedInboxStage2Test.php
```

Result: **23 passed**.

No production migrate / reconcile / deploy.
