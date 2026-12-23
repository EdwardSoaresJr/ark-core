<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use Illuminate\Support\Str;

/**
 * Stores the original processor identity for a settled gateway capture.
 * Labels read this row. This does not charge, refund, or post a second ledger entry.
 */
final class RecordIntegratedGatewayCaptureIdentityAction
{
    /**
     * @param  array<string, mixed>  $providerRefs
     */
    public function execute(
        PaymentGatewayAttempt $attempt,
        string $providerPaymentId,
        ?string $provider,
        array $providerRefs = [],
    ): void {
        $provider = strtolower(trim((string) $provider));
        if ($provider === '' && $attempt->gateway === PaymentGateway::Square) {
            $provider = 'square';
        }
        if (! in_array($provider, ['forward', 'vizipay', 'square'], true)) {
            return;
        }

        $ledgerEntryId = (int) $attempt->ledger_entry_id;
        if ($ledgerEntryId <= 0 || trim($providerPaymentId) === '') {
            return;
        }

        $receiptId = (int) $attempt->repairOrder()
            ->first()
            ?->ledgerEntries()
            ->whereKey($ledgerEntryId)
            ->value('customer_payment_receipt_id');

        $key = filled($attempt->public_id)
            ? (string) $attempt->public_id
            : (string) $attempt->idempotency_key;

        $capture = PaymentCaptureAttempt::query()
            ->where(function ($query) use ($attempt, $key): void {
                $query->where('idempotency_key', $key);
                if (filled($attempt->idempotency_key)) {
                    $query->orWhere('idempotency_key', $attempt->idempotency_key);
                }
            })
            ->orderByDesc('id')
            ->first();

        $attributes = [
            'repair_order_id' => $attempt->repair_order_id,
            'customer_id' => $attempt->customer_id,
            'amount_cents' => $attempt->amount_cents,
            'currency' => $attempt->currency ?: 'USD',
            'context_kind' => $attempt->collectsDeposit()
                ? PaymentCaptureContextKind::Deposit
                : PaymentCaptureContextKind::Payment,
            'capture_method' => $attempt->capture_surface === PaymentCaptureSurface::Terminal
                ? PaymentCaptureMethod::Terminal
                : PaymentCaptureMethod::Keyed,
            'status' => PaymentCaptureAttemptStatus::Succeeded,
            'provider' => $provider === 'vizipay' ? 'forward' : $provider,
            'provider_payment_id' => $providerPaymentId,
            'provider_refs' => $providerRefs !== [] ? $providerRefs : null,
            'ledger_entry_id' => $ledgerEntryId,
            'customer_payment_receipt_id' => $receiptId > 0 ? $receiptId : null,
            'initiated_by' => $attempt->initiated_by,
            'initiated_at' => $attempt->initiated_at ?? now(),
            'completed_at' => $attempt->completed_at ?? now(),
        ];

        if ($capture === null) {
            PaymentCaptureAttempt::query()->create($attributes + [
                'public_id' => (string) Str::uuid(),
                'idempotency_key' => $key,
            ]);

            return;
        }

        if ($capture->ledger_entry_id === null || (int) $capture->ledger_entry_id === $ledgerEntryId) {
            $existingRefs = is_array($capture->provider_refs) ? $capture->provider_refs : [];
            if ($providerRefs !== []) {
                $attributes['provider_refs'] = array_merge($existingRefs, $providerRefs);
            } else {
                unset($attributes['provider_refs']);
            }
            $capture->forceFill($attributes)->save();
        }
    }
}
