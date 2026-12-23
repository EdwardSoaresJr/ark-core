<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\FinancialPositionProjection;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Payments\CardPresentCaptureProjection;
use App\Ark\Operations\Payments\PaymentCaptureSurface;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Brick\Money\Money;

/**
 * Customer-facing payment eligibility. Required deposits and voluntary
 * advances are separate collectible amounts.
 */
final class PortalEstimatePaymentEligibility
{
    public function __construct(
        private readonly RepairOrderDepositPolicy $policy,
        private readonly RepairOrderDepositRecordingGuard $depositGuard,
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderCollectionReservation $reservation,
        private readonly CardPresentCaptureProjection $capture,
    ) {}

    /**
     * @return array{
     *     state: string,
     *     required_deposit_cents: int,
     *     outstanding_deposit_cents: int,
     *     collectible_cents: int,
     *     charge_cents: int,
     *     reserved_cents: int,
     *     collected_cents: int,
     *     approved_amount_cents: int,
     *     approved_parts_cents: int,
     *     voluntary: bool,
     *     show_payment: bool,
     *     online_payments_available: bool,
     *     scheduling_blocked: bool,
     *     required_before_ordering_parts: bool,
     *     headline: string,
     *     body: string,
     *     action_label: string,
     *     blocking_message: ?string,
     *     charge_label: ?string,
     * }
     */
    public function forRepairOrder(RepairOrder $repairOrder, ?int $presentedApprovedCents = null, ?int $accessTokenId = null): array
    {
        $this->reservation->releaseExpiredPortalEstimateAttempts($repairOrder);
        $repairOrder = $repairOrder->fresh() ?? $repairOrder;
        $balance = $this->balanceDue->forRepairOrder($repairOrder);
        $position = FinancialPositionProjection::for($repairOrder);
        $approvedCents = $this->policy->approvedAmountCents($repairOrder);
        if ($presentedApprovedCents !== null && $presentedApprovedCents > 0) {
            $approvedCents = $approvedCents > 0
                ? min($approvedCents, $presentedApprovedCents)
                : $presentedApprovedCents;
        }

        $requiredCents = $this->policy->requiredDepositCents($repairOrder);
        $collectedCents = $this->policy->collectedTowardDepositCents($repairOrder, $balance);
        $outstandingDeposit = $this->policy->outstandingRequiredDepositCents($repairOrder, $balance);
        $collectible = max(0, $this->depositGuard->remainingAllowedDepositCents($repairOrder, $balance, $position));
        if ($presentedApprovedCents !== null && $presentedApprovedCents > 0) {
            $presentedRemaining = max(0, $presentedApprovedCents - $collectedCents);
            $collectible = min($collectible, $presentedRemaining);
        }

        $reserved = $this->reservation->reservedCents($repairOrder);
        $availableCollectible = max(0, $collectible - $reserved);
        $availableDeposit = max(0, $outstandingDeposit - $reserved);
        $online = $this->capture->portalPayEnabled();
        $latestAttempt = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderByDesc('id')
            ->first();
        $pendingEstimateAttempt = PaymentGatewayAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('capture_surface', PaymentCaptureSurface::PortalEstimateDeposit)
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->whereNull('ledger_entry_id')
            ->orderByDesc('id')
            ->first();
        $resumableEstimatePayment = $pendingEstimateAttempt instanceof PaymentGatewayAttempt
            && $reserved === (int) $pendingEstimateAttempt->amount_cents
            && ($accessTokenId === null || (int) $pendingEstimateAttempt->estimate_access_token_id === $accessTokenId);

        $paidInFull = $collectible <= 0 && $collectedCents > 0 && $outstandingDeposit <= 0;
        $processing = $reserved > 0;
        $failed = $latestAttempt instanceof PaymentGatewayAttempt
            && in_array($latestAttempt->status, [PaymentGatewayAttemptStatus::Failed, PaymentGatewayAttemptStatus::Canceled], true)
            && ! $processing;

        $voluntaryAdvances = \App\Ark\Operations\Settings\ShopSettings::current()->depositVoluntaryAdvancesEnabled();
        $voluntary = $voluntaryAdvances && $outstandingDeposit <= 0 && ($availableCollectible > 0 || $resumableEstimatePayment);
        $chargeCents = $outstandingDeposit > 0
            ? min($availableDeposit, $availableCollectible)
            : ($voluntaryAdvances ? $availableCollectible : 0);
        if ($resumableEstimatePayment) {
            $chargeCents = (int) $pendingEstimateAttempt->amount_cents;
        } elseif ($processing && $chargeCents <= 0) {
            $chargeCents = 0;
        }

        $state = match (true) {
            $balance->hasIssuedInvoice && $balance->isPaid() => 'paid_in_full',
            $paidInFull => 'paid_in_full',
            ! $online && ($outstandingDeposit > 0 || $collectible > 0) => 'online_payments_unavailable',
            $processing => 'payment_processing',
            $failed && $outstandingDeposit > 0 => 'payment_failed_or_canceled',
            $failed && $collectible > 0 => 'payment_failed_or_canceled',
            $requiredCents <= 0 && $collectible <= 0 && $collectedCents > 0 => 'paid_in_full',
            $requiredCents <= 0 => 'no_deposit_required',
            $outstandingDeposit > 0 && $collectedCents > 0 => 'deposit_partially_paid',
            $outstandingDeposit > 0 => 'deposit_requested_outstanding',
            $outstandingDeposit <= 0 && $collectible > 0 => 'deposit_satisfied',
            default => 'approved_balance_outstanding',
        };

        if ($state === 'deposit_satisfied' && $collectible > 0) {
            $state = 'approved_balance_outstanding';
        }

        $showPayment = $online
            && $chargeCents > 0
            && ! in_array($state, ['paid_in_full', 'online_payments_unavailable'], true)
            && ($state !== 'payment_processing' || $resumableEstimatePayment);
        $chargeLabel = $chargeCents > 0 ? Money::ofMinor($chargeCents, 'USD')->formatTo('en_US') : null;
        $depositLabel = $outstandingDeposit > 0
            ? Money::ofMinor($outstandingDeposit, 'USD')->formatTo('en_US')
            : ($requiredCents > 0 ? Money::ofMinor($requiredCents, 'USD')->formatTo('en_US') : null);

        [$headline, $body, $action] = $this->copy(
            $state,
            $depositLabel,
            $chargeLabel,
            $this->policy->schedulingBlockedByDeposit($repairOrder, $balance),
            $this->policy->requiredBeforeOrderingParts($repairOrder),
            $voluntary,
            $outstandingDeposit,
            $requiredCents,
        );

        return [
            'state' => $state,
            'required_deposit_cents' => $requiredCents,
            'outstanding_deposit_cents' => $outstandingDeposit,
            'collectible_cents' => $collectible,
            'charge_cents' => $chargeCents,
            'reserved_cents' => $reserved,
            'collected_cents' => $collectedCents,
            'approved_amount_cents' => $approvedCents,
            'approved_parts_cents' => $this->policy->approvedPartsSubtotalCents($repairOrder),
            'voluntary' => $voluntary,
            'show_payment' => $showPayment,
            'online_payments_available' => $online,
            'scheduling_blocked' => $this->policy->schedulingBlockedByDeposit($repairOrder, $balance),
            'required_before_ordering_parts' => $this->policy->requiredBeforeOrderingParts($repairOrder),
            'headline' => $headline,
            'body' => $body,
            'action_label' => $action,
            'blocking_message' => $this->blockingMessage($state, $processing, $availableCollectible, $online),
            'charge_label' => $chargeLabel,
        ];
    }

