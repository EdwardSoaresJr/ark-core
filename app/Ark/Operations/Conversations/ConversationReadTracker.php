<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ConversationReadTracker
{
    public function markRead(Conversation $conversation, User $user, ?Carbon $through = null): ConversationRead
    {
        $through ??= now();
        $read = $this->writeRead($conversation, $user, $through);

        // The Inbox row is the customer discussion. Reading one endpoint reads the sibling
        // conversations that row groups, each through that conversation's own latest message.
        foreach ($this->discussionSiblings($conversation) as $sibling) {
            $latest = $sibling->messages()->max('occurred_at');
            $this->writeRead($sibling, $user, $latest ? Carbon::parse($latest) : $through);
        }

        return $read;
    }

    /**
     * Unread again from the customer's latest message: the read mark moves to just before it. With no customer
     * message there is nothing to be unread, so the mark is removed.
     */
    public function markUnread(Conversation $conversation, User $user): void
    {
        foreach ($this->discussionMembers($conversation) as $member) {
            $this->markConversationUnread($member, $user);
        }
    }

    public function unreadInboundCount(Conversation $conversation, User $user): int
    {
        $readThrough = ConversationRead::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->value('read_through_at');

        $query = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', OperationalCommunicationDirection::Inbound);

        if ($readThrough instanceof Carbon) {
            $query->where('occurred_at', '>', $readThrough);
        }

        return $query->count();
    }

    private function writeRead(Conversation $conversation, User $user, Carbon $through): ConversationRead
    {
        return ConversationRead::query()->updateOrCreate(
            [
                'conversation_id' => $conversation->id,
                'user_id' => $user->id,
            ],
            ['read_through_at' => $through],
        );
    }

    private function markConversationUnread(Conversation $conversation, User $user): void
    {
        $latestInbound = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', OperationalCommunicationDirection::Inbound)
            ->max('occurred_at');

        if ($latestInbound === null) {
            ConversationRead::query()
                ->where('conversation_id', $conversation->id)
                ->where('user_id', $user->id)
                ->delete();

            return;
        }

        $this->writeRead($conversation, $user, Carbon::parse($latestInbound)->subSecond());
    }

    /**
     * @return Collection<int, Conversation>
     */
    private function discussionMembers(Conversation $conversation): Collection
    {
        $customerId = $conversation->customer_id !== null ? (int) $conversation->customer_id : null;

        if ($customerId === null) {
            $linked = ConversationLink::query()
                ->where('conversation_id', $conversation->id)
                ->where('linkable_type', (new \App\Ark\Operations\Customers\Customer)->getMorphClass())
                ->value('linkable_id');
            $customerId = $linked !== null ? (int) $linked : null;
        }

        if ($customerId === null || $customerId < 1) {
            return collect([$conversation]);
        }

        $ids = Conversation::query()
            ->where('customer_id', $customerId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);

        $linkedIds = ConversationLink::query()
            ->where('linkable_type', (new \App\Ark\Operations\Customers\Customer)->getMorphClass())
            ->where('linkable_id', $customerId)
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id);

        $ids = $ids->merge($linkedIds)->push((int) $conversation->id)->unique()->values();

        return Conversation::query()->whereIn('id', $ids->all())->get();
    }

    /**
     * @return Collection<int, Conversation>
     */
    private function discussionSiblings(Conversation $conversation): Collection
    {
        return $this->discussionMembers($conversation)
            ->reject(fn (Conversation $member): bool => (int) $member->id === (int) $conversation->id)
            ->values();
    }
}
