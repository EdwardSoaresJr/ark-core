# Inbox omnichannel architecture

**Status:** Delivery selection, durable outbound lifecycle, and standalone email reliability are in remediation. Hosted shops still run the pinned Core until an owner-authorized pin. Independent re-audit has not run.  
**Authority:** Owner direction 2026-12-19, after the completed Inbox discovery audit.  
**Index:** [README.md](README.md)

This is the durable capability record for the shared Inbox. Product split remains [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md). Do not copy that policy here.

## Boundaries

| Owner | Responsibility |
| --- | --- |
| ARK Core | Unified Inbox, canonical conversations and participant identities, communication history, customers/contacts/directory/vehicles/repair-order associations, notes, assignment, unread state, workflow, native email, and the channel extension contract. Standalone Core stays independently deployable. |
| ARK SaaS / ARK Shop | Managed providers, hosted SMS/MMS/voice/messaging/email, credentials, provisioning, bring-your-own-provider accounts, usage, delivery, and reconciliation. SaaS extends this Inbox. It does not create a second Inbox or conversation authority. |
| ARK Landlord | Commercial entitlements, grants, tenant service configuration, provider health, and usage oversight. Ordinary shop communication requests do not wait on Landlord. |

Platform and Fabric are not runtime authorities.

## Canonical records

Calls, emails, messages, recordings, and notes keep their own records. The Inbox presents them through one conversation identity.

| Concern | Authority |
| --- | --- |
| Conversation identity | `ConversationResolver`, `ConversationCanonical`, `authorities()` |
| Event recording | `ConversationRecorder` |
| Work state | `ConversationWork` / `ConversationPosture` |
| Inbox list and thread | `CommunicationsWorkspaceProjection` |
| History | `CommunicationsHistoryQuery` |
| Delivery, consent, refresh signals | `CommunicationsWorkspaceSignals` |
| Provider discovery | `CommunicationChannelRegistry` |
| Delivery selection | `CommunicationsDeliveryResolver` |
| SMS send port | `OutboundSmsTransport` |
| Messenger send port | `OutboundMessengerTransport` |
| Email reply port | `ConversationEmailReplySender` |
| Voice port | `TelephonyProvider` |
| Channel discovery | `CommunicationChannelRegistry` |

Do not invent a second list identity, pagination model, ownership store, or conversation state machine per channel.

## Channel and provider contract

A channel is the communication kind. A provider is the account or transport that carries it.

| Channel | Example providers |
| --- | --- |
| SMS | Configured SMS transport, later a shop-owned or alternate SMS provider |
| Email | Installation mail, later hosted mail |
| Phone | Configured telephony provider |
| Messenger | Configured Messenger transport |
| Portal | Core website/portal recording |
| Internal note | Core only; never dispatched |

Interfaces:

- `CommunicationChannelAdapter` — identity, surface filter, capabilities, availability
- `CommunicationChannelCapabilities` — text, attachments, receipts, calls, recordings, voicemail, threading, reply, internal-only
- `CommunicationProvider` — provider id, channel id, configured, managed
- `CommunicationChannelRegistry` — register, discover, bind a provider implementation, Inbox filter tabs, dispatch allowed
- `CommunicationsDeliveryResolver` — selects the last configured provider whose bound implementation can actually deliver

Channel adapters do not send. A registered provider without a delivering implementation does not make the channel ready. Readiness and send use the same resolver.

Internal notes remain internal. `dispatchAllowed('internal')` is false.

## Outbound lifecycle

Customer SMS, Messenger replies, and standalone Inbox email persist a local intent and a stable idempotency key before the provider is called. Pending and unknown outcomes are not resent automatically. A confirmed failure may retry with the same key. Providers that cannot accept an external idempotency key still receive the Core key; Core will not mint a new key for a retry of the same logical send. Hosted Inbox email uses the same composer fields as standalone email: subject, Cc, Bcc, attachments, and a required idempotency key.

The Inbox reads filter tabs from the registry. Messenger appears only when its transport is configured. Existing SMS, Email, Portal, and Phone filters stay available so history remains organizable when a provider is offline.

Hosted SaaS keeps conversation history and the shop Inbox on Core records. Hosted transports sit behind the same delivery ports. `platformInbox()` is retired. A leftover platform SMS transport may still deliver for a connected Platform install, and that send still writes the Core conversation row. Historical hosted transcript rows are imported into Core; they are not a second Inbox.

## Develop a channel adapter

1. Implement `CommunicationChannelAdapter` with a stable channel id.
2. Declare capabilities honestly.
3. Register the adapter on `CommunicationChannelRegistry`.
4. Resolve identity with the existing `ConversationResolver` methods for that endpoint kind.
5. Record events with `ConversationRecorder` onto the canonical conversation.
6. Keep provider credentials, webhooks, and retries in the provider adapter.

