<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Routing;

use App\Ark\Operations\Directory\Enums\CustomerContactRole;

/** What a customer-facing message is for. Each purpose prefers one contact role before falling back to Primary. */
enum RoutingPurpose: string
{
    case Estimate = 'estimate';
    case Invoice = 'invoice';
    case Appointment = 'appointment';
    case AccountsReceivable = 'accounts_receivable';

    public function preferredRole(): CustomerContactRole
    {
        return match ($this) {
            self::Estimate => CustomerContactRole::RepairAuthorization,
            self::Invoice, self::AccountsReceivable => CustomerContactRole::BillingAp,
            self::Appointment => CustomerContactRole::Scheduling,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Estimate => 'estimate',
            self::Invoice => 'invoice',
            self::Appointment => 'appointment',
            self::AccountsReceivable => 'statement',
        };
    }
}
