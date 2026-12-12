<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\NotifyRepairOrderFinancialChange;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Financial\SettleRepairOrderCaptureRefundAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RepairOrderCaptureRefundController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderLedgerEntry $entry,
        SettleRepairOrderCaptureRefundAction $settle,
        EstimateTotalsCalculator $totalsCalculator,
        NotifyRepairOrderFinancialChange $notifyFinancialChange,
    ): RedirectResponse {
        $repairOrder->ensureOpenForEditing();

        if ((int) $entry->repair_order_id !== (int) $repairOrder->id) {
            abort(404);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'reference' => ['nullable', 'string', 'max:255'],
            'refund_operation_id' => ['required', 'uuid'],
        ]);

        $amountCents = $totalsCalculator->unitPriceCents($data['amount']);

        $result = $settle->execute(
            $entry,
            $amountCents,
            $request->user(),
            filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
            (string) $data['refund_operation_id'],
        );

        $notifyFinancialChange->notify(
            $repairOrder->fresh(),
            reason: $result['replayed'] ? 'processor_refund_replayed' : 'processor_refund_recorded',
            actor: $request->user(),
        );

        return redirect()
            ->back()
            ->with(
                'status',
                $result['replayed']
                    ? 'Processor refund was already recorded.'
                    : 'Processor refund settled and recorded on the ledger.',
            );
    }
}
