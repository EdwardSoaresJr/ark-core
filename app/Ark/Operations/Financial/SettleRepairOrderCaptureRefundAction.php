<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Payments\Capture\ArkPaymentsClient;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requests a provider refund for a processor-settled RO capture, then records the
 * ledger refund only after a terminal success with a provider refund id.
 *
 * Historical captures stay on their original provider/merchant via capture_idempotency_key.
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

        $alreadyRefunded = $this->refundedCentsForCapture($attempt);
        $remaining = max(0, (int) $attempt->amount_cents - $alreadyRefunded);
        if ($amountCents > $remaining) {
            throw ValidationException::withMessages([
                'amount' => 'Refund exceeds the remaining refundable amount of $'.number_format($remaining / 100, 2).'.',
            ]);
        }

        $idempotencyKey = 'ro-refund-'.$entry->id.'-'.$amountCents.'-'.substr(sha1((string) $attempt->idempotency_key), 0, 12);

        $existingLedger = RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $entry->repair_order_id)
            ->where('entry_type', LedgerEntryType::Refund->value)
            ->where('reference', 'like', 'processor-refund:'.$idempotencyKey.'%')
            ->active()
            ->first();

        if ($existingLedger !== null) {
            return [
                'entry' => $existingLedger,
                'status' => 'succeeded',
                'provider_refund_id' => (string) ($existingLedger->reference ?? ''),
                'replayed' => true,
            ];
        }

        $payload = $this->resolvePlatformRefundPayload($idempotencyKey, $amountCents, $attempt);
        $status = strtolower((string) ($payload['status'] ?? ''));
        $providerRefundId = (string) ($payload['provider_refund_id'] ?? '');

        if (! $this->isTerminalSuccess($status, $providerRefundId)) {
            throw ValidationException::withMessages([
                'entry' => $this->outstandingMessage($status !== '' ? $status : 'unknown'),
            ]);
        }

        $ledgerReference = 'processor-refund:'.$idempotencyKey.':'.$providerRefundId;
        if (filled($reference)) {
            $ledgerReference .= ' · '.$reference;
        }

        $refundEntry = DB::transaction(function () use ($entry, $amountCents, $actor, $ledgerReference): RepairOrderLedgerEntry {
            $repairOrder = $entry->repairOrder()->firstOrFail();
            $invoice = $this->balanceDue->issuedInvoice($repairOrder);

            if ($invoice === null) {
                // Pre-invoice deposit refund: record refund against unapplied deposits.
                return $this->ledger->recordDepositRefund($repairOrder, $amountCents, $actor, $ledgerReference);
            }

            return $this->ledger->recordRefund($repairOrder, $amountCents, $actor, $ledgerReference);
        });

        return [
            'entry' => $refundEntry,
            'status' => $status,
            'provider_refund_id' => $providerRefundId,
            'replayed' => false,
        ];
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
            if (in_array($status, self::TERMINAL_SUCCESS, true) && filled($row['provider_refund_id'] ?? null)) {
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

    private function isTerminalSuccess(string $status, ?string $providerRefundId): bool
    {
        return in_array($status, self::TERMINAL_SUCCESS, true) && filled($providerRefundId);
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
