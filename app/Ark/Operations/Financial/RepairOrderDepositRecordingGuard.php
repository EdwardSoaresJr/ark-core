<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Brick\Money\Money;
use Illuminate\Validation\ValidationException;

final class RepairOrderDepositRecordingGuard
{
    public function __construct(
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderDefaultDepositCalculator $defaultDepositCalculator,
    ) {}

    /**
     * Remaining suggested deposit before another ledger entry would exceed shop policy.
     * Null when default deposit policy is disabled or has no amount.
     *
     * Pass a request-scoped {@see BalanceDueResult} when settlement was already projected
     * (e.g. RO show presenter) so this does not re-query invoice/ledger.
     */
    public function remainingSuggestedDepositCents(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
    ): ?int {
        $defaultDeposit = $this->defaultDepositCalculator->forRepairOrder($repairOrder);

        if (! $defaultDeposit->enabled || ! $defaultDeposit->hasAmount()) {
            return null;
        }

        $unappliedDepositsCents = ($balance ?? $this->balanceDue->forRepairOrder($repairOrder))
            ->unappliedDepositsCents;

        return max(0, $defaultDeposit->totalCents - $unappliedDepositsCents);
    }

    public function suggestedDepositSatisfied(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
    ): bool {
        $remaining = $this->remainingSuggestedDepositCents($repairOrder, $balance);

        return $remaining !== null && $remaining === 0;
    }

    /**
     * Remaining approved work the customer still owes today (pre-invoice).
     */
    public function remainingCollectableDepositCents(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
        ?FinancialPositionProjection $position = null,
    ): int {
        $balance ??= $this->balanceDue->forRepairOrder($repairOrder);

        if ($repairOrder->isTerminal() || $balance->hasIssuedInvoice) {
            return 0;
        }

        $position ??= FinancialPositionProjection::for($repairOrder);

        return max(0, $position->customerOwesTodayCents);
    }

    /**
     * Hard cap for the next deposit / advance payment.
     *
     * Authorized owe-today wins when present so advisors can collect a full
     * advance in one capture. When nothing is authorized yet, the shop
     * suggested remainder (recommended parts/diagnostics) may still be held
     * as an advance without implying approval.
     */
    public function remainingAllowedDepositCents(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
        ?FinancialPositionProjection $position = null,
    ): int {
        $collectable = $this->remainingCollectableDepositCents($repairOrder, $balance, $position);

        if ($collectable > 0) {
            return $collectable;
        }

        $suggestedRemaining = $this->remainingSuggestedDepositCents($repairOrder, $balance);

        return max(0, $suggestedRemaining ?? 0);
    }

    public function portalChargeCents(RepairOrder $repairOrder, int $approvedAmountCents): int
    {
        if ($approvedAmountCents <= 0 || $repairOrder->isTerminal()) {
            return 0;
        }

        $balance = $this->balanceDue->forRepairOrder($repairOrder);
        if ($balance->hasIssuedInvoice) {
            return 0;
        }

        $collected = $balance->unappliedDepositsCents
            + $balance->paymentsAppliedCents
            - $balance->refundsAppliedCents;

        return max(0, $approvedAmountCents - max(0, $collected));
    }

    /**
     * Amount a portal checkout may collect now. The recorded authorization
     * remains the historical deposit cap; current approved work and remaining
     * collectible balance decide what can still be charged.
     */
    public function portalCollectibleCents(RepairOrder $repairOrder, int $approvedAmountCents): int
    {
        $historicalCap = $this->portalChargeCents($repairOrder, $approvedAmountCents);
        if ($historicalCap <= 0) {
            return 0;
        }

        $currentApprovedCents = app(EstimateTotalsCalculator::class)
            ->approvedTotalsForRead($repairOrder)
            ->totalCents();
        if ($currentApprovedCents <= 0) {
            return 0;
        }

        $balance = $this->balanceDue->forRepairOrder($repairOrder);
        $collected = $balance->unappliedDepositsCents
            + $balance->paymentsAppliedCents
            - $balance->refundsAppliedCents;
        $currentRemaining = max(0, $currentApprovedCents - max(0, $collected));

        return min($historicalCap, $currentRemaining);
    }

    public function validateAmount(RepairOrder $repairOrder, int $amountCents): void
    {
        $remaining = $this->remainingAllowedDepositCents($repairOrder);

        if ($remaining === 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nothing left to collect as a deposit. The remaining balance is already covered.',
            ]);
        }

        if ($amountCents > $remaining) {
            throw ValidationException::withMessages([
                'amount' => sprintf(
                    'Amount exceeds what the customer still owes today (%s).',
                    Money::ofMinor($remaining, 'USD')->formatTo('en_US'),
                ),
            ]);
        }
    }
}
