# Channel integration guide

How a new communication channel differs from adding a provider to an existing channel. Existing resolve, record, and activity rules remain in [channel-extensibility-contracts-2026-12.md](channel-extensibility-contracts-2026-12.md).

## Adding a provider

Reuse the channel's identity, recording, Inbox presentation, and capability port. Bind a new implementation and prove delivery through `CommunicationsDeliveryResolver`.

## Adding a channel

A new channel needs all of the following:

1. A stable channel id and `CommunicationChannelAdapter` with honest capabilities.
2. Identity resolution on `ConversationResolver` for that endpoint kind.
3. Recording on `ConversationRecorder` onto the canonical conversation.
4. Inbox list, thread, and composer presentation that does not invent a second list identity.
5. A capability-specific send or lifecycle contract if the channel can dispatch.
6. Readiness through `CommunicationsDeliveryResolver`, not a provider-specific UI check.
7. Tests for registration, identity, recording, presentation, and any supported send lifecycle.

Do not add `send()` to `CommunicationChannelAdapter` to make a new channel work. Keep dispatch on the capability port for that channel.

## Unsupported generalizations

Voice providers that can parse callbacks and build responses are not automatically outbound dialers. Email providers that cannot send Cc, Bcc, or attachments must not be advertised as supporting those fields.
