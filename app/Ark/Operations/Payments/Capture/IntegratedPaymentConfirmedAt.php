<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\Settings\ShopDisplayTimezone;
use Illuminate\Support\Carbon;

/**
 * Resolves the payment transaction instant for live integrated captures.
 *
 * Distinctions:
 * - Processor transaction time: verified ISO instant from Platform (`processor_captured_at`
 *   or `confirmed_at`). Provider-specific raw timestamps stay outside public Core.
 * - Confirmation received time: Core `now()` when Platform did not supply a verified instant.
 * - Ledger recording time: same instant stamped onto the receipt/ledger for this capture.
 * - Settlement time: processor settlement is not modeled here.
 *
 * Staff-selected `paid_at` / `paid_on` values are never accepted on this path.
 * Calendar `paid_on` uses the shop display timezone so delayed confirmations that cross
 * midnight UTC still land on the shop's business day of the processor transaction.
 */
final class IntegratedPaymentConfirmedAt
{
    /**
     * @param  array<string, mixed>  $result  Verified Platform capture result payload
     */
    public static function fromVerifiedResult(array $result, ?Carbon $confirmationReceivedAt = null): Carbon
    {
        $confirmationReceivedAt ??= now();

        foreach (['processor_captured_at', 'confirmed_at'] as $key) {
            $raw = $result[$key] ?? null;

            if (! is_string($raw)) {
                continue;
            }

            $trimmed = trim($raw);

            if ($trimmed === '') {
                continue;
            }

            try {
                // Keep the absolute instant; storage timezone follows app config.
                return Carbon::parse($trimmed)->timezone(config('app.timezone'));
            } catch (\Throwable) {
                // Fall through to confirmation-received time.
            }
        }

        return $confirmationReceivedAt->copy();
    }

    public static function paidOnDate(Carbon $confirmedAt): string
    {
        return $confirmedAt->copy()
            ->timezone(ShopDisplayTimezone::resolve())
            ->toDateString();
    }
}
