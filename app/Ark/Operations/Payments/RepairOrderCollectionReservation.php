<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\CustomerPaymentReceipt;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Platform\Payments\ArkPaymentsClient;
use RuntimeException;

/**
 * Provider-independent collectible-amount reservation.
 * Open captures and portal attempts hold capacity until a definitive decline,
 * cancel, or ledger settlement. Uncertain outcomes keep the reservation.
 */
final class RepairOrderCollectionReservation
{
    public function __construct(
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderDepositRecordingGuard $depositGuard,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        if ($db->transactionLevel() > 0) {
            return $db->transaction($callback);
        }

        $driver = $db->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return $db->transaction($callback);
        }

        $previous = (string) $db->selectOne('select @@transaction_isolation as iso')->iso;
        $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        try {
            return $db->transaction($callback);
        } finally {
            $restore = str_replace('-', ' ', $previous);
            if (in_array($restore, ['READ COMMITTED', 'REPEATABLE READ', 'READ UNCOMMITTED', 'SERIALIZABLE'], true)) {
                $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$restore);
            }
        }
    }

    public function lock(RepairOrder $repairOrder): RepairOrder
    {
        $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
        // A collector may have cached the balance before waiting. Re-read after the lock.
        \App\Ark\Operations\RepairOrders\RepairOrderReadCache::beginUnitOfWork();
        // Lock the rows the balance calculation will read so a waiting collector sees the winner.
        RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
        PaymentCaptureAttempt::query()
            ->where(function ($query) use ($repairOrder): void {
                $query->where('repair_order_id', $repairOrder->id)
                    ->orWhere(function ($accountsReceivable) use ($repairOrder): void {
                        $accountsReceivable->where('customer_id', $repairOrder->customer_id)
                            ->where('context_kind', PaymentCaptureContextKind::AccountsReceivable->value);
                    });
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
        PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        return $locked;
    }

    /**
     * @return array{capture_ids: list<int>, gateway_ids: list<int>}
     */
    public function exclusionsForSettlement(?string $reference, ?int $paymentReceiptId): array
    {
        $keys = [];
        if (is_string($reference) && str_starts_with($reference, 'capture:')) {
            $keys[] = substr($reference, strlen('capture:'));
        }
        if ($paymentReceiptId !== null) {
            $intent = CustomerPaymentReceipt::query()->whereKey($paymentReceiptId)->value('intent_key');
            if (is_string($intent) && $intent !== '') {
                $keys[] = $intent;
            }
        }
        $keys = array_values(array_unique(array_filter($keys)));
        if ($keys === []) {
            return ['capture_ids' => [], 'gateway_ids' => []];
        }

        return [
            'capture_ids' => PaymentCaptureAttempt::query()
                ->where(function ($query) use ($keys): void {
                    $query->whereIn('public_id', $keys)
                        ->orWhereIn('idempotency_key', $keys)
                        ->orWhereIn('submission_intent_key', $keys);
                })
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all(),
            'gateway_ids' => PaymentGatewayAttempt::query()
                ->where(function ($query) use ($keys): void {
                    $query->whereIn('public_id', $keys)->orWhereIn('idempotency_key', $keys);
                })
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all(),
        ];
    }

    /**
     * @param  list<int>  $captureIds
     * @param  list<int>  $gatewayIds
     */
    public function settlementStillHoldsCapacity(array $captureIds, array $gatewayIds): bool
    {
        if ($captureIds !== []) {
            $holdingCapture = PaymentCaptureAttempt::query()
                ->whereIn('id', $captureIds)
                ->where(function ($query): void {
                    $query->whereIn('status', [
                        PaymentCaptureAttemptStatus::Pending->value,
                        PaymentCaptureAttemptStatus::Accepted->value,
                        PaymentCaptureAttemptStatus::ReconciliationRequired->value,
                    ])->orWhere(function ($unposted): void {
                        $unposted->where('status', PaymentCaptureAttemptStatus::Succeeded->value)
                            ->whereNull('ledger_entry_id')
                            ->whereNull('customer_payment_receipt_id');
                    });
                })
                ->exists();
            if ($holdingCapture) {
                return true;
            }
        }

        if ($gatewayIds === []) {
            return false;
        }

        return PaymentGatewayAttempt::query()
            ->whereIn('id', $gatewayIds)
            ->whereNull('ledger_entry_id')
            ->whereIn('status', [
                PaymentGatewayAttemptStatus::Pending->value,
                PaymentGatewayAttemptStatus::Completed->value,
            ])
            ->exists();
    }

    public function releaseExpiredPortalEstimateAttempts(RepairOrder $repairOrder): int
    {
        $released = 0;
        $pending = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('capture_surface', PaymentCaptureSurface::PortalEstimateDeposit)
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->whereNull('ledger_entry_id')
            ->get();

        foreach ($pending as $attempt) {
            $token = $attempt->estimate_access_token_id
                ? \App\Ark\Operations\Portal\EstimateAccessToken::query()->find($attempt->estimate_access_token_id)
                : null;
            if ($token === null || $token->isUsable()) {
                continue;
            }

            $attempt->forceFill([
                'status' => PaymentGatewayAttemptStatus::Canceled,
                'failure_reason' => 'The estimate payment reservation expired.',
                'completed_at' => now(),
            ])->save();
            $this->releaseExpiredEstimateCapture($attempt);
            $released++;
        }

        return $released;
    }

    private function releaseExpiredEstimateCapture(PaymentGatewayAttempt $attempt): void
    {
        $keys = array_values(array_unique(array_filter([
            (string) $attempt->idempotency_key,
            (string) $attempt->public_id,
        ])));
        if ($keys === []) {
            return;
        }

        $capture = PaymentCaptureAttempt::query()
            ->where(function ($query) use ($keys): void {
                $query->whereIn('idempotency_key', $keys)->orWhereIn('public_id', $keys);
            })
            ->orderByDesc('id')
            ->first();
        if ($capture === null || $capture->hasLedgerEntry()) {
            return;
        }
        if (in_array($capture->status, [
            PaymentCaptureAttemptStatus::Failed,
            PaymentCaptureAttemptStatus::Cancelled,
        ], true)) {
            return;
        }
        if ($capture->status === PaymentCaptureAttemptStatus::Succeeded
            || $capture->status === PaymentCaptureAttemptStatus::ReconciliationRequired) {
            return;
        }

        $providerPaymentId = trim((string) ($capture->provider_payment_id ?? ''));
        if ($providerPaymentId === '') {
            $capture->forceFill([
                'status' => PaymentCaptureAttemptStatus::Cancelled,
                'failure_reason' => 'The estimate payment reservation expired.',
                'completed_at' => now(),
            ])->save();

            return;
        }

        $result = app(ArkPaymentsClient::class)->cancelCapture((string) $capture->idempotency_key);
        $status = strtolower((string) ($result['status'] ?? ''));
        if (in_array($status, ['cancelled', 'canceled'], true)) {
            $capture->forceFill([
                'status' => PaymentCaptureAttemptStatus::Cancelled,
                'failure_reason' => 'The estimate payment reservation expired.',
                'completed_at' => now(),
            ])->save();

            return;
        }
        if ($status === 'failed') {
            $capture->forceFill([
                'status' => PaymentCaptureAttemptStatus::Failed,
                'failure_reason' => (string) ($result['reason_code'] ?? 'The estimate payment reservation expired.'),
                'completed_at' => now(),
            ])->save();

            return;
        }

        $capture->forceFill([
            'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
            'failure_reason' => (string) ($result['reason_code'] ?? 'The estimate payment cancel was not confirmed.'),
            'completed_at' => null,
        ])->save();
    }

    public function reservedCents(
        RepairOrder $repairOrder,
        array $exceptCaptureIds = [],
        array $exceptGatewayIds = [],
    ): int {
        $openCaptureStatuses = [
            PaymentCaptureAttemptStatus::Pending->value,
            PaymentCaptureAttemptStatus::Accepted->value,
            PaymentCaptureAttemptStatus::ReconciliationRequired->value,
            PaymentCaptureAttemptStatus::Succeeded->value,
        ];

        $openCaptures = PaymentCaptureAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('context_kind', '!=', PaymentCaptureContextKind::AccountsReceivable->value)
            ->whereNull('ledger_entry_id')
            ->whereNull('customer_payment_receipt_id')
            ->whereIn('status', $openCaptureStatuses)
            ->when($exceptCaptureIds !== [], fn ($query) => $query->whereNotIn('id', $exceptCaptureIds))
            ->get(['id', 'amount_cents', 'idempotency_key', 'public_id']);

        $captures = (int) $openCaptures->sum('amount_cents');
        $countedCaptureKeys = [];
        foreach ($openCaptures as $openCapture) {
            foreach ([(string) $openCapture->idempotency_key, (string) $openCapture->public_id] as $key) {
                if ($key !== '') {
                    $countedCaptureKeys[$key] = true;
                }
            }
        }

        $accountsReceivable = PaymentCaptureAttempt::query()
            ->where('customer_id', $repairOrder->customer_id)
            ->where('context_kind', PaymentCaptureContextKind::AccountsReceivable->value)
            ->whereNull('ledger_entry_id')
            ->whereNull('customer_payment_receipt_id')
            ->whereIn('status', $openCaptureStatuses)
            ->when($exceptCaptureIds !== [], fn ($query) => $query->whereNotIn('id', $exceptCaptureIds))
            ->get(['id', 'repair_order_id', 'amount_cents', 'allocation_plan']);

        foreach ($accountsReceivable as $attempt) {
            $captures += $this->accountsReceivableReservedCents($repairOrder, $attempt);
        }

        $gateways = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNull('ledger_entry_id')
            ->whereIn('status', [
                PaymentGatewayAttemptStatus::Pending->value,
                PaymentGatewayAttemptStatus::Completed->value,
            ])
            ->when($exceptGatewayIds !== [], fn ($query) => $query->whereNotIn('id', $exceptGatewayIds))
            ->get(['amount_cents', 'idempotency_key', 'public_id']);

        $gatewayCents = 0;
        foreach ($gateways as $gateway) {
            $matchedCapture = false;
            foreach ([(string) $gateway->idempotency_key, (string) $gateway->public_id] as $key) {
                if ($key !== '' && isset($countedCaptureKeys[$key])) {
                    $matchedCapture = true;
                    break;
                }
            }
            if (! $matchedCapture) {
                $gatewayCents += (int) $gateway->amount_cents;
            }
        }

        return (int) $captures + $gatewayCents;
    }

    private function accountsReceivableReservedCents(RepairOrder $repairOrder, PaymentCaptureAttempt $attempt): int
    {
        $plan = is_array($attempt->allocation_plan) ? $attempt->allocation_plan : [];
        $allocations = is_array($plan['allocations'] ?? null) ? $plan['allocations'] : [];
        if ($allocations === []) {
            return (int) $attempt->repair_order_id === (int) $repairOrder->id
                ? (int) $attempt->amount_cents
                : 0;
        }

        $reserved = 0;
        foreach ($allocations as $allocation) {
            if (! is_array($allocation)) {
                continue;
            }
            $invoiceId = (int) ($allocation['invoice_id'] ?? 0);
            $amountCents = (int) ($allocation['amount_cents'] ?? 0);
            if ($invoiceId <= 0 || $amountCents <= 0) {
                continue;
            }
            $ownerId = \App\Ark\Operations\Documents\EstimateDocument::query()->whereKey($invoiceId)->value('repair_order_id');
            if ((int) $ownerId === (int) $repairOrder->id) {
                $reserved += $amountCents;
            }
        }

        return $reserved;
    }

    public function availableCents(
        RepairOrder $repairOrder,
        PaymentCaptureContextKind|string $kind,
        array $exceptCaptureIds = [],
        array $exceptGatewayIds = [],
    ): int {
        $kindValue = $kind instanceof PaymentCaptureContextKind ? $kind->value : $kind;
        $repairOrder = $repairOrder->fresh() ?? $repairOrder;
        $collectible = $kindValue === PaymentCaptureContextKind::Deposit->value || $kindValue === 'deposit'
            ? $this->depositGuard->remainingAllowedDepositCents($repairOrder)
            : max(0, $this->balanceDue->forRepairOrder($repairOrder)->balanceDueCents);

        return max(0, $collectible - $this->reservedCents($repairOrder, $exceptCaptureIds, $exceptGatewayIds));
    }

    public function resumePendingEstimateAttempt(
        RepairOrder $repairOrder,
        \App\Ark\Operations\Portal\EstimateAccessToken $accessToken,
        int $amountCents,
        PaymentCaptureSurface $surface,
    ): ?PaymentGatewayAttempt {
        $pending = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('estimate_access_token_id', $accessToken->id)
            ->where('capture_surface', $surface)
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->orderByDesc('id')
            ->first();

        if ($pending === null) {
            return null;
        }

        if ((int) $pending->amount_cents !== $amountCents) {
            throw new RuntimeException('A payment is already in progress for this estimate. Finish or wait for that payment before collecting a different amount.');
        }

        return $pending;
    }

    public function resumePendingPortalAttempt(
        RepairOrder $repairOrder,
        CustomerDocumentAccessToken $accessToken,
        int $amountCents,
        PaymentCaptureSurface $surface,
    ): ?PaymentGatewayAttempt {
        $pending = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('customer_access_token_id', $accessToken->id)
            ->where('capture_surface', $surface)
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->orderByDesc('id')
            ->first();

        if ($pending === null) {
            return null;
        }

        if ((int) $pending->amount_cents !== $amountCents) {
            throw new RuntimeException('A payment is already in progress for this link. Finish or wait for that payment before collecting a different amount.');
        }

        return $pending;
    }

    public function assertAvailable(
        RepairOrder $repairOrder,
        int $amountCents,
        PaymentCaptureContextKind|string $kind,
        array $exceptCaptureIds = [],
        array $exceptGatewayIds = [],
    ): void {
        $kindValue = $kind instanceof PaymentCaptureContextKind ? $kind->value : $kind;
        if ($kindValue === PaymentCaptureContextKind::Deposit->value || $kindValue === 'deposit') {
            $repairOrder = $repairOrder->fresh() ?? $repairOrder;
            $allowed = $this->depositGuard->remainingAllowedDepositCents($repairOrder);
            $reserved = $this->reservedCents($repairOrder, $exceptCaptureIds, $exceptGatewayIds);
            // Issued invoices zero the pre-invoice deposit ceiling. The existing
            // deposit recorder still accepts a deposit against remaining invoice
            // balance, so concurrent writes stay capped by that balance.
            if ($allowed <= 0) {
                $balance = $this->balanceDue->forRepairOrder($repairOrder);
                $available = $balance->hasIssuedInvoice
                    ? max(0, $balance->balanceDueCents - $reserved)
                    : 0;
                if ($amountCents <= $available) {
                    return;
                }

                throw new RuntimeException($available < 1
                    ? 'Nothing left to collect. Another payment is already recorded or still in progress.'
                    : 'Amount exceeds the remaining collectible balance after payments already in progress.');
            }
        }

        $available = $this->availableCents($repairOrder, $kind, $exceptCaptureIds, $exceptGatewayIds);
        if ($amountCents <= $available) {
            return;
        }

        $message = $available < 1
            ? 'Nothing left to collect. Another payment is already recorded or still in progress.'
            : 'Amount exceeds the remaining collectible balance after payments already in progress.';

        throw new RuntimeException($message);
    }

    public function assertSettlementFits(
        RepairOrder $repairOrder,
        int $amountCents,
        array $exceptCaptureIds = [],
        array $exceptGatewayIds = [],
    ): void {
        $repairOrder = $repairOrder->fresh() ?? $repairOrder;
        $balance = $this->balanceDue->forRepairOrder($repairOrder);
        $collectible = $balance->hasIssuedInvoice
            ? max(0, $balance->balanceDueCents)
            : max(0, $this->depositGuard->remainingAllowedDepositCents($repairOrder));
        $available = max(0, $collectible - $this->reservedCents($repairOrder, $exceptCaptureIds, $exceptGatewayIds));
        if ($amountCents <= $available) {
            return;
        }

        throw new RuntimeException($available < 1
            ? 'Nothing left to collect. Another payment is already recorded or still in progress.'
            : 'Amount exceeds the remaining collectible balance after payments already in progress.');
    }

    public function assertReservedCapacityStillCollectible(RepairOrder $repairOrder): void
    {
        $repairOrder = $repairOrder->fresh() ?? $repairOrder;
        $reserved = $this->reservedCents($repairOrder);
        if ($reserved < 1) {
            return;
        }

        $balance = $this->balanceDue->forRepairOrder($repairOrder);
        $collectible = $balance->hasIssuedInvoice
            ? max(0, $balance->balanceDueCents)
            : max(0, $this->depositGuard->remainingAllowedDepositCents($repairOrder));

        if ($reserved > $collectible) {
            throw new RuntimeException(self::unresolvedPaymentMessage('reducing the amount due'));
        }
    }

    public function assertNoOpenCollection(RepairOrder $repairOrder): void
    {
        if ($this->reservedCents($repairOrder) > 0) {
            throw new RuntimeException(self::unresolvedPaymentMessage('closing this repair order'));
        }
    }

    public static function unresolvedPaymentMessage(string $blockedAction): string
    {
        return 'A card payment is still in progress. Open the payment panel on this repair order to review that payment, then finish or cancel it before '.$blockedAction.'.';
    }
}
