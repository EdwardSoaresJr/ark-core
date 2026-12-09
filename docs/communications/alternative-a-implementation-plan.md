# Alternative A — Coordinated implementation plan

**Status:** Plan accepted. Stage 1 implementation authorized under the six owner decisions (canonical redirects; ConversationLink for directory; Platform SMS retained; Calls & VM evidence surface; explicit staff association for ambiguous contacts; schema pack A+B+C for local/non-prod).  
**Production migrate / reconcile / deploy remain unauthorized until separately approved.**  
**Direction:** Alternative A (retain working infrastructure; consolidate conversation authority).  
**Behavioral authority:** [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md)  
**Evidence:** [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md)  
**Index:** [README.md](README.md)

## Principle

Retain Twilio transport, Platform hosted messaging where gated, historical messages, call recordings, attachments, and business links where practical.

**Retaining endpoint storage must not retain multiple competing conversation authorities.** Endpoint rows may survive as channel destinations or historical address bindings. They must stop being parallel Inbox conversation authorities. Presentation-layer deduplication (`CommunicationsWorkspaceListDedupe`) is a temporary bridge at most — not the end state.

Do not add another competing identity or projection layer. Extract and retire responsibilities inside the existing Conversation / Work / Recorder / workspace shell; do not invent a second Inbox domain beside Conversation.

---

## Proposed sequence

| Stage | Objective | Depends on |
| --- | --- | --- |
| **1** | Canonical conversation authority + consistent identity resolution | Owner acceptance of this plan |
| **2** | Unified Inbox list/thread/composer (group before pagination; calls as timeline events) | Stage 1 identity rules shipped and gated |
| **3** | Mentions/notifications hardening + inbound email / Messenger / portal channel contracts | Stage 2 composer/list identity stable |

Ship as separately reviewable PRs within each stage. Do not start Stage 2 product work until Stage 1 acceptance gates pass on a non-production target (or explicitly authorized staging shop).

---

## Stage 1 — Canonical conversation authority

### Outcomes

- Customer record connects known communication identities (phone, email, external channel ids).
- Directory (address book) people/organizations remain first-class **optional** associations via existing link machinery.
- Unmatched normalized phone → one thread; unmatched email / external channel id → one thread each.
- Calls, voicemail, SMS, MMS to the same unmatched number belong to that one phone thread.
- Historical ownership persists independently of mutable customer/directory contact fields.
- One authoritative status, assignment, unread, and activity model per canonical conversation.
- Inbound and outbound resolution use the same resolver rules.
- Historical messages, recordings, attachments, and RO/vehicle links preserved.

### Retained

| Piece | Path / role |
| --- | --- |
| Conversation authority | `app/Ark/Operations/Conversations/Conversation.php` |
| Resolver / adoption / lookup | `ConversationResolver`, `ConversationAdoption`, `UnambiguousCustomerLookup`, `EnsureCustomerConversationHub`, `ClaimableCustomerEndpoints` |
| Posture / work | `ConversationPosture`, `ConversationWork`, `ConversationStatus`, `ConversationWaitingOn` |
| Recording | `ConversationRecorder`, `ConversationIngress`, inbound SMS ingress |
| Links / context | `ConversationLinker`, `ConversationLink`, Directory `DirectoryContactLinker` |
| Calls as operational truth | `CallSession` (+ existing sync turn action) |
| Messages / attachments | `ConversationMessage`, attachments, deletion/purge stack |
| Reads / collaboration base | `ConversationReadTracker`, collaborators, mentions models |
| Tenant isolation | Stancl tenant DB (unchanged) |

### Removed or consolidated (authority sense)

| Current behavior | Fate |
| --- | --- |
| Phone / email / `customer:{id}` rows each acting as Inbox conversation authorities | **Consolidate:** exactly one listable Conversation authority per identity. Endpoint rows stop competing for status/assignment/unread/activity. |
| Claim-without-merge leaving stamped endpoints as sibling authorities | **Change:** claim associates identity into the canonical conversation; endpoints become channel destinations / owned-address history, not second threads. |
| Dual inbound vs outbound resolution quirks | **Unify** behind one resolution API used by Recorder, document email, Platform ingress, voice sync. |
| Activity bumped by admin stamps / hub ensure | **Forbid** for list clocks (align with owner contract §13). |

