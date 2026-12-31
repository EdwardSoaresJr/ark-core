<?php

namespace App\Ark\Operations\Payments;

final class CompletePortalKeyedPaymentAction
{
    public function __construct(
        private readonly RequestPlatformPaymentCaptureAction $platformCapture,
    ) {}

    public function execute(PaymentGatewayAttempt $attempt, string $sourceId): PaymentGatewayAttempt
    {
        abort_if($sourceId === '', 422, 'A card token is required.');

        abort_unless(
            in_array($attempt->capture_surface, [
                PaymentCaptureSurface::Portal,
                PaymentCaptureSurface::PortalEstimateDeposit,
                PaymentCaptureSurface::PortalDepositRequest,
            ], true),
            422,
            'This payment attempt does not accept keyed card capture.',
        );

        if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $attempt;
        }

        $locked = \Illuminate\Support\Facades\DB::transaction(function () use ($attempt): PaymentGatewayAttempt {
            $fresh = PaymentGatewayAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->status === PaymentGatewayAttemptStatus::Pending, 422, 'This payment attempt is no longer open.');
            abort_if($fresh->recovered_at !== null, 422, 'This payment attempt was recovered and cannot be submitted.');

            $fresh->forceFill([
                'submitted_at' => $fresh->submitted_at ?? now(),
                'submission_state' => 'submitted',
            ])->save();

            return $fresh->refresh();
        });

        return $this->platformCapture->execute($locked, $sourceId);
    }
}
