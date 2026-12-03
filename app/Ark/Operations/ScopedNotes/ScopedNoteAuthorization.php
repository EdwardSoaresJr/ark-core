<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;

final class ScopedNoteAuthorization
{
    public function canWrite(?User $user, ScopedNoteScope $scope): bool
    {
        if ($user === null || ! $user->isActive()) {
            return false;
        }

        return match ($scope) {
            ScopedNoteScope::Customer => $user->can(ArkCapability::CustomersManage->value)
                || $user->can(ArkCapability::RepairOrdersManage->value),
            ScopedNoteScope::Vehicle => $user->can(ArkCapability::VehiclesManage->value)
                || $user->can(ArkCapability::CustomersManage->value)
                || $user->can(ArkCapability::RepairOrdersManage->value),
            ScopedNoteScope::RepairOrder => $user->can(ArkCapability::RepairOrdersManage->value),
            ScopedNoteScope::Organization, ScopedNoteScope::Person => $user->can(ArkCapability::DirectoryManage->value),
        };
    }

    public function canRead(?User $user, ScopedNoteScope $scope): bool
    {
        if ($this->canWrite($user, $scope)) {
            return true;
        }

        return $user !== null
            && $user->isActive()
            && in_array($scope, [ScopedNoteScope::Customer, ScopedNoteScope::Vehicle, ScopedNoteScope::RepairOrder], true)
            && $user->can(ArkCapability::RepairOrdersView->value);
    }
}
