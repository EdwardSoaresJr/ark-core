# ARK Communications — Comparative Architecture Study

**Status:** Research published to ark-core (2026-12). Documentation only.  
**Does not authorize:** product implementation, migrations, reconciliation, deployment, or production changes.  
**Owner behavioral contract:** [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md)  
**Implementation plan:** [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md) (Alternative A preferred; plan acceptance required before Stage work)  
**Index:** [README.md](README.md)

Repeated Inbox fixes have failed to establish a consistently unified communications experience. This study compares proven external implementations to the deployed ARK communications architecture and recommends a direction that prioritizes fewer moving parts and fewer competing sources of truth.

---

## Upstream pins

| Source | Exact reference | Notes |
| --- | --- | --- |
| Chatwoot Community Edition | commit `a6e799e45b9227ea3f16327d72fe73bff20e7610` (2026-12-08, `#16976`) | Studied from upstream clone during research. **Not vendored in this repository.** Re-clone at that SHA to re-verify. |
| ARK Core Inbox tip studied | merge commit `923837d0` (“Merge PR #353 inbox-activity-semantics”) | `CommunicationsWorkspaceProjection.php` ≈ **3426** lines in the inbox-fix worktree used for inventory |
| Respond.io | Help docs (closed source product) | Contact-centric Inbox UX |
| Quo (formerly OpenPhone) | Product/support docs | Phone communications usability benchmark |

Chatwoot upstream: https://github.com/chatwoot/chatwoot  
Respond.io Inbox: https://respond.io/help/inbox/managing-conversations-in-inbox  
Respond.io contacts: https://respond.io/help/contacts/contact-details  
Quo inboxes: https://support.quo.com/core-concepts/inboxes/overview

---

## 1. Chatwoot entity relationship (actual CE)

```mermaid
erDiagram
  Account ||--o{ Contact : has
  Account ||--o{ Inbox : has
  Inbox }o--|| Channel : "polymorphic channel_type/channel_id"
  Contact ||--o{ ContactInbox : binds
  Inbox ||--o{ ContactInbox : binds
  ContactInbox ||--o{ Conversation : "source sessions"
  Contact ||--o{ Conversation : has
  Inbox ||--o{ Conversation : scoped
  Conversation ||--o{ Message : contains
  Contact ||--o{ Message : "sender polymorphic"
  Contact ||--o{ Note : "CRM notes"
  Account ||--o{ Conversation : isolates

  Contact {
    int id
    int account_id
    string email UK
    string phone_number
    string identifier UK
    datetime last_activity_at
  }
  ContactInbox {
    bigint id
    bigint contact_id
    bigint inbox_id
    text source_id
  }
  Conversation {
    int id
    int account_id
    int inbox_id
    bigint contact_id
    bigint contact_inbox_id
    int status
    datetime last_activity_at
    datetime last_message_at
    int assignee_id
  }
  Message {
    int id
    int conversation_id
    boolean private
    int message_type
    string source_id
  }
```

**Cardinality proof** (paths relative to Chatwoot at `a6e799e45b9227ea3f16327d72fe73bff20e7610`):

- Contact 1—* ContactInbox — `Contact#has_many :contact_inboxes` (`app/models/contact.rb`).
- ContactInbox UNIQUE `(inbox_id, source_id)` — `app/models/contact_inbox.rb`.
- Conversation requires `account_id`, `inbox_id`, `contact_id`, `contact_inbox_id` — `app/models/conversation.rb`.
- ConversationBuilder reuses **last conversation on that ContactInbox** only when `Inbox#lock_to_single_conversation` — `app/builders/conversation_builder.rb` L10–14; otherwise providers create a new conversation after resolve (e.g. `app/services/whatsapp/incoming_message_base_service.rb` `set_conversation`).

**CE vs Enterprise**

- Voice/`Call` lives under `enterprise/app/models/call.rb` — **not CE**.
- `ContactMergeAction#merge_calls` is a no-op in CE; EE prepends via `prepend_mod_with` (`app/actions/contact_merge_action.rb`).
- Channels are **polymorphic** tables (`Inbox belongs_to :channel, polymorphic: true`), not STI (`app/models/inbox.rb`).

**UX takeaway:** Chatwoot conversations are **inbox + ContactInbox scoped**, not contact-wide by default. Study its binding, merge, activity-clock, and private-note patterns — do **not** blindly copy multi-conversation-per-channel behavior for ARK’s owner contract.

---

## 2. ARK entity relationship (actual)

```mermaid
erDiagram
  Customer ||--o| ConversationHub : "contact_surface=customer"
  Customer ||--o{ ConversationEndpoint : "phone/email stamped customer_id"
  ConversationHub ||--o{ ConversationMessage : may
  ConversationEndpoint ||--o{ ConversationMessage : may
  ConversationHub ||--o{ ConversationLink : RO_vehicle
  ConversationEndpoint ||--o{ ConversationLink : RO_vehicle
  Customer ||--o{ CallSession : "customer_id nullable"
  CallSession }o..o| ConversationEndpoint : "projection remap by phone only"
  Customer ||--o{ ConversationParticipant : optional

  ConversationHub {
    int id
    string contact_surface "customer"
    string contact_address "customer:{id}"
    int customer_id
    string waiting_on
    string status
  }
  ConversationEndpoint {
    int id
    string contact_surface "phone|email|website|messenger"
    string contact_address
    int customer_id "nullable stamp"
  }
  CallSession {
    int id
    int customer_id "nullable"
    string normalized_from
    string status
  }
```

**Schema truth** (paths relative to ark-core):

- UNIQUE `(contact_surface, contact_address)` — `database/migrations/2026_06_08_100000_create_conversations_tables.php`.
- Customer hub is documented as channel-agnostic — `app/Ark/Operations/Conversations/ConversationContactSurface.php`; `ConversationResolver::forCustomer` (`app/Ark/Operations/Conversations/ConversationResolver.php`).
- Claim/adoption **stamps** `customer_id` and **preserves surface** — no destructive merge (`ConversationResolver::claimUnambiguousHistoricalEndpoints`, `ConversationAdoption`).
- `CallSession` has **no** `conversation_id` — association via `SyncConversationTurnAction::forCallSession` + Inbox remappers in `CommunicationsWorkspaceProjection`.

---

## 3. Inbound / outbound lifecycle comparison

| Stage | Chatwoot CE (`a6e799e4…`) | Respond.io (docs) | Quo/OpenPhone (docs) | ARK (deployed) |
| --- | --- | --- | --- | --- |
| Identity | Contact + ContactInbox(`source_id`) per Inbox/channel | Contact; Channels attach on Contact | Contact/thread under a phone-number Inbox | `Conversation` keyed by `(surface, address)` ± Customer hub |
| Find/create thread | Per ContactInbox; optional single-conversation lock | One Contact conversation | One chronological thread: SMS+calls+VM | Resolver hub if customer known; else phone/email row; historical endpoints remain separate rows |
| Inbound message | Webhook → channel service → Message on Conversation | Message on Contact conversation | Message/call lands on contact chat | Platform/Core SMS → `ConversationRecorder` / Platform projection; Core vs Platform dual path |
| Inbound call | **EE only** | Calls tab + chat events | Same thread as texts | `CallSession` + posture sync; list may stay `kind=call` |
| Activity clock | `last_activity_at` / `last_message_at` | Last message indicator | Most recent activity | Projection SQL over messages+calls; advisor posture uses `posture_changed_at` |
| Unread | `agent_last_seen_at` vs incoming | Shared workspace unread | Unread / Unresponded filters | Platform unread flags + Core `waiting_on` |
| Assign | `assignee_id` / team / bots | Assign To on Contact conversation | Team on shared number inbox | `owned_by_user_id` + collaboration |
| Resolve | open / resolved / pending / snoozed | Closed / Snoozed | Open / Done | `ConversationStatus` + `waiting_on` + archive/spam |
| Private notes | `Message.private` | Internal workflows | Internal threads | Internal mode + notes; call composer is note-only |
| Outbound | `SendReplyJob` → channel SendOn*Service; skips private | Channel-aware composer | SMS from business number | Platform send gate / Core transports; composer branches by `$kind` |
| Isolation | `account_id` on domain rows | Workspace | Workspace | Stancl tenant DB |

---

## 4. Evidence — ARK duplicate conversations

1. **Storage allows multiples by design.** Unique key is surface+address, not customer — phone, email, and `customer:{id}` are three conversations (`conv_surface_addr_unique`).
2. **Write path intends one hub, but claim does not delete endpoints.** `ConversationResolver::forCustomer` creates/locks the hub and claims historical phone/email by stamping while **preserving surface** (docblock: no promote/merge).
3. **List path collapses after the fact.** `CommunicationsWorkspaceListDedupe` groups by `customer:{id}` or phone. Collapse fails when `customer_id` is missing, email has no phone, or email is intentionally not “with customer” (warranty/vendor paths in `ConversationRecorder`).
4. **Production symptom class.** Phone endpoint and customer hub can both appear as Inbox rows; activity sort can prefer the endpoint. Empty identity-only hubs were later filtered in Slice B (`ConversationWork::excludeIdentityOnlyCustomerHubs` in the inbox-fix lineage); leftover multiplicity is endpoint+hub coexistence, not only empty hubs.

This violates owner requirements for one unified thread and for grouping before pagination when dedupe runs on an already-built list page.

---

## 5. Evidence — standalone call composer

1. Calls are first-class list items: `CommunicationsWorkspaceProjection::inboxCallItems` → `kind=call`.
2. Live ringing/answered rows are not remapped to conversations (`threadCallRowsIntoConversations` skips live statuses).
3. Historical remap matches **open Phone-surface** conversations only — not Customer hubs — so identified customers with only a hub keep a call-shaped row.
4. Selection `kind=call` renders call-note composer only (`resources/views/operations/communications/workspace/partials/composer-panel.blade.php`); SMS requires `Conversation::acceptsSmsComposer()` on a conversation selection.

Quo puts call+SMS in one contact thread. Chatwoot CE does not model voice; EE Call is separate. ARK’s call list kind is a third Inbox ontology beside Conversation and Platform thread — conflicting with “one consistent composer” and “calls are events within unified histories.”

---

## 6. Responsibilities incorrectly concentrated in `CommunicationsWorkspaceProjection`

**File:** `app/Ark/Operations/Communications/CommunicationsWorkspaceProjection.php` (~3426 LOC).

| Concern today | Existing owner that should absorb it | What that replaces |
| --- | --- | --- |
| Lane membership / empty-hub exclusion | `ConversationWork::applyLane` | Stop re-implementing lane rules in projection SQL |
| Call interrupt list + phone remap | `CallSession` + `SyncConversationTurnAction` | Replace projection remapper with “calls are timeline events on identity,” not list kinds |
| Keyset pagination + activity SQL | List query collaborator extracted from Projection | Replaces inline activity/cursor helpers **inside** Projection |
| Selection synthesize / out_of_filter | Selection resolver (partially `resolveSelectionWithList`) | Replaces ad-hoc synthesize* methods |
| Thread + composer targets | `UnifiedCustomerConversationProjection` + workspace signals | Replaces `conversationThread` mega-method |
| Platform vs Core list/thread | Controllers already gate `PlatformCommunicationsInboxProjection` | Do not add a third; Platform as transport/timeline adapter only |
| Presentation dedupe | `CommunicationsWorkspaceListDedupe` | Eventually delete once the list has one identity key |

**Also competing sources of truth:** Platform message timeline vs Core `conversation_messages`; call list identity vs Conversation identity; (Needs Attention was aligned with `ShopTurnAttentionQueue` in Slice B — keep one definition).

Do not introduce a new abstraction without stating which Projection responsibility it replaces. Alternative A is extraction and authority restoration, not a parallel domain.

---

## 7. Recommended target model (proposed implementation direction)

Aligned with the [owner contract](owner-inbox-architectural-contract.md). Closer to Respond.io / Quo UX than Chatwoot’s channel-scoped conversations.

**Conceptual model (no schema change authorized by this study):**

1. **Inbox identity** = Customer when unambiguous; else normalized phone, email, or external channel identity.
2. **Channels** = SMS / Email / Voice / Messenger / portal bindings on that identity (Chatwoot ContactInbox *pattern*; Respond.io Channels tab) — not separate Inbox rows.
3. **Timeline** = ordered communication events: messages, calls, voicemail, portal, internal notes (Quo unified thread).
4. **Twilio** = transport adapter only.
5. **RO / vehicle / appointment / payment** = context links (`ConversationLink`), never conversation boundaries.
6. **Single activity clock** for list sort (customer communication activity only — not admin stamps).
7. **Explicit merge** for duplicate people (Chatwoot `ContactMergeAction` pattern) — not silent Inbox dedupe forever.
8. **Grouping before pagination** enforced in the list query, not after slice.
9. **One composer** with channel destinations; never a dead-end call-only surface for an identity that can SMS/email.
10. **Accommodate** inbound email, Facebook Messenger, and improved portal as additional event/channel types on the same model.

Steal from Chatwoot: binding uniqueness, merge with tenant checks, private notes + mentions, activity clocks, account isolation.  
Do **not** adopt Chatwoot’s default “new conversation after resolve per channel” as ARK’s product model.

---

## 8. Compatibility / historical data preservation

| Asset | Preserve | Risk if forced to one list identity |
| --- | --- | --- |
| Endpoint rows (phone/email) | Keep rows; stop listing as siblings once claimed | Composer must pick channel destination without switching Inbox identity |
| Customer hubs | Become the list key when present | Already partially true after Inbox composer/activity slices |
| Platform message history | Retain Platform as source of truth for hosted SMS | Thread assembler must merge by identity phone/email |
| CallSession history | Retain; attach as timeline events | Remap bugs if only phone-surface open rows |
| Warranty/vendor emails | Remain non-customer identities | `isWithCustomer` / `forEmail` recipient rules stay |
| Soft consolidation first | Read-model identity key without destructive merge | Full physical merge = later authorized data program |

Assessment: **feasible without immediate destructive merge** by making the Inbox read model identity-keyed while leaving endpoint storage intact (Claim/Adoption already stamps without deleting). See also [customer-conversation-reconciliation.md](customer-conversation-reconciliation.md) (production destructive merge still unauthorized).

---

## 9. Alternatives

### A. Retain / refactor — **preferred direction**

Concrete stages: [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md). Product work waits on plan acceptance.

- Keep the ARK domain; extract the Projection god-object; make Customer hub (or unmatched address) the sole list identity; calls become timeline events; Platform stays transport/timeline.
- Replaces: Projection mega-class responsibilities + ListDedupe as permanent architecture + call list kind.
- Does **not** replace Conversation / Resolver / Work / Recorder — it makes them authoritative.

### B. Replace the communications domain

- Greenfield identity + channel binding + timeline tables (would require migrations later).
- Highest clarity long-term; highest rewrite cost; not compatible with “docs only / no new tables” until a later program.

### C. Integrate an existing engine (Chatwoot CE)

- Embed Chatwoot for messaging. Voice is EE-licensed. Conversation-per-inbox fights the owner contract. Dual Customer/Contact models and sync layers usually **increase** moving parts.
- Not recommended while Alternative A is unproven.

---

## 10. Estimated scope and risks

| Alternative | Effort (order) | Main risks | Moving parts |
| --- | --- | --- | --- |
| **A Retain/refactor** | M–L (multi-slice) | Platform hosted SMS regression; email edges; call timeline attachment; must preserve **sub-500ms** open/switch | Fewer if Projection is split and list keys unify |
| **B Replace domain** | L–XL | Data migration; dual-run; downtime; feature parity | Temporarily more, then fewer |
| **C Integrate Chatwoot** | XL | EE voice; license; UX mismatch; sync bugs; security boundary | More (two systems) unless ARK messaging is deleted |

**Priority principle:** fewer moving parts and fewer competing sources of truth → **Alternative A**.

---

## Decision status (as of publication)

| Item | Status |
| --- | --- |
| Owner behavioral contract | Recorded in [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md) |
| Target UX (one Inbox identity) | Consistent with owner contract |
| Alternative A | **Preferred**; see implementation plan |
| Implementation plan | Awaiting owner acceptance before Stage 1 product PRs |
| Chatwoot embed / destructive reconciliation | **Not authorized** by this publication |
| Additive schema | Justified in the implementation plan; approve per migration pack |

---

## Appendix — key citations

| Topic | Citation |
| --- | --- |
| Chatwoot pin | `a6e799e45b9227ea3f16327d72fe73bff20e7610` |
| Chatwoot Contact uniqueness | `app/models/contact.rb` — `uniq_email_per_account_contact` |
| Chatwoot ContactInbox unique source | `app/models/contact_inbox.rb` — `(inbox_id, source_id)` |
| Chatwoot conversation reuse | `app/builders/conversation_builder.rb` L10–14 |
| Chatwoot merge | `app/actions/contact_merge_action.rb` |
| Chatwoot private notes | `app/models/message.rb` `private` |
| Chatwoot voice EE | `enterprise/app/models/call.rb` |
| ARK unique surface | `database/migrations/2026_06_08_100000_create_conversations_tables.php` |
| ARK hub write path | `app/Ark/Operations/Conversations/ConversationResolver.php` — `forCustomer` |
| ARK claim without merge | `ConversationAdoption` + Resolver claim |
| ARK list dedupe | `app/Ark/Operations/Communications/CommunicationsWorkspaceListDedupe.php` |
| ARK call composer | `resources/views/operations/communications/workspace/partials/composer-panel.blade.php` `kind=call` |
| ARK Projection size | `app/Ark/Operations/Communications/CommunicationsWorkspaceProjection.php` (~3426 lines) |
| ARK Core tip studied | `923837d0` |
