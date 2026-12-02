<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationContactSurface;

enum OperationalCommunicationChannel: string
{
    case Phone = 'phone';
    case Sms = 'sms';
    case Email = 'email';
    case Messenger = 'messenger';
    case InPerson = 'in_person';
    case Internal = 'internal';
    case Website = 'website';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Phone',
            self::Sms => 'SMS',
            self::Email => 'Email',
            self::Messenger => 'Messenger',
            self::InPerson => 'In person',
            self::Internal => 'Internal',
            self::Website => 'Website',
        };
    }

    public function inboundQueueContactSurface(): ?ConversationContactSurface
    {
        return $this->inboundQueueContactSurfaces()[0] ?? null;
    }

    /**
     * Surfaces that may hold inbound messages for this channel.
     * SMS may live on a phone-keyed row or the customer hub.
     *
     * @return list<ConversationContactSurface>
     */
    public function inboundQueueContactSurfaces(): array
    {
        return match ($this) {
            self::Sms => [
                ConversationContactSurface::Phone,
                ConversationContactSurface::Customer,
            ],
            self::Messenger => [ConversationContactSurface::Messenger],
            default => [],
        };
    }

    public function supportsInboundQueue(): bool
    {
        return $this->inboundQueueContactSurfaces() !== [];
    }

    /**
     * @return list<self>
     */
    public static function inboundQueueCandidates(): array
    {
        return [
            self::Sms,
            self::Messenger,
        ];
    }
}
