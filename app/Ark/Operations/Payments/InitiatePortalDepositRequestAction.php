<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Platform\Payments\ManagedPaymentsGate;
use Illuminate\Support\Str;

final class InitiatePortalDepositRequestAction
{
    public function __construct(
        private readonly CardPresentCaptureProjection $capture,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    public function execute(
        RepairOrder $repairOrder,
        CustomerDocumentAccessToken $accessToken,
    ): PaymentGatewayAttempt {
        abort_unless($this->capture->portalPayEnabled(), 422, 'Online deposits are not enabled.');
        abort_unless($accessToken->isDepositRequest(), 422, 'This pay link is not a deposit request.');
        abort_unless((int) $accessToken->amount_cents > 0, 422, 'Deposit amount must be greater than zero.');
        abort_unless($accessToken->repair_order_id === $repairOrder->id, 422, 'Deposit request does not match this repair order.');

        $repairOrder = $repairOrder->fresh();
        $repairOrder->loadMissing('customer');
        $repairOrder->ensureOpenForEditing();

        abort_if($repairOrder->isTerminal(), 422, 'Deposits cannot be collected on closed repair orders.');

        $managed = ManagedPaymentsGate::platformCapture();
        $idempotencyKey = (string) Str::uuid();
        $amountCents = (int) $accessToken->amount_cents;

        return $this->reservation->transaction(function () use ($repairOrder, $accessToken, $managed, $idempotencyKey, $amountCents): PaymentGatewayAttempt {
            $this->reservation->lock($repairOrder);
            $repairOrder = $repairOrder->fresh() ?? $repairOrder;
            try {
                $resumed = $this->reservation->resumePendingPortalAttempt(
                    $repairOrder,
                    $accessToken,
                    $amountCents,
                    PaymentCaptureSurface::PortalDepositRequest,
                );
                if ($resumed !== null) {
                    return $resumed;
                }
                $this->reservation->assertAvailable($repairOrder, $amountCents, 'deposit');
            } catch (\RuntimeException $exception) {
                abort(422, $exception->getMessage());
            }

            return PaymentGatewayAttempt::query()->create([
                'repair_order_id' => $repairOrder->id,
                'customer_id' => $repairOrder->customer_id,
                'financial_document_id' => null,
                'gateway' => $managed ? PaymentGateway::Managed : PaymentGateway::Square,
                'capture_surface' => PaymentCaptureSurface::PortalDepositRequest,
                'amount_cents' => $amountCents,
                'currency' => 'USD',
                'public_id' => $idempotencyKey,
                'idempotency_key' => $idempotencyKey,
                'status' => PaymentGatewayAttemptStatus::Pending,
                'submission_state' => 'initiated',
                'initiated_by' => null,
                'customer_access_token_id' => $accessToken->id,
                'initiated_at' => now(),
            ]);
        });
    }
}
