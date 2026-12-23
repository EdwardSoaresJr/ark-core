<?php

namespace App\Ark\Operations\Payments\Capture;

/**
 * Distinguishes a processor decline from a transport or ambiguous outcome.
 * An HTTP error alone is not a definitive processor failure.
 */
final class CaptureOutcome
{
    /** @var list<string> */
    private const UNCERTAIN_REASONS = [
        'cloud_unavailable',
        'provider_unavailable',
        'timeout',
        'transport_error',
        'ambiguous',
        'processor_unavailable',
        'network_error',
        'ambiguous_response',
        'unrecognized_status',
    ];

    /** @var list<string> */
    private const UNCERTAIN_STATUSES = [
        'pending',
        'accepted',
        'reconciliation_required',
        'unknown',
    ];

    /** @var list<string> */
    private const DEFINITIVE_FAILURE_STATUSES = [
        'failed',
        'declined',
        'canceled',
        'cancelled',
    ];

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
        if (in_array($reason, self::UNCERTAIN_REASONS, true)) {
            return true;
        }

        $status = self::processorStatus($response);
        if (in_array($status, self::DEFINITIVE_FAILURE_STATUSES, true)) {
            return false;
        }
        if ($status !== '') {
            return in_array($status, self::UNCERTAIN_STATUSES, true)
                && ($response['ok'] ?? false) !== true;
        }

        if (($response['ok'] ?? false) === true) {
            return false;
        }

        // A named processor decline without a transport status is still definitive.
        return $reason === '' || $reason === 'rejected';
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

        if (in_array(self::processorStatus($response), self::DEFINITIVE_FAILURE_STATUSES, true)) {
            return true;
        }

        return ($response['ok'] ?? false) !== true
            && $reason !== ''
            && $reason !== 'rejected';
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
