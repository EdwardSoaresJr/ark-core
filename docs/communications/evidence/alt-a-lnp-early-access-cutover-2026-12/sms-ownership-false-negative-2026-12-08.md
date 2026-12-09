# Production SMS failure — “conversation … customer” (2026-12-08)

Owner report: Communications workspace SMS send failed with wording equivalent to  
**“This conversation doesn't belong to this customer.”**  
Application message on the customer send path:  
**“This conversation is not with this customer. Reload it and try again.”**

## Production log access (read-only)

Attempted `cursor-comms` diagnostics:

| Host | Result |
| --- | --- |
| `143.110.199.236` (Host #1 / protocol note) | SSH port 22 **timeout** from this workstation |
| `149.28.249.13` (Vultr LNP rehearsal note) | SSH port 22 **timeout** |
| `165.22.174.183` (current `lugsnplugs.arksms.com` A record) | Reachable; **Permission denied (publickey)** for `~/.ssh/ark-ops/cursor-comms` |

No production logs, request IDs, or DB rows were retrieved. No production data was modified.

**Owner follow-up:** restore `cursor-comms` on the live LNP node (or allow temporary diagnostics) to attach the exact request path, `conversation_id`, and `customer_id` from 2026-12-08. Root cause below does not depend on that attachment.

## Root cause (currently deployed behavior)

Inbox SMS for an identified customer posts to:

`POST /app/api/customers/{customer}/conversation-messages`  
(`SendConversationMessageController`)

with `conversation_id` = the composer’s `sms_conversation` (often the **customer hub** when there is no dedicated phone endpoint, or when the hub is the selected SMS target).

**Defect:** the controller aborted unless `contact_surface === Phone` **before** calling `UnifiedCustomerConversationProjection::assertSendableEndpoint`, which already allows:

- Phone endpoints, and  
- Customer hubs with `acceptsSmsComposer()` (customer phone on file)

So a **legitimate hub-only** (or hub-selected) SMS was rejected with the ownership-sounding 422, even when the hub belonged to that customer.

Secondary mismatch: `SendOutboundMessageAction::recordOutboundMessage` still required Phone only, while `ConversationRecorder::recordOutboundSmsToConversation` already allows Phone **or** Customer.

The contact-route path (`operations.conversations.messages.store` / `SendOutboundContactMessageAction`) already supported hub SMS (Brandon Workman composer tests). The **customer-route** path used by the identified-customer Inbox composer did not.

This is an **ownership false-negative** (too strict), not a missing ownership check. Foreign hubs must still be refused.

## Reproduction on #359 (before fix)

Same fixture as hub-only Brandon case, posting to the **customer** route with the hub id → 422  
`This conversation is not with this customer. Reload it and try again.`

(Contact route already succeeded on tip before this fix.)

## Correction on #359

1. `SendConversationMessageController` — rely on `assertSendableEndpoint` for ownership + channel; use `$conversation->smsPhone()` as `toPhone`.  
2. `SendOutboundMessageAction` — allow Customer surface when recording (aligned with recorder).  
3. Regression tests in `InboxComposerLayoutAndEmailEligibilityTest`:
   - `inbox customer-route SMS send succeeds for a hub-only conversation (Dec 8 ownership false-negative)`  
   - `customer-route SMS send still refuses a foreign customer hub`  

Pest: **3 passed** (hub contact path + customer-route success + foreign refuse).

## Canonical authority

Alt-A increases hub prominence in the Inbox; it does **not** invent this bug. The customer-route Phone-only abort is the failure. Candidate with this correction resolves the Dec 8 class of failure while preserving tenant isolation and foreign-hub refusal.

## Deploy note

No independent production hotfix. Ship with the authorized #359 / LugsNPlugs early-access cutover.
