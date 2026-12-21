<?php

namespace App\Ark\Platform\Communications;

use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use RuntimeException;

/**
 * Outbound SMS port for a shop whose authorized send path is the managed platform client.
 * Selection belongs to CommunicationsDeliveryResolver; this class only carries the request.
 */
final class PlatformOutboundSmsTransport implements OutboundSmsTransport
{
    public function __construct(
        private readonly ArkCommunicationsClient $client,
    ) {}

    public function isConfigured(): bool
    {
        return ManagedCommunicationsGate::platformSend();
    }

    /**
     * @param  list<string>  $mediaUrls
     * @param  list<array{type: string, id: string}>  $context
     */
    public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Outbound SMS is not configured.');
        }

        $idempotencyKey = '';
        foreach ($context as $item) {
            if (($item['type'] ?? '') === 'idempotency_key' && is_string($item['id'] ?? null) && $item['id'] !== '') {
                $idempotencyKey = $item['id'];
                break;
            }
        }

        if ($idempotencyKey === '') {
            throw new RuntimeException('Outbound SMS requires a stable idempotency key.');
        }

        $result = $this->client->sendConversationMessage(
            toPhone: $toPhone,
            body: $body,
            idempotencyKey: $idempotencyKey,
            mediaUrls: $mediaUrls,
            context: $context,
        );

        if (! ($result['ok'] ?? false)) {
            throw new RuntimeException((string) ($result['message'] ?? 'Message could not be sent.'));
        }

        $messageId = trim((string) ($result['provider_message_id'] ?? $result['message_id'] ?? ''));
        if ($messageId === '') {
            throw new RuntimeException('Message could not be sent.');
        }

        return new OutboundSmsResult($messageId, (string) ($result['status'] ?? 'queued'));
    }
}
