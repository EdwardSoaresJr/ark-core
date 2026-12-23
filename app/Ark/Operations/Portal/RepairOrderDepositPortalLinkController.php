<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Messaging\DepositPortalLinkContext;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class RepairOrderDepositPortalLinkController
{
    public function __invoke(
        RepairOrder $repairOrder,
        DepositPortalLinkContext $depositLink,
    ): JsonResponse {
        $repairOrder->loadMissing('customer');

        try {
            $context = $depositLink->copyForRequestedDeposit($repairOrder);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'url' => $context['url'],
            'amount_display' => $context['amount_display'],
        ]);
    }
}
