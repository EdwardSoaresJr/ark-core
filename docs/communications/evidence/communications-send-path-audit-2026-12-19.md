# Communications send-path audit

Remediation worktree, 2026-12-19/20. Independent re-audit has not verified this record.

Delivery selection is `CommunicationsDeliveryResolver`. Conversation SMS and standalone Inbox email persist a local intent and a stable idempotency key before the provider is called. Core owns the conversation record. Platform and hosted providers are transports.

## H-03 decision

The remaining platform-authority send path is migrated, not mirrored.

- Staff Inbox, inbound SMS, and outbound conversation SMS write Core conversation rows even when a connected Platform install still has `communications_authority` true and `communications_core_mirror` false.
- `OutboundSmsLifecycle::coreRecordsOutbound()` is always true. The mirror flag is no longer a send or Inbox authority.
- `ManagedCommunicationsGate::platformInbox()` is always false. The retired platform inbox, work, and send routes return 404 and do not deliver.
- `platformSend()` may still select `PlatformOutboundSmsTransport` for a connected Platform install. That transport delivers. The Core lifecycle records the conversation row first.
- Hosted shops set `communications_authority` false. `HostedCommunicationsGate::authority()` is always false. Hosted send uses `HostedShopSmsTransport` behind the Core port.
- Enabling a Core mirror while leaving the platform transcript as the live Inbox would conceal two authorities. That path was not used.

Historical `saas_text_*` rows remain readable as a compatibility fallback for old public ids and for shops whose Core SMS list is still empty. They are not the live staff Inbox. `communications:import-hosted-transcript` copies them into Core. Dry run does not write. The import was not run against production.

## Conversation and customer sends

| Path | Delivery authority | Durable local intent | Stable key | Notes |
| --- | --- | --- | --- | --- |
| Inbox SMS / contact reply | Resolver `smsTransport()` | Yes | Required caller key | Platform-authority send with Core mirror off writes one Core row. |
| Repair-order SMS | Same | Same | Required | Same Core lifecycle. |
| Website lead confirmation SMS | Resolver readiness `smsReady()` | Yes | `website-lead-confirmation:{lead}` | No longer gates on `twilioConfigured()`. |
| Appointment SMS | Resolver | Yes | Appointment operation key | Same Core lifecycle. |
| Missed-call rescue SMS | Resolver | Yes | Rescue operation key | Same Core lifecycle. |
| Message-action auto reply | Resolver | Yes | Inbound message key | Directions replies ensure a Core conversation before send. |
| Booking acknowledgment SMS | Hosted transport behind Core port | Yes, pending before send | `booking-acknowledgment:{uuid}` | Quiet-hours hold leaves the pending row. |
| Hosted communications client send | Hosted texting client | Yes, pending before send | Required caller key | Unaccepted or record-mode sends stay failed intents. They are not treated as customer contact. |
| Held CORE release | Resolver transport | Existing Core intent is stamped; a missing row is recorded after acceptance | Held key | Quiet-hours release does not create a second live transcript. |
| Standalone Inbox email | Resolver `emailSender()` | Yes, pending before mail | Required composer key | Missing key is rejected. |
| Hosted Inbox email | SaaS `ConversationEmailReplies` | Yes, pending before mail | Required composer key | Reply is stored on the customer hub. Opening the SMS thread shows that hub email. |
| Appointment confirmation email | Installation or managed mail | Conversation email is recorded | `appointment-{id}-confirmation` | Distinct appointment purpose, shown in Inbox history. |
| Messenger reply | Resolver `messengerTransport()` | Yes, pending before Graph/provider call | Required caller key | Core transport stays unconfigured. Messenger remains inactive until authorized. |
| Estimate, invoice, statement, document email | Customer mail port | Document delivery, not an Inbox rewrite of those notices | Existing mail keys | Not converted into Inbox messages. |

## Staff and verification sends

These use the resolver and a stable key. They are staff or identity messages, not customer Inbox threads.

| Path | Key |
| --- | --- |
| Portal sign-in SMS | `portal-challenge:{id}` |
| Phone verification SMS | `phone-verification:{phone}:{code hash}` |
| Inspection walk-link SMS | `inspection-walk:{repairOrder}:{recipient}:{url hash}` |
| Advisor escalation SMS | `comms-escalation:{kind}:{reference}:{advisor}` |

## Remaining send limitations

- OTP and staff notices are not given a second durable Inbox record, because they are not customer conversation messages.
- A connected Platform install may still deliver through `PlatformOutboundSmsTransport`. Conversation history for that send is the Core row.
- Historical hosted transcript reads remain until those rows are imported. The staff Inbox reads Core.
- Core still contains Twilio webhook routes and Twilio API leftovers used by the current hosted overlay. Standalone Core does not advertise SMS. Extraction of those leftovers is still open.
- Providers that cannot accept an external idempotency key still receive the application key. The application does not mint a new key for a retry. An unknown outcome is not resent automatically.
