<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Routing;

use App\Ark\Operations\Directory\Enums\CustomerContactRole;

/**
 * What a customer-facing message is for. Each purpose prefers one contact role before falling back to Primary.
 *
 * Pickup and RepairUpdate are routing purposes only: Core has no pickup or repair-update sender today, so these
 * exist for Core senders added later and for private extensions that resolve a recipient themselves.
 */
enum RoutingPurpose: string
{
    case Estimate = 'estimate';
    case Invoice = 'invoice';
    case Appointment = 'appointment';
    case Pickup = 'pickup';
    case RepairUpdate = 'repair_update';
    case AccountsReceivable = 'accounts_receivable';

    public function preferredRole(): CustomerContactRole
    {
        return match ($this) {
            self::Estimate, self::RepairUpdate => CustomerContactRole::RepairAuthorization,
            self::Invoice, self::AccountsReceivable => CustomerContactRole::BillingAp,
            self::Appointment => CustomerContactRole::Scheduling,
            self::Pickup => CustomerContactRole::Driver,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Estimate => 'estimate',
            self::Invoice => 'invoice',
            self::Appointment => 'appointment',
            self::Pickup => 'pickup',
            self::RepairUpdate => 'repair update',
            self::AccountsReceivable => 'statement',
        };
    }

    /** Statements belong to the account, not to one repair order, so they cannot be overridden per repair order. */
    public function allowsRepairOrderOverride(): bool
    {
        return $this !== self::AccountsReceivable;
    }

    /** @return list<self> */
    public static function repairOrderOverridable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $purpose): bool => $purpose->allowsRepairOrderOverride()));
    }
}
