<?php

namespace App\Ark\Operations\Conversations;

enum ConversationStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Archived = 'archived';
    case Spam = 'spam';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Resolved => 'Resolved',
            self::Archived => 'Archived',
            self::Spam => 'Spam',
        };
    }

    /** Active Inbox folders (not Archive/Spam). */
    public function isActiveInbox(): bool
    {
        return $this === self::Open || $this === self::Resolved;
    }
}
