<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\JsonResponse;

final class RepairOrderPaymentBalanceController
{
    public function __invoke(
        RepairOrder $repairOrder,
        RepairOrderCollectionReservation $reservation,
        BalanceDueCalculator $balanceDue,
    ): JsonResponse {
        $repairOrder = $repairOrder->fresh() ?? $repairOrder;
        $balance = $balanceDue->forRepairOrder($repairOrder);
        $kind = $balance->hasIssuedInvoice
            ? PaymentCaptureContextKind::Payment
            : PaymentCaptureContextKind::Deposit;
        $collectibleCents = $reservation->availableCents($repairOrder, $kind);

        return response()->json([
            'collectible_cents' => $collectibleCents,
            'collectible_decimal' => number_format($collectibleCents / 100, 2, '.', ''),
            'balance_due_cents' => max(0, $balance->balanceDueCents),
            'estimate_version' => (int) $repairOrder->estimate_version,
            'paid_in_full' => $balance->hasIssuedInvoice && $balance->balanceDueCents < 1,
        ]);
    }
}