### Authoritative data owner

**`Conversation` (canonical identity thread)** owns status, `waiting_on`, assignment (`owned_by_user_id`), unread semantics, and communication activity clock.

Customers and directory records **associate**; they do not own the thread. Transports (Twilio / Platform) never own identity.

### Schema changes (justified; require explicit approval before migrate)

Additive changes are allowed when required for consolidation. Proposed candidates:

| Change | Why necessary | Alternative if rejected |
| --- | --- | --- |
| **A. `call_sessions.conversation_id` (nullable FK)** | Calls must attach to the canonical thread without Phone-surface-only remapping in the projection. | Keep phone remapping forever → Stage 2 fails owner contract. |
| **B. Owned-address / channel-binding table** (e.g. `conversation_channel_bindings` or `conversation_owned_addresses`: conversation_id, channel/surface, normalized address, valid_from/to, source) | Separates **mutable contact fields** from **historical ownership** so reassignment cannot inherit another customer's history, and endpoints stop being Conversations. | Overload `conversation_links` + keep endpoint Conversations → competing authorities remain. |
| **C. Canonical activity columns on `conversations`** (e.g. `last_communication_at`, maintained only by real communication events) | Single clock for list sort; eliminates projection SQL guessing across messages+calls; blocks admin resurfacing. | Keep computed SQL forever → expensive and easy to regress performance. |
| **D. Optional `directory_person_id` / `directory_organization_id` on Conversation** (nullable) | First-class optional association without forcing Customer; supports warranty/supplier threads. | Continue exclusive use of `conversation_links` (acceptable if link queries stay in the authority path). |

**Not proposed as Stage 1 requirement:** greenfield `InboxIdentity` domain replacing Conversation; Chatwoot embed; destructive message-row merge onto hubs before bindings exist.

Message rows may remain on historical endpoint conversation ids **temporarily** if Stage 1 introduces a **redirect/canonical_id** (or binding) so the authority and timeline resolve through one Conversation. Physical message re-home is a later, separately authorized migration once bindings prove correct (see [customer-conversation-reconciliation.md](customer-conversation-reconciliation.md)).

### Historical compatibility / migration strategy

1. **Inventory** (read-only): customers with multiple listable conversations; unmatched phones with separate call vs SMS rows; stamped endpoints beside hubs.
2. **Forward path first:** all new inbound/outbound/voice resolve to the canonical Conversation; write bindings; set `call_sessions.conversation_id`.
3. **Backfill bindings** for unambiguous cases (same rules as `ConversationAdoption::canClaim`); never overwrite foreign ownership.
4. **Hide non-canonical endpoint Conversations from Inbox lists** once they have a canonical parent (Stage 2 consumes this).
5. **Defer** destructive message moves until owner-approved dry-run reconcile with backup.

### Performance measurements / acceptance gates

- Baseline before Stage 1 code lands: extend `tests/Feature/Communications/CommunicationsInboxPerformanceTest.php` query budgets; add timed open/switch harness documenting **p95 wall time well under 500ms** on representative fixture sizes (document measured numbers in the Stage 1 PR).
- Stage 1 gates: resolver unit/feature tests for customer, unmatched phone, unmatched email, shared phone/email refusal, reassigned number ownership, warranty/vendor email without Customer, directory optional link.
- No Inbox list UX rewrite required in Stage 1, but list must not gain new duplicate authorities.

### Lifecycle tests (required)

- Unmatched SMS → call → MMS same E.164 → one conversation.
- Create customer with that phone → association without inheriting unrelated history; prior unmatched thread becomes that customer's canonical thread when unambiguous.
- Change customer phone → old number's history stays with original ownership; new unmatched inbound on old number does not attach to the customer who dropped it.
- Reassign number to customer B → B does not inherit A's thread.
- Supplier/warranty email thread without Customer or directory record.
- Directory person optional link/unlink without splitting authority.

### Rollback

- Feature flag or config gate around new resolution path; revert to previous Resolver/Recorder wiring.
- Additive columns remain nullable; drop only via follow-up migration if abandoned.
- No irreversible message moves in Stage 1.

---

## Stage 2 — Unified Inbox

### Outcomes

