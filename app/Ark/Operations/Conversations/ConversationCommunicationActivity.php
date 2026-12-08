<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Carbon;

/**
 * Single activity clock for a canonical Conversation.
 * Only real communication events may advance last_communication_at — never admin stamps or hub ensure.
 */
final class ConversationCommunicationActivity
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
    ) {}

    public function touch(Conversation $conversation, Carbon|string|null $occurredAt = null): void
    {
        if (! $this->canonical->enabled()) {
            return;
        }

        $authority = $this->canonical->resolve($conversation);
        $at = $occurredAt instanceof Carbon
            ? $occurredAt
            : ($occurredAt !== null ? Carbon::parse($occurredAt) : now());

        if ($authority->last_communication_at !== null
            && $authority->last_communication_at->gte($at)) {
            return;
        }

        // Save only the clock — does not bump posture_changed_at or updated_at intentionally
        // beyond Eloquent timestamps; activity column is the list authority.
        $authority->forceFill(['last_communication_at' => $at])->save();
    }
}
