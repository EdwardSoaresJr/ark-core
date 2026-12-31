<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RepairOrderPortalPaymentRecoveryController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RecoverUnsubmittedPortalPaymentAttemptAction $recover,
        PortalPaymentAttemptClassifier $classifier,
    ): RedirectResponse {
        $data = $request->validate([
            'attempt_id' => ['required', 'integer', 'min:1'],
            'recovery_evidence' => ['required', 'string', 'max:255'],
            'recovery_reason' => ['required', 'string', 'max:255'],
        ]);

        $attempt = PaymentGatewayAttempt::query()
            ->whereKey((int) $data['attempt_id'])
            ->where('repair_order_id', $repairOrder->id)
            ->firstOrFail();

        abort_unless($classifier->canReleaseWithConfirmation($attempt), 422, $classifier->classify($attempt)['reason']);

        try {
            $recover->execute(
                $attempt,
                true,
                false,
                $request->user(),
                $data['recovery_reason'],
                $data['recovery_evidence'],
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors(['attempt_id' => $exception->getMessage()]);
        }

        return back()->with('status', 'Released the unsubmitted portal reservation.');
    }
}
