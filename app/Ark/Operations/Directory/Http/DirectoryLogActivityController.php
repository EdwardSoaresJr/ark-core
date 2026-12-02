<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Communications\OperationalCommunicationStoreController;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Log an activity with a directory person or organization from their correspondence page. It is the same
 * repair order log every other entry uses (nothing is sent), so it delegates to that controller with the
 * organization_id / person_id / repair_order_id context.
 */
final class DirectoryLogActivityController
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can(ArkCapability::RepairOrdersManage->value), 403);

        $data = $request->validate([
            'repair_order_id' => ['required', 'integer', 'exists:repair_orders,id'],
            'organization_id' => ['nullable', 'integer', 'required_without:person_id'],
            'person_id' => ['nullable', 'integer', 'required_without:organization_id'],
        ]);

        $repairOrder = RepairOrder::query()->findOrFail((int) $data['repair_order_id']);
        $request->merge(['communication_type' => 'advisor_note']);

        return app()->call([app(OperationalCommunicationStoreController::class), '__invoke'], [
            'request' => $request,
            'repairOrder' => $repairOrder,
        ]);
    }
}
