<?php

namespace App\Ark\Runtime\Authorization;

use App\Models\User;

/**
 * Catalog browse, create, manage, and money authority for canned jobs.
 *
 * Repair-order apply stays on repair_orders.manage. RO discounts stay on
 * pricing.override. PricingAuthority is not catalog money authority.
 */
final class CannedJobCatalogAccess
{
    public static function canBrowse(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->can(ArkCapability::RepairOrdersManage->value)
            || $user->can(ArkCapability::CannedJobsCreate->value)
            || $user->can(ArkCapability::CannedJobsManage->value)
            || $user->can(ArkCapability::CannedJobsPricing->value);
    }

    public static function canCreate(?User $user): bool
    {
        return $user?->can(ArkCapability::CannedJobsCreate->value) === true;
    }

    public static function canManage(?User $user): bool
    {
        return $user?->can(ArkCapability::CannedJobsManage->value) === true;
    }

    public static function canPrice(?User $user): bool
    {
        return $user?->can(ArkCapability::CannedJobsPricing->value) === true;
    }

    public static function requiresCreateReview(?User $user): bool
    {
        return self::canCreate($user) && ! self::canManage($user);
    }

    public static function browseMiddleware(): string
    {
        return implode('|', [
            ArkCapability::RepairOrdersManage->value,
            ArkCapability::CannedJobsCreate->value,
            ArkCapability::CannedJobsManage->value,
            ArkCapability::CannedJobsPricing->value,
        ]);
    }
}