    public function chargeCents(RepairOrder $repairOrder, int $presentedApprovedCents): int
    {
        return (int) $this->forRepairOrder($repairOrder, $presentedApprovedCents)['charge_cents'];
    }

    public function blockingMessage(string $state, bool $processing, int $availableCollectible, bool $online): ?string
    {
        if (! $online) {
            return 'Online payments are not available for this shop. Contact the shop to pay.';
        }
        if ($processing) {
            return 'A payment is already in progress. Finish that payment or wait for it to complete before starting another.';
        }
        if ($state === 'paid_in_full' || $availableCollectible <= 0) {
            return 'This approved estimate is paid in full. There is nothing left to collect.';
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function copy(
        string $state,
        ?string $depositLabel,
        ?string $chargeLabel,
        bool $schedulingBlocked,
        bool $requiredBeforeOrderingParts,
        bool $voluntary,
        int $outstandingDepositCents = 0,
        int $requiredDepositCents = 0,
    ): array {
        return match ($state) {
            'no_deposit_required' => [
                'Thank you for approving your estimate.',
                $voluntary
                    ? 'No deposit is required. You may make an advance payment toward your approved repairs.'
                    : "We'll be in touch to coordinate your repairs.",
                $voluntary && $chargeLabel ? 'Pay toward approved repairs' : '',
            ],
            'deposit_requested_outstanding', 'deposit_partially_paid' => [
                $depositLabel
                    ? 'A deposit of '.$depositLabel.' has been requested for your approved repairs.'
                    : 'A deposit has been requested for your approved repairs.',
                $schedulingBlocked
                    ? 'This deposit is required before the approved work can be scheduled.'
                    : ($requiredBeforeOrderingParts
                        ? 'Your deposit allows us to order the necessary parts.'
                        : 'You can pay the requested deposit now, or contact the shop with questions.'),
                $chargeLabel ? 'Pay deposit '.$chargeLabel : 'Pay deposit',
            ],
            'payment_failed_or_canceled' => $outstandingDepositCents > 0
                ? [
                    $depositLabel
                        ? 'A deposit of '.$depositLabel.' has been requested for your approved repairs.'
                        : 'A deposit has been requested for your approved repairs.',
                    'The last deposit payment did not complete. You can try again, or contact the shop with questions.',
                    $chargeLabel ? 'Pay deposit '.$chargeLabel : 'Pay deposit',
                ]
                : [
                    'The last payment did not complete.',
                    $voluntary
                        ? 'You can try the advance payment again, or contact the shop with questions.'
                        : 'Contact the shop with questions.',
                    $voluntary && $chargeLabel
                        ? (($requiredDepositCents > 0 ? 'Pay remaining balance ' : 'Pay toward approved repairs '))
                            .$chargeLabel
                        : '',
                ],
            'deposit_satisfied', 'approved_balance_outstanding' => [
                'Thank you for approving your estimate.',
                $voluntary
                    ? 'Your deposit is satisfied. You may make an advance payment toward the remaining approved balance.'
                    : "We'll be in touch to coordinate your repairs.",
                $voluntary && $chargeLabel ? 'Pay remaining balance' : '',
            ],
            'payment_processing' => [
                'A payment is in progress.',
                $chargeLabel
                    ? 'You can finish the payment that is already open for this estimate.'
                    : 'Please wait for the current payment to finish before starting another.',
                $chargeLabel ? 'Continue payment '.$chargeLabel : '',
            ],
            'paid_in_full' => [
                'Payment received.',
                'Thank you — this approved estimate is paid in full.',
                '',
            ],
            'online_payments_unavailable' => $this->unavailableCopy(
                $depositLabel,
                $schedulingBlocked,
                $requiredBeforeOrderingParts,
                $outstandingDepositCents,
                $requiredDepositCents,
            ),
            default => [
                'Thank you for approving your estimate.',
                "We'll be in touch to coordinate your repairs.",
                '',
            ],
        };
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function unavailableCopy(
        ?string $depositLabel,
        bool $schedulingBlocked,
        bool $requiredBeforeOrderingParts,
        int $outstandingDepositCents,
        int $requiredDepositCents,
    ): array {
        if ($outstandingDepositCents > 0) {
            [$headline, $body] = $this->copy(
                'deposit_requested_outstanding',
                $depositLabel,
                null,
                $schedulingBlocked,
                $requiredBeforeOrderingParts,
                false,
            );

            return [
                $headline,
                $body.' Online payments are not available. Contact the shop to arrange payment.',
                '',
            ];
        }

        return [
            'Thank you for approving your estimate.',
            $requiredDepositCents > 0
                ? 'Online payments are not available. Contact the shop to arrange payment.'
                : "We'll be in touch to coordinate your repairs. Online payments are not available. Contact the shop to arrange payment.",
            '',
        ];
    }
}
