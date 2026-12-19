<?php

namespace App\Ark\Installation\Mail;

/**
 * Reads unseen mailbox messages for standalone Core.
 * Hosted SaaS never binds an installation mailbox.
 */
interface InboundMailboxReader
{
    /**
     * @return list<array{uid: string, email: InboundConversationEmail}>
     */
    public function unread(): array;

    public function markSeen(string $uid): void;
}
