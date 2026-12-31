<?php

namespace App\Ark\Operations\Payments;

/**
 * Classify unresolved portal payment attempts without treating a missing
 * provider payment ID as proof that checkout was never submitted.
 */
final class PortalPaymentAttemptClassifier
{
    public const UnsubmittedLegacy = 'unsubmitted_legacy';

    public const SubmittedOrUncertain = 'submitted_or_uncertain';

    public const Settled = 'settled';

    public const Released = 'released';

    /**
     * @return array{classification: string, reason: string, releasable: bool}
     */
    public function classify(PaymentGatewayAttempt $attempt): array
    {
        if ($attempt->ledger_entry_id !== null || $attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return [
                'classification' => self::Settled,
                'reason' => 'The attempt already settled to the ledger.',
                'releasable' => false,
            ];
        }

        if (in_array($attempt->status, [PaymentGatewayAttemptStatus::Failed, PaymentGatewayAttemptStatus::Canceled], true)) {
            return [
                'classification' => self::Released,
                'reason' => 'The attempt is already failed or canceled.',
                'releasable' => false,
            ];
        }

        if (! $this->isPortalSurface($attempt)) {
            return [
                'classification' => self::SubmittedOrUncertain,
                'reason' => 'This collection channel is not a portal checkout.',
                'releasable' => false,
            ];
        }

        if (filled($attempt->square_payment_id) || filled($attempt->square_checkout_id)) {
            return [
                'classification' => self::SubmittedOrUncertain,
                'reason' => 'A provider payment or checkout identifier is present.',
                'releasable' => false,
            ];
        }

        if ($attempt->status !== PaymentGatewayAttemptStatus::Pending) {
            return [
                'classification' => self::SubmittedOrUncertain,
                'reason' => 'The attempt is not a pending portal reservation.',
                'releasable' => false,
            ];
        }

        return [
            'classification' => self::UnsubmittedLegacy,
            'reason' => 'Pending portal attempt has no provider payment or checkout identifier. Confirm the customer never submitted before release.',
            'releasable' => true,
        ];
    }

    public function isPortalSurface(PaymentGatewayAttempt $attempt): bool
    {
        return in_array($attempt->capture_surface, [
            PaymentCaptureSurface::Portal,
            PaymentCaptureSurface::PortalEstimateDeposit,
            PaymentCaptureSurface::PortalDepositRequest,
        ], true);
    }
}
