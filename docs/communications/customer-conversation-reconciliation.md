# Customer conversation reconciliation

**Status:** proposal only. No production merge, destructive migration, or automated rewrite is authorized.

**Architecture index:** [README.md](README.md) · **Owner Inbox contract:** [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md) · **Comparative study (Alternative A recommended):** [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md)

**Owner direction (2026-12-01):** Conversations are customer-centric and tenant-scoped. SMS, email, and telephone calls are channels on one customer conversation. Contact-keyed rows remain for unresolved inbound until identity is established. The later owner Inbox contract (2026-12) strengthens the same direction: one unified thread per unambiguous identity, grouping before pagination, and no destructive merge without separate authorization.

## Current forward path (implemented)

- Identified customers resolve through `ConversationResolver::forCustomer` onto a `contact_surface=customer` hub with `conversations.customer_id` set.
- Unambiguous phone/email contacts redirect **new** traffic to that hub instead of opening a parallel thread.
- Historical contact-keyed phone/email rows that unambiguously belong to the customer are **stamped and linked in place** (surface preserved). They are not promoted or deleted, so messages stay discoverable by the original contact address.
- Shared phone numbers or emails stay contact-keyed with `customer_id` null (no automatic claim). Preferred emails belonging to another customer are refused.
- Inbox/attention dedupe collapses to one triage row per `customer_id` when stamped.
- Repair-order association for inbound SMS is message/metadata-level when a specific RO is known — not every open RO.

## Continuity (pre-hub fragmentation)

When separate SMS and email conversations already exist before the hub:

1. Opening `forCustomer` creates the hub (or returns it).
2. Unambiguous historical endpoints receive `customer_id` + Customer link only.
3. Messages remain on their original conversation rows.
4. `UnifiedCustomerConversationProjection::endpointsForCustomer` / customer timeline continue to surface those endpoints.
5. Destructive merge of messages onto the hub remains a separate, dry-run-default reconciliation command — not authorized for production.

## Duplicate inventory (read-only)

For each shop database, report without mutating:

1. Customers with more than one conversation where `customer_id` matches or a Customer link exists.
2. Contact-keyed (`phone` / `email`) conversations that an unambiguous lookup would adopt.
3. Orphan contact-keyed rows after a customer hub already exists for the same customer.
4. Conversations with messages that share a `metadata.repair_order_id` across multiple customer hubs.

Preserve for each candidate: message ids, attachment storage paths, `CallSession` links via phone/`call_session_id` metadata, unread `conversation_reads`, provider SIDs (`twilio_message_sid`, `provider_message_id`), and deletion/purge audit rows.

## Safe idempotent strategy (future command; dry-run default)

1. **Classify** only. Never delete.
2. **Adopt** unresolved contact-keyed rows onto the customer hub by setting `customer_id` when unambiguous and currently null.
3. **Re-home messages** only when owner-approved: move `conversation_messages` (and attachments) from a contact-keyed duplicate onto the customer hub in a single transaction, rewriting `conversation_id` / participant ids with a before/after backup table.
4. **Leave** ambiguous shared-contact threads untouched until an advisor explicitly links them.
5. **Idempotency key:** `(source_conversation_id, target_conversation_id, message_id)` recorded in a reconciliation log so re-runs no-op.
6. **Call history:** prefer stamping `CallSession.customer_id` and timeline association; do not invent conversation rows for calls already visible in the Calls & VM lane.

## `customer:<id>` contact_address consumers (audit)

`ConversationContactSurface::Customer` with `contact_address = customer:{id}` must not be treated as a dialable phone or mail recipient. Call sites must use `Conversation::smsPhone()` / customer email for send paths.

Audited and updated for composer/SMS: `SendOutboundContactMessageAction`, `ConversationRecorder::recordOutboundSmsToConversation`, `UnifiedCustomerConversationProjection`, `CoreCommunicationsWorkspaceSignals`, `CommunicationsWorkspaceProjection` thread compose selection, Stancl `ConversationSmsEligibility`, Stancl `ConversationEmailReplies`.

Still rely on surface checks that correctly exclude Customer from phone-only webhooks and warranty email threads. Search/unread/CallSession association use `customer_id` and message metadata rather than parsing `customer:` as E.164.

## Explicit non-goals until separately authorized

- Production destructive merges
- Dropping the `(contact_surface, contact_address)` unique key without a dual-write period
- Silent merge of shared-number customers
- Demo-only dual writers that hide production defects
- Promoting historical contact-keyed rows onto the customer surface in the forward path (stamp/link only)
