<?php

namespace App\Ark\Operations\Messaging\Messenger;

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationMessage;
use Illuminate\Support\Carbon;

/**
 * Standard Messenger messaging window: human replies within 24 hours of the
 * customer's last inbound message. Policy tags are not generic reopen switches.
 * Human Agent (7-day) is prepared separately and stays gated until Meta approval.
 */
final class MessengerResponseWindow
{
    public const HOURS = 24;

    public const HUMAN_AGENT_DAYS = 7;

    public function latestInboundAt(Conversation $conversation): ?Carbon
    {
        $occurredAt = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('channel', OperationalCommunicationChannel::Messenger)
            ->where('direction', OperationalCommunicationDirection::Inbound)
            ->whereNull('deleted_at')
            ->max('occurred_at');

        return $occurredAt !== null ? Carbon::parse((string) $occurredAt) : null;
    }

    public function isOpen(Conversation $conversation, ?Carbon $now = null): bool
    {
        $latest = $this->latestInboundAt($conversation);
        if ($latest === null) {
            return false;
        }

        $now ??= now();

        return $latest->copy()->addHours(self::HOURS)->greaterThan($now);
    }

    /**
     * Meta Human Agent eligibility window (7 days). Callers must still enforce
     * human-only sends and the separate App Review gate.
     */
    public function isHumanAgentOpen(Conversation $conversation, ?Carbon $now = null): bool
    {
        $latest = $this->latestInboundAt($conversation);
        if ($latest === null) {
            return false;
        }

        $now ??= now();

        return $latest->copy()->addDays(self::HUMAN_AGENT_DAYS)->greaterThan($now)
            && ! $this->isOpen($conversation, $now);
    }

    public function closesAt(Conversation $conversation): ?Carbon
    {
        $latest = $this->latestInboundAt($conversation);

        return $latest?->copy()->addHours(self::HOURS);
    }
}