- Group by canonical identity **before** pagination.
- No standalone call list entries; calls are chronological timeline events on the conversation.
- One consistent composer for every conversation selection (channel tabs/destinations, not call-only dead ends).
- Eliminate competing Inbox projections where possible (Core vs Platform become transport/timeline adapters, not parallel list ontologies).
- Retire `CommunicationsWorkspaceListDedupe` as a permanent architectural mechanism.
- Preserve filters, progressive loading, real-time updates, and visual layout.
- Preserve measured open/switch performance (well under 500ms).

### Retained

| Piece | Role |
| --- | --- |
| Workspace shell / routes / Tabler split layout | Presentation unchanged |
| `ConversationWork` lanes / counts | Lane membership source of truth |
| Progressive loading / list-more / live list sync JS | Keep behavior; feed from canonical list query |
| Platform gate (`ManagedCommunicationsGate`) | Hosted SMS still via Platform; not a second identity model |
| `UnifiedCustomerConversationProjection` (compose destinations) | Shrink to **channel destination picker** on the canonical conversation |
| `ShopTurnAttentionQueue` | Keep aligned with Needs; single definition |
| Calls & VM evidence surface | Remains evidence UI; not a second Inbox ontology for the same events |

### Removed or consolidated

| Piece | Fate |
| --- | --- |
| `CommunicationsWorkspaceListDedupe` | **Delete** once Stage 1 list keys are unique by construction |
| `CommunicationsWorkspaceProjection` mega-class (~3426 LOC) | **Extract then shrink:** list query, selection, thread/timeline, poll stamps as collaborators owned by Conversation/Work — not a new domain |
| `inboxCallItems` / `kind=call` list rows | **Remove** from Inbox list; live interrupts may remain interrupt UI, not duplicate list authorities |
| Phone-only `threadCallRowsIntoConversations` remapper | **Replace** with `call_sessions.conversation_id` + timeline |
| Parallel Platform list identity keys | **Map** Platform threads onto canonical Conversation by phone/email binding |

### Authoritative data owner

Same Stage 1 Conversation authority. Inbox is a **projection** of Conversation + timeline events. Projections must not invent identity.

### Schema changes

Prefer Stage 1 columns. Stage 2 may add indexes only (e.g. `(tenant-scoped) conversations.last_communication_at, id` for keyset pagination) if justified by measured budgets.

### Historical compatibility

- Existing pins, archive/spam, collaboration rows stay on canonical conversation ids (remap pins if endpoint ids were pinned — migration map table temporary).
- Platform message history remains readable; assembler keys by binding address → conversation.

### Performance / acceptance gates

- Re-run Inbox performance suite; fail PR if open/switch p95 regresses above documented baseline or approaches 500ms.
- Query budget: list page and selection_only panels must not exceed current budgets without owner-approved revision of the budget numbers.
- Acceptance: no duplicate customer rows in Needs/All; unmatched phone shows SMS+call in one thread; selecting a call event opens the same composer as SMS; filters + Show more + live sync still work; visual layout unchanged.

### Lifecycle tests

- Paginate All with many multi-channel customers: no split identities across pages.
- Live call interrupt → after completion, event appears in thread, not a second list row.
- Composer from hub-equivalent conversation can SMS when phone binding exists; email when email binding exists.
- Empty identity-only shells never appear in Needs/All (activity/bindings required).

### Rollback

- Flag to restore previous Projection list path (including temporary dedupe) for emergency only; treat as regression, not architecture.
- Do not reintroduce call list kind once Stage 2 is accepted on production without a new owner decision.

---

## Stage 3 — Collaboration and channel readiness

### Outcomes

- Internal note @mentions generate reliable staff notifications with durable deep links.
- Private notes stay staff-only (never customer/portal/SMS).
- Persistent in-app notifications remain trustworthy (idempotent, acknowledge, unread count).
- Integration **contracts** (not necessarily full product) for inbound email, Facebook Messenger, and improved portal communications — all attaching as events on the same Conversation identity model.
- New channels must not require additional Inbox identity models.

### Retained

