<?php

namespace App\Ark\Operations\Payments\Capture;

/**
 * Distinguishes a processor decline from a transport or ambiguous outcome.
 * An HTTP error alone is not a definitive processor failure.
 */
final class CaptureOutcome
{
    /**
     * @param  array<string, mixed>  $response
     */
    public static function isUncertain(array $response): bool
    {
        if (($response['unavailable'] ?? false) === true) {
            return true;
        }

        $reason = strtolower((string) ($response['reason_code'] ?? ($response['body']['reason_code'] ?? '')));
        if (in_array($reason, ['entitlement_unavailable', 'not_entitled'], true)) {
            return false;
        }
        if (in_array($reason, [
            'cloud_unavailable',
            'provider_unavailable',
            'timeout',
            'transport_error',
            'ambiguous',
            'processor_unavailable',
        ], true)) {
            return true;
        }

        $status = self::processorStatus($response);
        if ($status !== '') {
            return in_array($status, ['pending', 'accepted', 'reconciliation_required', 'unknown'], true)
                && ($response['ok'] ?? false) !== true;
        }

        return ($response['ok'] ?? false) !== true;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function isDefinitiveFailure(array $response): bool
    {
        if (self::isUncertain($response)) {
            return false;
        }

        $reason = strtolower((string) ($response['reason_code'] ?? ($response['body']['reason_code'] ?? '')));
        if (in_array($reason, ['entitlement_unavailable', 'not_entitled'], true)) {
            return true;
        }

        return in_array(self::processorStatus($response), ['failed', 'declined', 'canceled', 'cancelled'], true);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function processorStatus(array $response): string
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : $response;
        $status = $body['status'] ?? null;

        return is_string($status) ? strtolower($status) : '';
    }
}
