<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Platform\PlatformConnection;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InitiatePaymentCaptureAction
{
    public function __construct(
        private readonly ArkPaymentsClient $client,
        private readonly ApplyPaymentCaptureResultAction $applyResult,
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderDepositRecordingGuard $depositGuard,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    /**
     * @param  array{
     *     amount_cents: int,
     *     context_kind: PaymentCaptureContextKind,
     *     capture_method: PaymentCaptureMethod,
     *     device_ref?: ?string,
     *     source_token?: ?string,
     *     stub_scenario?: ?string,
     *     paid_on?: ?string,
     * }  $input
     * @return array{attempt: PaymentCaptureAttempt, cloud: array<string, mixed>, blocked?: string}
     */
    public function execute(RepairOrder $repairOrder, User $actor, array $input): array
    {
        $amountCents = (int) $input['amount_cents'];
        $contextKind = $input['context_kind'];
        $method = $input['capture_method'];

        $this->assertMayCapture($repairOrder, $amountCents, $contextKind);
        if ($method === PaymentCaptureMethod::Terminal) {
            $this->assertAvailableReader((string) ($input['device_ref'] ?? ''));
        }

        $blocking = $this->blockingAmbiguousAttempt($repairOrder, $amountCents);
        if ($blocking !== null) {
            throw ValidationException::withMessages([
                'capture' => 'A payment capture for this amount needs reconciliation before another card charge for the same amount. '.$blocking->public_id,
            ]);
        }

        $attempt = $this->reservation->transaction(function () use ($repairOrder, $actor, $amountCents, $contextKind, $method, $input) {
            $this->reservation->lock($repairOrder);
            $repairOrder = $repairOrder->fresh() ?? $repairOrder;
            $this->assertMayCapture($repairOrder, $amountCents, $contextKind);
            try {
                $this->reservation->assertAvailable($repairOrder, $amountCents, $contextKind);
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
            }

            $blocking = $this->blockingAmbiguousAttempt($repairOrder, $amountCents);
            if ($blocking !== null) {
                throw ValidationException::withMessages([
                    'capture' => 'A payment capture for this amount needs reconciliation before another card charge for the same amount. '.$blocking->public_id,
                ]);
            }

            $publicId = (string) Str::uuid();

            return PaymentCaptureAttempt::query()->create([
                'public_id' => $publicId,
                'repair_order_id' => $repairOrder->id,
                'customer_id' => $repairOrder->customer_id,
                'amount_cents' => $amountCents,
                'currency' => 'USD',
                'context_kind' => $contextKind,
                'capture_method' => $method,
                'status' => PaymentCaptureAttemptStatus::Pending,
                'idempotency_key' => 'core-'.$publicId,
                'device_ref' => $input['device_ref'] ?? null,
                'initiated_by' => $actor->id,
                'initiated_at' => now(),
                // Staff-selected payment dates never apply to live integrated captures.
                'paid_on' => null,
            ]);
        });

        $shopPublicId = (string) (PlatformConnection::current()->shopPublicId() ?? '');

        $body = [
            'idempotency_key' => $attempt->idempotency_key,
            'capture_attempt_public_id' => $attempt->public_id,
            'shop_public_id' => $shopPublicId,
            'amount_cents' => $attempt->amount_cents,
            'currency' => $attempt->currency,
            'capture_method' => $method->value,
            'reference' => $attempt->reference(),
            'context' => [
                'kind' => $contextKind->value,
                'repair_order_id' => (string) $repairOrder->id,
                'customer_id' => $repairOrder->customer_id ? (string) $repairOrder->customer_id : null,
            ],
        ];

        if ($method === PaymentCaptureMethod::Terminal) {
            $body['device_ref'] = (string) ($input['device_ref'] ?? '');
        }
        if ($method === PaymentCaptureMethod::Keyed) {
            $body['source_token'] = (string) ($input['source_token'] ?? '');
        }
        if (! empty($input['stub_scenario'])) {
            $body['stub_scenario'] = (string) $input['stub_scenario'];
        }
        if (in_array($input['processor'] ?? null, ['ark_pay', 'square'], true)) {
            $body['processor'] = (string) $input['processor'];
        }

        $response = $this->client->createCapture($body);

        if (CaptureOutcome::isUncertain($response)) {
            $attempt->status = PaymentCaptureAttemptStatus::ReconciliationRequired;
            $attempt->failure_reason = (string) ($response['reason_code'] ?? 'cloud_unavailable');
            $attempt->completed_at = null;
            $attempt->save();

            throw ValidationException::withMessages([
                'capture' => 'Card processing did not return a confirmed result. Do not charge this amount again until the payment is reconciled.',
            ]);
        }

        if (($response['reason_code'] ?? null) === 'entitlement_unavailable') {
            $attempt->status = PaymentCaptureAttemptStatus::Failed;
            $attempt->failure_reason = 'entitlement_unavailable';
            $attempt->completed_at = now();
            $attempt->save();

            throw ValidationException::withMessages([
                'capture' => 'Payment capture is not enabled for this shop. Use Record Payment for external payments.',
            ]);
        }

        $payload = is_array($response['body'] ?? null) ? $response['body'] : [];
        if (($response['ok'] ?? false) !== true && ! isset($payload['status'])) {
            if (CaptureOutcome::isDefinitiveFailure($response)) {
                $attempt->status = PaymentCaptureAttemptStatus::Failed;
                $attempt->failure_reason = (string) ($payload['reason_code'] ?? 'capture_rejected');
                $attempt->completed_at = now();
                $attempt->save();
            } else {
                $attempt->status = PaymentCaptureAttemptStatus::ReconciliationRequired;
                $attempt->failure_reason = (string) ($payload['reason_code'] ?? $response['reason_code'] ?? 'ambiguous_capture_response');
                $attempt->completed_at = null;
                $attempt->save();
            }

            throw ValidationException::withMessages([
                'capture' => CaptureOutcome::isDefinitiveFailure($response)
                    ? (string) ($payload['message'] ?? 'Payment capture was rejected.')
                    : 'Card processing did not return a confirmed result. Do not charge this amount again until the payment is reconciled.',
            ]);
        }

        $attempt = $this->applyResult->apply($attempt, $payload);

        return [
            'attempt' => $attempt,
            'cloud' => $payload,
        ];
    }

    public function refreshFromCloud(PaymentCaptureAttempt $attempt): PaymentCaptureAttempt
    {
        $response = $this->client->captureStatus($attempt->idempotency_key);

        if (($response['unavailable'] ?? false) === true || ($response['ok'] ?? false) !== true) {
            return $attempt;
        }

        return $this->applyResult->apply($attempt, $response['body']);
    }

    public function cancelFromCloud(PaymentCaptureAttempt $attempt): PaymentCaptureAttempt
    {
        if ($attempt->hasLedgerEntry() || ! $attempt->status->isOpen()) {
            return $attempt;
        }

        $response = $this->client->cancelCapture($attempt->idempotency_key);

        if (($response['unavailable'] ?? false) === true) {
            return $attempt;
        }

        $payload = $response['body'];
        if (! isset($payload['status'])) {
            $payload['status'] = PaymentCaptureAttemptStatus::Cancelled->value;
        }

        return $this->applyResult->apply($attempt, $payload);
    }

    private function assertMayCapture(RepairOrder $repairOrder, int $amountCents, PaymentCaptureContextKind $kind): void
    {
        abort_if($repairOrder->isTerminal(), 422, 'Cannot capture payment on a closed repair order.');
        abort_if($amountCents < 1, 422, 'Amount must be at least $0.01.');

        if ($kind === PaymentCaptureContextKind::Deposit) {
            $this->depositGuard->validateAmount($repairOrder, $amountCents);

            return;
        }

        $balance = $this->balanceDue->forRepairOrder($repairOrder);

        if ($kind === PaymentCaptureContextKind::Payment) {
            abort_unless($balance->hasIssuedInvoice, 422, 'Generate the final invoice before capturing payment.');
            abort_if($balance->balanceDueCents < 1, 422, 'Nothing is due.');
            abort_if($amountCents > $balance->balanceDueCents, 422, 'Amount exceeds settlement balance.');
        }
    }

    /**
     * A reader payment goes only to a reader this shop has now. It is never moved to another one.
     * Availability is read again here, not taken from the page that rendered the modal.
     */
    private function assertAvailableReader(string $deviceRef): void
    {
        PaymentCaptureReadinessProjection::resetMemo();
        $available = collect(app(PaymentCaptureReadinessProjection::class)->current()['devices'] ?? [])
            ->contains(fn (array $device): bool => $device['device_ref'] === $deviceRef && ($device['ready'] ?? true));

        if ($deviceRef === '' || ! $available) {
            throw ValidationException::withMessages([
                'device_ref' => 'Choose an available card reader.',
            ]);
        }
    }

    private function blockingAmbiguousAttempt(RepairOrder $repairOrder, int $amountCents): ?PaymentCaptureAttempt
    {
        return PaymentCaptureAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('amount_cents', $amountCents)
            ->whereIn('status', [
                PaymentCaptureAttemptStatus::ReconciliationRequired->value,
                PaymentCaptureAttemptStatus::Pending->value,
                PaymentCaptureAttemptStatus::Accepted->value,
            ])
            ->whereNull('ledger_entry_id')
            ->latest('id')
            ->first();
    }
}
