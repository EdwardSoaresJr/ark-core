# Provider integration guide

How to add a provider for an existing communications channel. Product split remains [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md). Architecture: [inbox-omnichannel-architecture.md](inbox-omnichannel-architecture.md).

## What a provider is

A channel is the communication kind: SMS, email, phone, Messenger. A provider is the account or transport that carries that channel.

The Inbox discovers providers through `CommunicationChannelRegistry`. Delivery uses `CommunicationsDeliveryResolver`. The resolver selects the last configured provider whose bound implementation can actually deliver. Channel adapters do not send.

## Required contract

| Channel | Implementation |
| --- | --- |
| SMS | `OutboundSmsTransport` |
| Email | `ConversationEmailReplySender` |
| Messenger | `OutboundMessengerTransport` |
| Phone | `TelephonyProvider` for parse and build. Do not invent outbound dial if the provider cannot place calls. |

Registration:

```php
$registry->registerProvider($provider, $implementation);
```

`$provider->configured()` is not enough. The bound implementation must also be able to deliver.

## Send path

1. Persist the local communication and a stable idempotency key.
2. Call the selected implementation with that key.
3. Update delivery state from the provider result.
4. Leave pending or unknown outcomes unsent on automatic retry.
5. Record the result on the existing conversation. Do not add provider-specific Inbox branches.

## Proof

A provider is integrated only when a test registers it, resolves it for a configured installation, sends or completes the supported lifecycle through the normal application service, persists the communication, updates delivery state, and shows it in the existing Inbox.

## Credentials

Keep provider credentials, webhooks, and retries in the provider adapter. Do not log secrets. Standalone Core customer email uses installation SMTP or sendmail only.
