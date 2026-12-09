# Alternative A Stage 3 — mention notifications and canonical deep links

**Branch:** `feat/comms-alt-a-stage3-mentions-deeplinks`  
**Stacked on:** Stage 2 [#356](https://github.com/EdwardSoaresJr/ark-core/pull/356) → Stage 1 [#355](https://github.com/EdwardSoaresJr/ark-core/pull/355)  
**Scope:** Mentions/notifications harden to canonical Conversation authority; durable Inbox deep links. Channel product contracts deferred. No production migrate / reconcile / deploy.

## Shipped

| Outcome | Implementation |
| --- | --- |
| Mention notifications on canonical hub | `ConversationMentionService` resolves authority before notify / collaborator / audit writes; `StaffNotifier` already stores canonical `conversation_id` |
| Durable deep links | `StaffNotificationDeepLink` + `StaffNotificationsController::markRead` open Inbox/Involved on the canonical id with optional `message=` anchor |
| Staff-only notes | Internal notes remain `OperationalCommunicationChannel::Internal`; regression asserts they are not SMS channel bodies |
| Idempotency | Existing `dedupe_key` paths retained (`mention:{message}:{user}`) |

## Local acceptance

```bash
php artisan test --filter='CanonicalMentionDeepLinksStage3|CommunicationsCollaborationSliceB2'
```

## Not in this PR

Inbound email / Messenger / portal channel **product** builds. Contracts remain as documented in the implementation plan; no second Inbox identity.

## Not authorized

Production migrate, reconcile, deploy.
