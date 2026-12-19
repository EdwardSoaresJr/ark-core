<?php

namespace App\Ark\Operations\Communications;

/**
 * What a registered channel can do. The Inbox reads these flags instead of
 * hard-coding provider names.
 */
final class CommunicationChannelCapabilities
{
    public function __construct(
        public readonly bool $text = false,
        public readonly bool $attachments = false,
        public readonly bool $deliveryReceipts = false,
        public readonly bool $readReceipts = false,
        public readonly bool $calls = false,
        public readonly bool $recordings = false,
        public readonly bool $voicemail = false,
        public readonly bool $threading = false,
        public readonly bool $reply = false,
        public readonly bool $internalOnly = false,
    ) {}

    public function dispatchAllowed(): bool
    {
        return ! $this->internalOnly;
    }
}
