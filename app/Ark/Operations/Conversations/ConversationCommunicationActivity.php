<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single activity clock for a canonical Conversation.
 * Only real communication events may advance last_communication_at — never admin stamps or hub ensure.
 * Updates are atomic and monotonic (never move backward under concurrency / out-of-order events).
 */
final class ConversationCommunicationActivity
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
    ) {}

    public function touch(Conversation $conversation, Carbon|string|null $occurredAt = null): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $authority = $this->canonical->resolve($conversation);
        $at = $occurredAt instanceof Carbon
            ? $occurredAt
            : ($occurredAt !== null ? Carbon::parse($occurredAt) : now());

        DB::table('conversations')
            ->where('id', $authority->id)
            ->where(function ($query) use ($at): void {
                $query->whereNull('last_communication_at')
                    ->orWhere('last_communication_at', '<', $at);
            })
            ->update(['last_communication_at' => $at]);
    }

    /**
     * When adopting an endpoint onto a hub, preserve the endpoint's historical activity
     * on the canonical clock without inventing newer activity.
     */
    public function preserveFrom(Conversation $authority, Conversation $storage): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $canonical = $this->canonical->resolve($authority);
        $at = $storage->last_communication_at;

        if ($at === null) {
            $latestMessage = $storage->messages()->orderByDesc('occurred_at')->orderByDesc('id')->value('occurred_at');
            $at = $latestMessage !== null ? Carbon::parse($latestMessage) : null;
        }

        if ($at === null) {
            return;
        }

        $this->touch($canonical, $at);
    }
}
