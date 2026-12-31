<?php

namespace App\Ark\Operations\Payments;

/**
 * Classify unresolved portal payment attempts without treating a missing
 * provider payment ID as proof that checkout was never submitted.
 */
final class PortalPaymentAttemptClassifier
{
    public const UnsubmittedLegacy = 'unsubmitted_legacy';

    public const AmbiguousLegacy = 'ambiguous_legacy';

    public const SubmittedOrUncertain = 'submitted_or_uncertain';

    public const Settled = 'settled';

    public const Released = 'released';

    /**
     * @return array{classification: string, reason: string, releasable: bool, requires_confirmation: bool}
     */
    public function classify(PaymentGatewayAttempt $attempt): array
    {
        if ($attempt->ledger_entry_id !== null || $attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $this->result(self::Settled, 'The attempt already settled to the ledger.', false, false);
        }

        if (in_array($attempt->status, [PaymentGatewayAttemptStatus::Failed, PaymentGatewayAttemptStatus::Canceled], true)) {
            return $this->result(self::Released, 'The attempt is already failed or canceled.', false, false);
        }

        if (! $this->isPortalSurface($attempt)) {
            return $this->result(self::SubmittedOrUncertain, 'This collection channel is not a portal checkout.', false, false);
        }

        if (filled($attempt->square_payment_id) || filled($attempt->square_checkout_id)) {
            return $this->result(self::SubmittedOrUncertain, 'A provider payment or checkout identifier is present.', false, false);
        }

        if ($attempt->submitted_at !== null || in_array((string) $attempt->submission_state, ['submitted', 'timed_out', 'in_flight'], true)) {
            return $this->result(self::SubmittedOrUncertain, 'The attempt was submitted to the provider or is still in flight.', false, false);
        }

        if (filled($attempt->failure_reason) && $attempt->status === PaymentGatewayAttemptStatus::Pending) {
            return $this->result(self::SubmittedOrUncertain, 'The attempt has an unresolved provider outcome.', false, false);
        }

        if ($attempt->status !== PaymentGatewayAttemptStatus::Pending) {
            return $this->result(self::SubmittedOrUncertain, 'The attempt is not a pending portal reservation.', false, false);
        }

        if ($attempt->submission_state === 'initiated' && $attempt->submitted_at === null) {
            return $this->result(
                self::UnsubmittedLegacy,
                'The attempt was reserved and never submitted to the provider.',
                true,
                false,
            );
        }

        return $this->result(
            self::AmbiguousLegacy,
            'A missing provider payment ID alone does not prove the payment was never submitted.',
            false,
            true,
        );
    }

    public function canReleaseWithConfirmation(PaymentGatewayAttempt $attempt): bool
    {
        $classified = $this->classify($attempt);

        if ($classified['releasable']) {
            return true;
        }

        return $classified['requires_confirmation']
            && $classified['classification'] === self::AmbiguousLegacy
            && $attempt->status === PaymentGatewayAttemptStatus::Pending
            && $this->isPortalSurface($attempt)
            && $attempt->submitted_at === null
            && blank($attempt->square_payment_id)
            && blank($attempt->square_checkout_id)
            && blank($attempt->failure_reason);
    }

    public function isPortalSurface(PaymentGatewayAttempt $attempt): bool
    {
        return in_array($attempt->capture_surface, [
            PaymentCaptureSurface::Portal,
            PaymentCaptureSurface::PortalEstimateDeposit,
            PaymentCaptureSurface::PortalDepositRequest,
        ], true);
    }

    /**
     * @return array{classification: string, reason: string, releasable: bool, requires_confirmation: bool}
     */
    private function result(string $classification, string $reason, bool $releasable, bool $requiresConfirmation): array
    {
        return [
            'classification' => $classification,
            'reason' => $reason,
            'releasable' => $releasable,
            'requires_confirmation' => $requiresConfirmation,
        ];
    }
}
