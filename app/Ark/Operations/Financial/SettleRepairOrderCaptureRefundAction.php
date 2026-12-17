<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Payments\Capture\ArkPaymentsClient;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Requests a provider refund for a processor-settled RO capture, then records the
 * ledger refund only after a terminal success with a provider refund id.
 *
 * Historical captures stay on their original provider/merchant via capture_idempotency_key.
 *
 * Each authorized refund carries a durable refund_operation_id so two independently
 * authorized refunds of the same amount against one capture are distinct operations,
 * while browser retries of the same operation replay without a second financial effect.
 */
final class SettleRepairOrderCaptureRefundAction
{
    /** @var list<string> */
    private const TERMINAL_SUCCESS = ['succeeded', 'settled', 'completed'];

    /** @var list<string> */
    private const NON_TERMINAL = [
        'pending',
        'accepted',
        'initiated',
        'processing',
        'created',
        'queued',
        'submitted',
    ];

    public function __construct(
        private readonly ArkPaymentsClient $payments,
        private readonly RecordLedgerEntryAction $ledger,
        private readonly BalanceDueCalculator $balanceDue,
    ) {}

    /**
     * @return array{entry: RepairOrderLedgerEntry, status: string, provider_refund_id: string, replayed: bool}
     */
    public function execute(
        RepairOrderLedgerEntry $entry,
        int $amountCents,
        ?User $actor = null,
        ?string $reference = null,
        ?string $refundOperationId = null,
    ): array {
        if ($amountCents <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Enter a refund amount greater than zero.',
            ]);
        }

        if ($entry->isVoided()) {
            throw ValidationException::withMessages([
                'entry' => 'Cannot refund a voided ledger entry.',
            ]);
        }

        if (! in_array($entry->entry_type, [LedgerEntryType::Deposit, LedgerEntryType::Payment], true)) {
            throw ValidationException::withMessages([
                'entry' => 'Only deposit or payment captures can be refunded through the processor.',
            ]);
        }

        $attempt = PaymentCaptureAttempt::query()
            ->where('ledger_entry_id', $entry->id)
            ->where('status', PaymentCaptureAttemptStatus::Succeeded->value)
            ->orderByDesc('id')
            ->first();

        if ($attempt === null || ! filled($attempt->provider_payment_id) || ! filled($attempt->idempotency_key)) {
            throw ValidationException::withMessages([
                'entry' => 'No verified card capture is linked to this entry, so a processor refund cannot be requested.',
            ]);
        }

        $provider = strtolower(trim((string) $attempt->provider));
        if ($provider === '' || $provider === 'record') {
            throw ValidationException::withMessages([
                'entry' => 'This entry is a recorded tender. Use Record Refund instead of a processor refund.',
            ]);
        }

        $idempotencyKey = $this->resolveIdempotencyKey($entry, $attempt, $amountCents, $refundOperationId);

        $existingLedger = $this->existingLedgerRefund($entry, $idempotencyKey);
        if ($existingLedger !== null) {
            return [
                'entry' => $existingLedger,
                'status' => 'succeeded',
                'provider_refund_id' => (string) ($existingLedger->reference ?? ''),
                'replayed' => true,
            ];
        }

        // Provider may already have confirmed this refund (including an external
        // refund reconciled onto provider_refs) while the ledger write never landed.
        // Apply ledger-only from that durable evidence without counting it as
        // "already refunded" for the remaining-balance gate.
        $storedConfirmed = $this->storedConfirmedRefund($attempt, $idempotencyKey);
        if ($storedConfirmed === null) {
            $alreadyRefunded = $this->refundedCentsForCapture($attempt);
            $remaining = max(0, (int) $attempt->amount_cents - $alreadyRefunded);
            if ($amountCents > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund exceeds the remaining refundable amount of $'.number_format($remaining / 100, 2).'.',
                ]);
            }
        }

        $payload = $storedConfirmed ?? $this->resolvePlatformRefundPayload($idempotencyKey, $amountCents, $attempt);
        $status = strtolower((string) ($payload['status'] ?? ''));
        $providerRefundId = (string) ($payload['provider_refund_id'] ?? '');
        $externalIdentity = (string) ($payload['external_refund_identity'] ?? '');

        if (! $this->isTerminalSuccess($status, $providerRefundId, $externalIdentity)) {
            throw ValidationException::withMessages([
                'entry' => $this->outstandingMessage($status !== '' ? $status : 'unknown'),
            ]);
        }

        // Keep reference within varchar(128). Full external identity is retained in notes
        // and durably on payment_capture_attempts.provider_refs.
        $ledgerReference = filled($providerRefundId)
            ? 'processor-refund:'.$idempotencyKey.':'.$providerRefundId
            : 'processor-refund-external:'.$idempotencyKey;
        if (filled($reference)) {
            $ledgerReference .= ' · '.$reference;
        }
        $ledgerNotes = filled($externalIdentity)
            ? 'External refund identity: '.$externalIdentity
            : null;

        $settled = DB::transaction(function () use ($entry, $attempt, $amountCents, $actor, $ledgerReference, $ledgerNotes, $idempotencyKey): array {
            // Serialize ledger settlement per capture so concurrent equal-amount
            // refunds cannot double-write the same operation or over-refund locally.
            $repairOrder = $entry->repairOrder()->firstOrFail();
            app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->lock($repairOrder);
            PaymentCaptureAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->first();

            $replay = $this->existingLedgerRefund($entry, $idempotencyKey);
            if ($replay !== null) {
                return ['entry' => $replay, 'replayed' => true];
            }

            $repairOrder = $entry->repairOrder()->firstOrFail();
            $invoice = $this->balanceDue->issuedInvoice($repairOrder);

            if ($invoice === null) {
                // Pre-invoice deposit refund: record refund against unapplied deposits.
                $created = $this->ledger->recordDepositRefund($repairOrder, $amountCents, $actor, $ledgerReference, $ledgerNotes);
            } else {
                $created = $this->ledger->recordRefund($repairOrder, $amountCents, $actor, $ledgerReference, $ledgerNotes);
            }

            return ['entry' => $created, 'replayed' => false];
        });

        return [
            'entry' => $settled['entry'],
            'status' => $status,
            'provider_refund_id' => $providerRefundId !== '' ? $providerRefundId : $externalIdentity,
            'replayed' => $settled['replayed'],
        ];
    }

    /**
     * Build a durable per-operation refund key.
     * Same refund_operation_id → same key (retry). Distinct operation ids → distinct keys
     * even when amount and capture are identical.
     */
    private function resolveIdempotencyKey(
        RepairOrderLedgerEntry $entry,
        PaymentCaptureAttempt $attempt,
        int $amountCents,
        ?string $refundOperationId,
    ): string {
        $operationId = filled($refundOperationId) ? strtolower(trim($refundOperationId)) : '';

        if ($operationId === '') {
            // Recover an unledgered confirmed refund of this amount so page reloads
            // after provider success still settle ledger-only without a second chargeback.
            $recovered = $this->unledgeredConfirmedKey($entry, $attempt, $amountCents);
            if ($recovered !== null) {
                return $recovered;
            }

            $operationId = (string) Str::uuid();
        }

        return 'ro-refund-'.$entry->id.'-'.$amountCents.'-'.substr(sha1($operationId), 0, 12);
    }

    private function unledgeredConfirmedKey(
        RepairOrderLedgerEntry $entry,
        PaymentCaptureAttempt $attempt,
        int $amountCents,
    ): ?string {
        $refs = is_array($attempt->provider_refs) ? $attempt->provider_refs : [];
        $prior = is_array($refs['refunds'] ?? null) ? $refs['refunds'] : [];
        $prefix = 'ro-refund-'.$entry->id.'-'.$amountCents.'-';

        foreach ($prior as $key => $row) {
            if (! is_string($key) || ! str_starts_with($key, $prefix) || ! is_array($row)) {
                continue;
            }
            $status = strtolower((string) ($row['status'] ?? ''));
            $providerRefundId = filled($row['provider_refund_id'] ?? null) ? (string) $row['provider_refund_id'] : '';
            $externalIdentity = filled($row['external_refund_identity'] ?? null) ? (string) $row['external_refund_identity'] : '';
            if (! $this->isTerminalSuccess($status, $providerRefundId, $externalIdentity)) {
                continue;
            }
            if ((int) ($row['amount_cents'] ?? 0) !== $amountCents) {
                continue;
            }
            if ($this->existingLedgerRefund($entry, $key) === null) {
                return $key;
            }
        }

        return null;
    }

    private function existingLedgerRefund(RepairOrderLedgerEntry $entry, string $idempotencyKey): ?RepairOrderLedgerEntry
    {
        return RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $entry->repair_order_id)
            ->where('entry_type', LedgerEntryType::Refund->value)
            ->where(function ($query) use ($idempotencyKey): void {
                $query->where('reference', 'like', 'processor-refund:'.$idempotencyKey.'%')
                    ->orWhere('reference', 'like', 'processor-refund-external:'.$idempotencyKey.'%');
            })
            ->active()
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function storedConfirmedRefund(PaymentCaptureAttempt $attempt, string $idempotencyKey): ?array
    {
        $refs = is_array($attempt->provider_refs) ? $attempt->provider_refs : [];
        $prior = is_array($refs['refunds'] ?? null) ? $refs['refunds'] : [];
        $row = $prior[$idempotencyKey] ?? null;
        if (! is_array($row)) {
            return null;
        }

        $status = strtolower((string) ($row['status'] ?? ''));
        $providerRefundId = filled($row['provider_refund_id'] ?? null) ? (string) $row['provider_refund_id'] : '';
        $externalIdentity = filled($row['external_refund_identity'] ?? null) ? (string) $row['external_refund_identity'] : '';

        if (! $this->isTerminalSuccess($status, $providerRefundId, $externalIdentity)) {
            return null;
        }

        return $row;
    }

    private function refundedCentsForCapture(PaymentCaptureAttempt $attempt): int
    {
        $refs = is_array($attempt->provider_refs) ? $attempt->provider_refs : [];
        $prior = is_array($refs['refunds'] ?? null) ? $refs['refunds'] : [];
        $total = 0;
        foreach ($prior as $row) {
            if (! is_array($row)) {
                continue;
            }
            $status = strtolower((string) ($row['status'] ?? ''));
            // Pending reservations also consume remaining capacity so concurrent
            // independent refunds cannot over-allocate before the provider responds.
            if (in_array($status, self::NON_TERMINAL, true)) {
                $total += (int) ($row['amount_cents'] ?? 0);

                continue;
            }
            if (! in_array($status, self::TERMINAL_SUCCESS, true)) {
                continue;
            }
            if (filled($row['provider_refund_id'] ?? null) || filled($row['external_refund_identity'] ?? null)) {
                $total += (int) ($row['amount_cents'] ?? 0);
            }
        }

        return $total;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePlatformRefundPayload(
        string $idempotencyKey,
        int $amountCents,
        PaymentCaptureAttempt $attempt,
    ): array {
        $existing = $this->payments->refundStatus($idempotencyKey);
        if (($existing['unavailable'] ?? false) !== true) {
            $existingBody = $existing['body'] ?? [];
            $existingStatus = strtolower((string) ($existingBody['status'] ?? ''));
            if ($existingStatus !== '' && (int) ($existing['status'] ?? 0) !== 404) {
                if ($this->isNonTerminal($existingStatus)) {
                    throw ValidationException::withMessages([
                        'entry' => $this->outstandingMessage($existingStatus),
                    ]);
                }
                if ($this->isTerminalSuccess(
                    $existingStatus,
                    filled($existingBody['provider_refund_id'] ?? null) ? (string) $existingBody['provider_refund_id'] : null,
                    filled($existingBody['external_refund_identity'] ?? null) ? (string) $existingBody['external_refund_identity'] : null,
                )) {
                    return $existingBody;
                }
            }
        }

        $response = $this->payments->createRefund([
            'idempotency_key' => $idempotencyKey,
            'amount_cents' => $amountCents,
            'currency' => (string) ($attempt->currency ?: 'USD'),
            'capture_idempotency_key' => $attempt->idempotency_key,
            'provider_payment_id' => $attempt->provider_payment_id,
            'cloud_capture_id' => $attempt->cloud_capture_id,
            'reason' => 'repair_order_processor_refund',
        ]);

        if (($response['unavailable'] ?? false) === true) {
            throw ValidationException::withMessages([
                'entry' => 'Card refund processing is unavailable. No ledger refund was recorded.',
            ]);
        }

        $reason = (string) ($response['reason_code'] ?? '');
        if (in_array($reason, ['not_supported', 'unsupported', 'entitlement_unavailable'], true)
            || (int) ($response['status'] ?? 0) === 404) {
            throw ValidationException::withMessages([
                'entry' => 'Verified processor refunds are not available for this shop yet.',
            ]);
        }

        $payload = $response['body'] ?? [];
        if (($response['ok'] ?? false) !== true && ! isset($payload['status'])) {
            throw ValidationException::withMessages([
                'entry' => is_string($payload['message'] ?? null)
                    ? $payload['message']
                    : 'Processor refund was rejected. No ledger refund was recorded.',
            ]);
        }

        return $payload;
    }

    private function isTerminalSuccess(string $status, ?string $providerRefundId, ?string $externalIdentity = null): bool
    {
        return in_array($status, self::TERMINAL_SUCCESS, true)
            && (filled($providerRefundId) || filled($externalIdentity));
    }

    private function isNonTerminal(string $status): bool
    {
        return in_array($status, self::NON_TERMINAL, true);
    }

    private function outstandingMessage(string $status): string
    {
        return 'Processor refund is still '.$status
            .'. The ledger stays unchanged until a final successful refund with a processor refund id is confirmed.';
    }
}