Prove a new channel with a test adapter before adding a production service.

## Integrate another provider

1. Implement or wrap the existing capability port for that channel: `OutboundSmsTransport`, `ConversationEmailReplySender`, `OutboundMessengerTransport`, or `TelephonyProvider`.
2. Register a `CommunicationProvider` with the same channel id and bind that implementation on `CommunicationChannelRegistry`.
3. Prove send or call lifecycle, persistence, delivery state, and Inbox display. Discovery alone is not integration.
4. Scope idempotency to tenant, provider account, and the logical communication operation. Retries reuse that key.
5. Do not mark a message delivered because a local dispatch call returned.
6. Keep credentials out of logs, frontend responses, and this repository.

A new channel still needs identity resolution, recording, Inbox presentation, and a capability contract. A new provider for an existing channel reuses those and adds only the transport implementation.

Phase A proves substitution by registering an alternate SMS provider beside the configured SMS provider. It does not add a new production provider.

## Inbox completeness

| View | Behavior |
| --- | --- |
| All | Open, resolved, and archived identities with legitimate history. Spam stays out. |
| Needs attention | Staff action required. Automated confirmation threads stay out of this work queue. |
| Waiting | Waiting on the other participant. |
| Mine / Unassigned | Existing assignment filters. |
| Archive / Spam | Explicit folders. Archive does not remove history from All. |
| History | Calls and conversation identities, any age, with optional date filters and pagination. Search still reaches message text and directory matches. |

A communication does not need a customer record to appear. Unknown callers, vendors, and unmatched email or phone identities stay first-class.

## Channel migration status

| Channel | Phase A |
| --- | --- |
| SMS / MMS | Existing send and record path registered. Adaptation of remaining provider-specific branches is Phase B. |
| Voice, voicemail, recordings | Existing records and playback stay in place. No retention or routing change. |
| Native and hosted email | Standalone Inbox email sends through installation SMTP/sendmail. Standalone receive uses the shop mailbox when IMAP is configured. Hosted inbound email and SaaS email replies stay inactive until owner-authorized activation. Production mail flags and DNS stay unchanged. |
| Messenger | Port and identity path exist. Recovery onto this contract is Phase C. Production activation stays off. |
| Portal | Existing website recording registered. |
| Internal notes | Registered as internal-only. |
| Test channel | Test-only adapter registration. |

## Tests and performance

Phase A coverage:

- `tests/Feature/Communications/InboxPhaseAFoundationTest.php`
- `tests/Feature/Communications/InboxOrganizationTest.php`
- `tests/Feature/Communications/CommunicationsHistoryTest.php`
- `tests/Feature/Leads/LeadCrossChannelConversationTest.php`
- `tests/Feature/Communications/CanonicalChannelExtensibilityContractTest.php`
- `tests/Feature/Communications/CommunicationsInboxPerformanceTest.php`

Preserve list loading and conversation selection as separate measurements. Selection must not rebuild the whole conversation list.

Hosted baseline to protect: All-list p50 about 453 ms; thread-selection p50 about 159–173 ms.

## Merged work

- Phase A: [PR 403](https://github.com/EdwardSoaresJr/ark-core/pull/403), Core `92607488ace3fa92edac1cda0ee1e39005cc64c8`. Not deployed.
- Standalone Inbox email send: [PR 404](https://github.com/EdwardSoaresJr/ark-core/pull/404), Core `da711a7d88560418f8b1064cfb116e517ef03301`. Not deployed.
- Standalone mailbox receive: [PR 405](https://github.com/EdwardSoaresJr/ark-core/pull/405), Core `768e7cedf3c6b17be630367830628edf3ede3b2e`. Not deployed. SaaS Core pin stays on the previous release until a deliberate pin change.

## Remaining limitations

- The hosted platform thread still loads calls from the last 14 days. Canonical conversation threads use the existing call timeline. Removing that platform window is a later completeness pass with its own performance check.
- Existing SMS, voice, and email dispatch paths are registered, not fully rewritten onto the adapter send methods.
- Inbox SMS readiness and native email provider configuration now follow the registry. Hosted SMS, voice, and Postmark still bind through SaaS after a deliberate Core pin.
- Standalone Core can send Inbox email and, when IMAP is configured, record unread mailbox messages. Receive stays off until a shop saves mailbox settings.
- Hosted inbound email and SaaS Inbox email replies stay inactive until owner-authorized activation.
- Messenger remains unconfigured in standalone Core and inactive in production until owner approval.
- Bring-your-own-provider administration screens are deferred.
- Recording backup verification remains a separate production evidence task.

## Owner decisions still required

- Production release of this Inbox work
- Inbound email or Inbox email-reply activation
- Messenger activation or Meta configuration changes
- Any production DNS, mail routing, or provider credential change
