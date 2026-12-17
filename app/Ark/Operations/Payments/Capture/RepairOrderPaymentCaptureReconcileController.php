<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RepairOrderPaymentCaptureReconcileController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        PaymentCaptureAttempt $attempt,
        ReconcileRepairOrderCaptureAction $reconcile,
    ): RedirectResponse {
        abort_unless(
            $request->user()?->can(ArkCapability::RepairOrdersCloseout->value)
                || $request->user()?->can(ArkCapability::FinancialManage->value),
            403,
        );
        abort_unless((int) $attempt->repair_order_id === (int) $repairOrder->id, 404);

        $data = $request->validate([
            'disposition' => ['nullable', 'string', Rule::in(['keep_credit', 'refund'])],
        ]);

        if (($data['disposition'] ?? null) !== null) {
            abort_unless($request->user()?->can(ArkCapability::FinancialManage->value), 403);
        }

        $updated = $reconcile->execute($attempt, $request->user(), $data);
        $message = match ($updated->status) {
            PaymentCaptureAttemptStatus::Succeeded => $updated->hasLedgerEntry()
                ? 'Confirmed card charge recorded once. No additional charge was made.'
                : 'Capture succeeded.',
            PaymentCaptureAttemptStatus::Failed, PaymentCaptureAttemptStatus::Cancelled => 'Processor confirmed no charge. The reservation was released.',
            default => 'Payment outcome is still unknown. Do not collect this amount again until reconciliation finishes.',
        };

        return back()->with('status', $message);
    }
}
