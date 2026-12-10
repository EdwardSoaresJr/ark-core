<?php

namespace App\Ark\Operations\Messaging;

use RuntimeException;

final class NotConfiguredOutboundMessengerTransport implements OutboundMessengerTransport
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function send(
        string $pageId,
        string $psid,
        string $body,
        array $mediaUrls = [],
        array $context = [],
    ): OutboundMessengerResult {
        throw new RuntimeException('Messenger outbound is not configured.');
    }
}
