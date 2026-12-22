<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Payments\CustomerDocumentAccessToken;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;

/**
 * Authoritative required-deposit policy. Suggestions, voluntary advances,
 * scheduling, parts ordering, and repair start stay separate from this amount.
 */
final class RepairOrderDepositPolicy
{
    public function __construct(
        private readonly RepairOrderDefaultDepositCalculator $defaultDepositCalculator,
        private readonly EstimateTotalsCalculator $totals,
        private readonly BalanceDueCalculator $balanceDue,
    ) {}

    public function mode(RepairOrder $repairOrder, ?ShopSettings $settings = null): ShopDepositPolicyMode
    {
        $override = ShopDepositPolicyMode::tryFrom((string) ($repairOrder->deposit_policy_override ?? ''));
        if ($override instanceof ShopDepositPolicyMode) {
            return $override;
        }

        return ($settings ?? ShopSettings::current())->depositPolicyMode();
    }

    public function requiredDepositCents(RepairOrder $repairOrder, ?ShopSettings $settings = null): int
    {
        return $this->requiredDepositCentsForBasis(
            $repairOrder,
            $this->approvedAmountCents($repairOrder),
            $this->approvedPartsSubtotalCents($repairOrder),
            $settings,
        );
    }

    public function projectedRequiredDepositCents(RepairOrder $repairOrder, ?ShopSettings $settings = null): int
    {
        if ($this->approvedAmountCents($repairOrder) > 0) {
            return $this->requiredDepositCents($repairOrder, $settings);
        }

        $recommended = $this->totals->recommendedTotalsForRead($repairOrder);

        return $this->requiredDepositCentsForBasis(
            $repairOrder,
            max(0, $recommended->totalCents()),
            max(0, $recommended->partsCents()),
            $settings,
        );
    }

    private function requiredDepositCentsForBasis(
        RepairOrder $repairOrder,
        int $basisTotalCents,
        int $basisPartsCents,
        ?ShopSettings $settings = null,
    ): int {
        $settings ??= ShopSettings::current();
        $requested = $this->explicitlyRequestedDepositCents($repairOrder);

        if ($repairOrder->requested_deposit_cents !== null) {
            return min(max(0, (int) $repairOrder->requested_deposit_cents), max($basisTotalCents, $requested));
        }

        return match ($this->mode($repairOrder, $settings)) {
            ShopDepositPolicyMode::None => 0,
            ShopDepositPolicyMode::Manual => $requested,
            ShopDepositPolicyMode::AutomaticParts => $this->automaticAmountCents(
                $settings,
                $this->automaticPartsBasisCents($repairOrder, $settings, $basisPartsCents),
                $basisTotalCents,
            ),
            ShopDepositPolicyMode::AutomaticTotal => $this->automaticAmountCents(
                $settings,
                $basisTotalCents,
                $basisTotalCents,
            ),
        };
    }

    public function outstandingRequiredDepositCents(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
    ): int {
        $required = $this->requiredDepositCents($repairOrder);
        if ($required <= 0) {
            return 0;
        }

        return max(0, $required - $this->collectedTowardDepositCents($repairOrder, $balance));
    }

    public function collectedTowardDepositCents(
        RepairOrder $repairOrder,
        ?BalanceDueResult $balance = null,
    ): int {
        $balance ??= $this->balanceDue->forRepairOrder($repairOrder);

        if ($balance->hasIssuedInvoice) {
            return max(0, $balance->collectedCents());
        }

        return max(0, $balance->unappliedDepositsCents + $balance->paymentsAppliedCents - $balance->refundsAppliedCents);
    }

    public function approvedAmountCents(RepairOrder $repairOrder): int
    {
        return max(0, $this->totals->approvedTotalsForRead($repairOrder)->totalCents());
    }

    public function approvedPartsSubtotalCents(RepairOrder $repairOrder): int
    {
        return max(0, $this->totals->approvedTotalsForRead($repairOrder)->partsCents());
    }

    public function explicitlyRequestedDepositCents(RepairOrder $repairOrder): int
    {
        if ($repairOrder->requested_deposit_cents !== null) {
            return max(0, (int) $repairOrder->requested_deposit_cents);
        }

        $tokenAmount = CustomerDocumentAccessToken::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('scope', CustomerDocumentAccessToken::SCOPE_PAY_DEPOSIT)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->value('amount_cents');

        return max(0, (int) $tokenAmount);
    }

    public function requiredBeforeScheduling(RepairOrder $repairOrder, ?ShopSettings $settings = null): bool
    {
        if ($repairOrder->deposit_required_before_scheduling !== null) {
            return (bool) $repairOrder->deposit_required_before_scheduling;
        }

        return ($settings ?? ShopSettings::current())->depositRequiredBeforeScheduling();
    }

    public function requiredBeforeOrderingParts(RepairOrder $repairOrder, ?ShopSettings $settings = null): bool
    {
        if ($repairOrder->deposit_required_before_ordering_parts !== null) {
            return (bool) $repairOrder->deposit_required_before_ordering_parts;
        }

        return ($settings ?? ShopSettings::current())->depositRequiredBeforeOrderingParts();
    }

    public function requiredBeforeStartingRepairs(RepairOrder $repairOrder, ?ShopSettings $settings = null): bool
    {
        if ($repairOrder->deposit_required_before_starting_repairs !== null) {
            return (bool) $repairOrder->deposit_required_before_starting_repairs;
        }

        return ($settings ?? ShopSettings::current())->depositRequiredBeforeStartingRepairs();
    }

    public function schedulingBlockedByDeposit(RepairOrder $repairOrder, ?BalanceDueResult $balance = null): bool
    {
        return $this->requiredBeforeScheduling($repairOrder)
            && $this->outstandingRequiredDepositCents($repairOrder, $balance) > 0;
    }

    public function recordRequestedDeposit(RepairOrder $repairOrder, int $amountCents): void
    {
        if ($amountCents <= 0) {
            return;
        }

        $repairOrder->forceFill([
            'requested_deposit_cents' => $amountCents,
        ])->save();
    }

    private function automaticPartsBasisCents(
        RepairOrder $repairOrder,
        ShopSettings $settings,
        int $approvedPartsCents,
    ): int {
        $suggested = $this->defaultDepositCalculator->forRepairOrder($repairOrder, $settings);
        if ($suggested->enabled && $suggested->hasAmount()) {
            return min($suggested->totalCents, max($approvedPartsCents, $suggested->partsCents));
        }

        return $approvedPartsCents;
    }

    private function automaticAmountCents(ShopSettings $settings, int $basisCents, int $approvedCents): int
    {
        $basisCents = max(0, $basisCents);
        $cap = max(0, $approvedCents);
        if ($basisCents <= 0 || $cap <= 0) {
            return 0;
        }

        $amount = match ($settings->depositAmountKind()) {
            ShopDepositAmountKind::Percent => (int) round($basisCents * ($settings->depositPercent() / 100)),
            ShopDepositAmountKind::Fixed => $settings->depositFixedCents(),
            ShopDepositAmountKind::Full => $basisCents,
        };

        return min($cap, max(0, $amount));
    }
}
