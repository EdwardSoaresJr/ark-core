<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use Brick\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalInvoicePayCompleteController
{
    public function __invoke(
        Request $request,
        string $token,
        PaymentGatewayAttempt $attempt,
        ResolveCustomerPayTokenAction $resolve,
        CompletePortalKeyedPaymentAction $complete,
        PaymentGatewayAttemptPresenter $presenter,
        CardPresentCaptureProjection $capture,
        BalanceDueCalculator $balanceDue,
    ): JsonResponse {
        abort_unless($capture->portalPayEnabled(), 503);

        $accessToken = $resolve->execute($token);

        abort_unless($accessToken !== null, 404);
        abort_unless($attempt->customer_access_token_id === $accessToken->id, 404);

        $data = $request->validate([
            'source_id' => ['required', 'string', 'max:255'],
        ]);

        try {
            $attempt = $complete->execute($attempt, $data['source_id']);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'attempt' => $presenter->forAttempt($attempt->fresh()),
            ], 422);
        }

        $presented = $presenter->forAttempt($attempt);
        $balance = $balanceDue->forRepairOrder($attempt->repairOrder()->firstOrFail());
        $receiptReady = $attempt->ledger_entry_id !== null
            && $attempt->status === PaymentGatewayAttemptStatus::Completed;

        return response()->json([
            'attempt' => $presented,
            'message' => sprintf(
                'Thank you - we received your %s payment.',
                $presented['amount'],
            ),
            'balance_due_display' => Money::ofMinor(max(0, $balance->balanceDueCents), 'USD')->formatTo('en_US'),
            'paid' => $balance->balanceDueCents <= 0,
            'receipt_url' => $receiptReady
                ? route('portal.invoice-pay.receipt', ['token' => $token])
                : null,
        ]);
    }
}
