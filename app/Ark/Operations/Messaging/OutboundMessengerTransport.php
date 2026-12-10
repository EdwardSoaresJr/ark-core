<?php

namespace App\Ark\Operations\Messaging;

/**
 * Provider-neutral Messenger send port.
 * Core's implementation stays unconfigured; ARK Shop binds Graph delivery.
 */
interface OutboundMessengerTransport
{
    public function isConfigured(): bool;

    /**
     * @param  list<string>  $mediaUrls
     * @param  list<array{type: string, id: string}>  $context
     */
    public function send(
        string $pageId,
        string $psid,
        string $body,
        array $mediaUrls = [],
        array $context = [],
    ): OutboundMessengerResult;
}
