# Channel extensibility contracts (Alternative A Stage 3)

**Status:** Contract coverage only — not full inbound email / Messenger / portal product builds.  
**Authority:** [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md) §4, §19  
**Plan:** [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md) Stage 3

## Integration path (existing)

| Channel | Resolve identity | Record event | Update activity |
| --- | --- | --- | --- |
| Inbound email | `ConversationResolver::forEmail` | `ConversationRecorder::record(… Email …)` | `last_communication_at` on canonical Conversation |
| Facebook Messenger | `forContactKey(Messenger, psid)` → customer claim via `messenger_psid` + adoption/bindings | `recordInboundMessenger` / outbound Messenger | Same Conversation activity clock |
| Authenticated portal / website | `forCustomer` / website lead resolver | `record(… Website …)` with portal metadata | Same hub; no portal Inbox ontology |
| Additional SMS provider | `forPhone` / customer hub | `record(… Sms …)` with provider metadata | Same phone authority |

Do **not** invent a second list identity, pagination model, ownership store, or conversation state machine per channel.

Channel and provider discovery live on `CommunicationChannelRegistry`. Delivery selection lives on `CommunicationsDeliveryResolver`. See [inbox-omnichannel-architecture.md](inbox-omnichannel-architecture.md) and [provider-integration-guide.md](provider-integration-guide.md). Identity resolution and recording stay on the path above.

## Verification

Pest: `tests/Feature/Communications/CanonicalChannelExtensibilityContractTest.php`

Staff linking UI for Messenger remains `LinkMessengerConversationController` when association is explicit; unambiguous `messenger_psid` is also claimed during `forCustomer` the same way phone/email endpoints are claimed.
