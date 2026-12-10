<?php

namespace App\Ark\Operations\Messaging\Messenger;

/**
 * Meta message tags. Ordinary Composer replies must not use policy tags.
 * HUMAN_AGENT is prepared for a separate Meta App Review; it stays disabled
 * until owner approval enables human-only eligibility.
 */
enum MetaMessengerMessageTag: string
{
    case ConfirmedEventUpdate = 'CONFIRMED_EVENT_UPDATE';
    case PostPurchaseUpdate = 'POST_PURCHASE_UPDATE';
    case AccountUpdate = 'ACCOUNT_UPDATE';
    case HumanAgent = 'HUMAN_AGENT';

    public function label(): string
    {
        return match ($this) {
            self::ConfirmedEventUpdate => 'Appointment / vehicle update',
            self::PostPurchaseUpdate => 'Post-service update',
            self::AccountUpdate => 'Account update',
            self::HumanAgent => 'Human agent follow-up',
        };
    }

    public function operationalHint(): string
    {
        return match ($this) {
            self::ConfirmedEventUpdate => 'Use for appointment reminders and confirmed pickup or drop-off updates.',
            self::PostPurchaseUpdate => 'Use after service is complete for status or invoice follow-up.',
            self::AccountUpdate => 'Use for account-level notices allowed by Meta policy.',
            self::HumanAgent => 'Human-typed support reply inside Meta’s Human Agent window. Not for automation.',
        };
    }

    public function isHumanAgent(): bool
    {
        return $this === self::HumanAgent;
    }
}
