# Customer conversation reconciliation

**Status:** proposal only. No production merge, destructive migration, or automated rewrite is authorized.

**Owner direction (2026-12-01):** Conversations are customer-centric and tenant-scoped. SMS, email, and telephone calls are channels on one customer conversation. Contact-keyed rows remain for unresolved inbound until identity is established.

## Current forward path (implemented)

- Identified customers resolve through `ConversationResolver::forCustomer` onto a `contact_surface=customer` hub with `conversations.customer_id` set.
- Unambiguous phone/email contacts redirect to that hub instead of opening a parallel thread.
- Shared phone numbers or emails stay contact-keyed with `customer_id` null (no automatic merge).
- Repair-order association for inbound SMS is message/metadata-level when a specific RO is known — not every open RO.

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

## Explicit non-goals until separately authorized

- Production destructive merges
- Dropping the `(contact_surface, contact_address)` unique key without a dual-write period
- Silent merge of shared-number customers
- Demo-only dual writers that hide production defects
