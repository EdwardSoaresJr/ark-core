<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Payments\Capture\IntegratedPaymentConfirmedAt;
use Illuminate\Support\Facades\Log;

final class ApplyPaymentGatewayCaptureResultAction
{
    public function __construct(
        private readonly CompleteSquarePaymentAction $completePayment,
        private readonly CompleteSquareDepositAction $completeDeposit,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function apply(PaymentGatewayAttempt $attempt, array $payload): PaymentGatewayAttempt
    {
        $status = strtolower((string) ($payload['status'] ?? ''));
        $providerPaymentId = trim((string) ($payload['provider_payment_id'] ?? ''));
        $amountCents = (int) ($payload['amount_cents'] ?? $attempt->amount_cents);
        $reason = is_string($payload['reason_code'] ?? null) ? (string) $payload['reason_code'] : null;
        $message = is_string($payload['message'] ?? null) ? (string) $payload['message'] : $reason;
        $refs = is_array($payload['provider_refs'] ?? null) ? $payload['provider_refs'] : [];
        $checkoutId = isset($refs['terminal_checkout_id']) ? (string) $refs['terminal_checkout_id'] : null;

        if ($checkoutId !== null && $checkoutId !== '' && $attempt->square_checkout_id === null) {
            $attempt->forceFill(['square_checkout_id' => $checkoutId])->save();
            $attempt = $attempt->refresh();
        }

        return match ($status) {
            'succeeded' => $this->succeed($attempt, $providerPaymentId, $amountCents, $payload),
            'failed' => $this->fail($attempt, $message ?? 'Card capture failed.'),
            'cancelled', 'canceled' => $this->cancel($attempt, $message ?? 'Card capture canceled.'),
            default => $attempt->refresh(),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function succeed(
        PaymentGatewayAttempt $attempt,
        string $providerPaymentId,
        int $amountCents,
        array $payload,
    ): PaymentGatewayAttempt {
        if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $attempt;
        }

        if ($providerPaymentId === '') {
            Log::warning('ark_payments.capture.succeeded_without_provider_id', [
                'attempt_id' => $attempt->id,
            ]);

            return $attempt;
        }

        if ($amountCents !== $attempt->amount_cents) {
            Log::warning('ark_payments.capture.amount_mismatch', [
                'attempt_id' => $attempt->id,
                'expected_cents' => $attempt->amount_cents,
                'reported_cents' => $amountCents,
            ]);

            return $attempt;
        }

        $recordedAt = IntegratedPaymentConfirmedAt::fromVerifiedResult($payload);
        $completer = $attempt->collectsDeposit()
            ? $this->completeDeposit
            : $this->completePayment;

        return $completer->execute(
            $attempt,
            $providerPaymentId,
            $amountCents,
            recordedAt: $recordedAt,
            provider: is_string($payload['provider'] ?? null) ? (string) $payload['provider'] : null,
            providerRefs: is_array($payload['provider_refs'] ?? null) ? $payload['provider_refs'] : [],
        );
    }

    private function fail(PaymentGatewayAttempt $attempt, string $reason): PaymentGatewayAttempt
    {
        if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $attempt;
        }

        if ($attempt->status->isTerminal()) {
            return $attempt;
        }

        $attempt->forceFill([
            'status' => PaymentGatewayAttemptStatus::Failed,
            'failure_reason' => $reason,
            'completed_at' => now(),
        ])->save();

        return $attempt->refresh();
    }

    private function cancel(PaymentGatewayAttempt $attempt, string $reason): PaymentGatewayAttempt
    {
        if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $attempt;
        }

        if ($attempt->status->isTerminal()) {
            return $attempt;
        }

        $attempt->forceFill([
            'status' => PaymentGatewayAttemptStatus::Canceled,
            'failure_reason' => $reason,
            'completed_at' => now(),
        ])->save();

        return $attempt->refresh();
    }
}
