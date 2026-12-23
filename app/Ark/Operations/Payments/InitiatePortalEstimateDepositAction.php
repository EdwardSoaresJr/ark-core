<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimatePaymentEligibility;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Platform\Payments\ManagedPaymentsGate;
use Brick\Money\Money;
use Illuminate\Support\Str;
use RuntimeException;

final class InitiatePortalEstimateDepositAction
{
    public function __construct(
        private readonly CardPresentCaptureProjection $capture,
        private readonly PortalEstimatePaymentEligibility $eligibility,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    public function execute(
        RepairOrder $repairOrder,
        EstimateAccessToken $accessToken,
        ApprovalEvent $approval,
        ?int $requestedAmountCents = null,
    ): PaymentGatewayAttempt {
        abort_unless($this->capture->portalPayEnabled(), 422, 'Online payments are not available for this shop. Contact the shop to pay.');

        $repairOrder = $repairOrder->fresh();
        $repairOrder->loadMissing('customer');
        $repairOrder->ensureOpenForEditing();

        abort_unless($approval->visit_id === $repairOrder->id, 422, 'Authorization does not match this repair order.');
        abort_unless($approval->source === ApprovalSource::Portal, 422, 'Authorization does not match this repair order.');
        abort_if($approval->approved_amount_cents <= 0, 422, 'There is no approved amount to collect.');

        $managed = ManagedPaymentsGate::platformCapture();
        $idempotencyKey = (string) Str::uuid();

        return $this->reservation->transaction(function () use ($repairOrder, $accessToken, $approval, $managed, $idempotencyKey, $requestedAmountCents): PaymentGatewayAttempt {
            $this->reservation->lock($repairOrder);
            $this->reservation->releaseExpiredPortalEstimateAttempts($repairOrder);
            $repairOrder = $repairOrder->fresh() ?? $repairOrder;
            $pending = $this->reservation->resumePendingEstimateAttempt(
                $repairOrder,
                $accessToken,
                (int) (PaymentGatewayAttempt::query()
                    ->where('repair_order_id', $repairOrder->id)
                    ->where('estimate_access_token_id', $accessToken->id)
                    ->where('capture_surface', PaymentCaptureSurface::PortalEstimateDeposit)
                    ->where('status', PaymentGatewayAttemptStatus::Pending)
                    ->orderByDesc('id')
                    ->value('amount_cents') ?? 0),
                PaymentCaptureSurface::PortalEstimateDeposit,
            );
            if ($pending instanceof PaymentGatewayAttempt) {
                return $pending;
            }

            $state = $this->eligibility->forRepairOrder($repairOrder, $approval->approved_amount_cents, $accessToken->id);
            $maxChargeCents = (int) $state['charge_cents'];

            abort_if($maxChargeCents <= 0, 422, $state['blocking_message'] ?? 'This approved estimate has no remaining collectible balance.');

            $depositAmountCents = $requestedAmountCents ?? $maxChargeCents;
            abort_if($depositAmountCents < 1, 422, 'Enter a payment amount greater than zero.');
            abort_if(
                $depositAmountCents > $maxChargeCents,
                422,
                'Enter an amount up to '.Money::ofMinor($maxChargeCents, 'USD')->formatTo('en_US').'.',
            );

            try {
                $this->reservation->assertAvailable($repairOrder, $depositAmountCents, 'deposit');
            } catch (RuntimeException $exception) {
                abort(422, $this->customerMessage($exception->getMessage(), $state));
            }

            return PaymentGatewayAttempt::query()->create([
                'repair_order_id' => $repairOrder->id,
                'customer_id' => $repairOrder->customer_id,
                'financial_document_id' => null,
                'gateway' => $managed ? PaymentGateway::Managed : PaymentGateway::Square,
                'capture_surface' => PaymentCaptureSurface::PortalEstimateDeposit,
                'amount_cents' => $depositAmountCents,
                'currency' => 'USD',
                'public_id' => $idempotencyKey,
                'idempotency_key' => $idempotencyKey,
                'status' => PaymentGatewayAttemptStatus::Pending,
                'initiated_by' => null,
                'estimate_access_token_id' => $accessToken->id,
                'initiated_at' => now(),
            ]);
        });
    }

    public function resolveApproval(RepairOrder $repairOrder, int $approvalId): ApprovalEvent
    {
        $approval = ApprovalEvent::query()
            ->whereKey($approvalId)
            ->where('visit_id', $repairOrder->id)
            ->where('source', ApprovalSource::Portal)
            ->first();

        if (! $approval instanceof ApprovalEvent) {
            throw new RuntimeException('Authorization could not be found.');
        }

        return $approval;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function customerMessage(string $message, array $state): string
    {
        if (str_contains($message, 'Nothing left to collect')) {
            return (string) ($state['blocking_message'] ?? 'This approved estimate has no remaining collectible balance.');
        }

        return $message;
    }
}
