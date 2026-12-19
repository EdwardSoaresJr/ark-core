<?php

namespace App\Ark\Installation\Mail;

use DateTimeInterface;

/**
 * Normalized inbound email for Core conversation recording.
 * Provider adapters fill this; they do not write Inbox records themselves.
 */
final class InboundConversationEmail
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<array{filename: string, mime: string, bytes: string}>  $attachments
     */
    public function __construct(
        public readonly string $from,
        public readonly ?string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly string $subject,
        public readonly string $body,
        public readonly ?string $messageId,
        public readonly ?string $inReplyTo,
        public readonly ?string $references,
        public readonly ?string $providerMessageId,
        public readonly ?DateTimeInterface $occurredAt,
        public readonly array $attachments = [],
        public readonly string $source = 'installation_imap',
    ) {}
}
