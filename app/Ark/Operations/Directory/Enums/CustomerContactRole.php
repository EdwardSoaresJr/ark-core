<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Enums;

enum CustomerContactRole: string
{
    case Primary = 'primary';
    case RepairAuthorization = 'repair_authorization';
    case Scheduling = 'scheduling';
    case BillingAp = 'billing_ap';
    case AccountAdmin = 'account_admin';
    case Driver = 'driver';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'Primary',
            self::RepairAuthorization => 'Repair authorization',
            self::Scheduling => 'Scheduling / dispatch',
            self::BillingAp => 'Billing / AP',
            self::AccountAdmin => 'Fleet / account admin',
            self::Driver => 'Driver',
        };
    }

    /**
     * Account-level roles. Drivers belong on a vehicle (or a visit override), not as a global account default.
     */
    public function isAccountScoped(): bool
    {
        return $this !== self::Driver;
    }

    public function isVehicleScoped(): bool
    {
        return $this === self::Driver;
    }

    /**
     * Contact role never grants portal access or financial liability by itself.
     */
    public function grantsPortalAccess(): bool
    {
        return false;
    }

    public function grantsFinancialLiability(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