| Piece | Path / role |
| --- | --- |
| Mentions / notifications | `ConversationMentionService`, `ConversationNoteMention`, `StaffNotifier`, `StaffNotification`, notifications UI/controllers |
| Collaboration access / audit | `ConversationCollaborationAccess`, collaborators, audit events |
| RO Team notes | `StoreRepairOrderInternalNoteController`, `RepairOrderCommunicationsDeepLink` |
| Portal estimate / website lead recording | `ConversationRecorder` portal/website entry points |
| Messenger surface enum | `ConversationContactSurface::Messenger` (extend bindings, do not invent parallel Inbox) |

### Removed or consolidated

| Gap | Fate |
| --- | --- |
| Mention notification failures / stale deep links to endpoint conversations | **Fix** to canonical conversation + message/mention subject; add regression tests |
| Channel-specific Inbox forks | **Forbidden**; channel adapters write events + bindings only |
| Competing “portal inbox” or “email inbox” | **Do not build**; portal/email are channels on Conversation |

### Authoritative data owner

Conversation + `ConversationMessage` (including internal / private) + `StaffNotification` for in-app alerts. Channel adapters are ingress only.

### Schema changes (only if contract proves a gap)

| Candidate | Justification |
| --- | --- |
| Binding rows for `messenger` / inbound-email source ids | Same pattern as phone/email bindings (Chatwoot ContactInbox *pattern*, ARK Conversation authority) |
| Message metadata for external `source_id` uniqueness per channel | Idempotent ingress without new conversation authorities |

### Historical compatibility

- Existing `staff_notifications` subject morphs remapped if conversation ids change.
- Portal historical website events remain on the customer canonical thread.

### Performance / acceptance gates

- Mention → notification → open deep link < existing workspace switch budgets.
- Confidentiality tests: internal notes absent from customer-facing and portal payloads.
- Contract tests: simulated inbound email / Messenger / portal event attaches to existing unmatched or customer conversation without creating a second list identity.

### Lifecycle tests

- Mention from Inbox and from RO Team mode; revoke collaborator; notification idempotency keys.
- Private note never sent via `SendReply` / Platform send paths.
- Inbound email to warranty address → email identity thread, no Customer required.
- Messenger PSID unmatched → one thread; later customer link associates without splitting.

### Rollback

- Mentions/notifications fixes are additive and reversible by revert.
- Channel adapters behind config flags; default off until authorized.

---

## Concrete scope summary

| In scope (after plan acceptance) | Out of scope until separately authorized |
| --- | --- |
| Stages 1→2→3 as above | Chatwoot (or other) engine embed |
| Additive schema A–D when approved | Silent production destructive message merges |
| Extracting Projection responsibilities | New competing Inbox / identity product |
| Retiring list dedupe and call list kind | Visual redesign of the workspace |
| Channel integration contracts | Full Messenger/email product build without contract sign-off |
| Performance gates under 500ms | Weakening tenant isolation or communications-boundary policy |

---

## Unresolved architectural decisions (need owner input before or during Stage 1)

1. **Physical message re-home vs redirect:** Keep messages on endpoint conversation rows with `canonical_conversation_id`, or migrate `conversation_messages.conversation_id` once bindings exist? (Recommendation: redirect/canonical first; physical move as Stage 1.5 with dry-run.)
2. **Directory association storage:** Nullable FKs on Conversation vs `conversation_links` only? (Recommendation: links-only unless query cost forces FKs.)
3. **Platform hosted SMS timeline:** Continue dual message stores with binding join, or eventually mirror into `conversation_messages`? (Recommendation: binding join through Stage 2; mirror only if performance fails gates.)
4. **Calls & VM evidence UI:** Keep as separate evidence surface forever (doctrine) while Inbox shows the same calls as timeline events — confirm no product pressure to delete Calls & VM.
5. **Shared numbers:** Advisor-forced link UI vs leave permanently unmatched — confirm UX for ambiguous multi-customer phones remains manual.
6. **Schema pack:** Approve A (`call_sessions.conversation_id`) + B (owned addresses/bindings) + C (activity column) as the Stage 1 migration pack, or phase A+C first?

---

## Authorization checkpoint

| Artifact | State |
| --- | --- |
| Owner Inbox contract | Authoritative behavior |
| Comparative study | Evidence; Alternative A preferred |
| **This plan** | **Awaiting owner acceptance** before any Stage 1 product PR |
| Production reconcile / deploy | Not authorized by documentation alone |
