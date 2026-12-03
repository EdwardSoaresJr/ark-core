<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lazy body for the RO "Manage contacts" modal. Keeps contact-assignment and override queries off the
 * initial repair-order show path; fetched when staff open the modal (and again after a continuity refresh
 * while it stays open).
 */
final class RepairOrderContactsModalController
{
    public function __invoke(Request $request, RepairOrder $repairOrder): Response
    {
        $user = $request->user();
        abort_unless(
            (bool) $user?->can(ArkCapability::RepairOrdersManage->value)
            || (bool) $user?->can(ArkCapability::CustomersManage->value),
            403,
        );

        $canManageRo = (bool) $user?->can(ArkCapability::RepairOrdersManage->value);
        $canManageCustomer = (bool) $user?->can(ArkCapability::CustomersManage->value);
        $canUseDirectory = (bool) $user?->can(ArkCapability::DirectoryManage->value);

        return response()->view('operations.repair-orders.partials.contacts-modal-body', [
            'repairOrder' => $repairOrder,
            'canManageRo' => $canManageRo,
            'canManageCustomer' => $canManageCustomer,
            'canUseDirectory' => $canUseDirectory,
        ]);
    }
}
