<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Payments\CustomerDocumentAccessToken;
use App\Ark\Operations\RepairOrders\EstimateTotals;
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
        private readonly DepositPolicyCalculation $calculation,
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
        $approved = $this->approvedTotals($repairOrder);

        return $this->requiredDepositCentsForBasis(
            $repairOrder,
            $approved,
            $settings,
            useSnapshot: true,
        );
    }

    public function projectedRequiredDepositCents(RepairOrder $repairOrder, ?ShopSettings $settings = null): int
    {
        if ($this->approvedAmountCents($repairOrder) > 0) {
            return $this->requiredDepositCents($repairOrder, $settings);
        }

        return $this->requiredDepositCentsForBasis(
            $repairOrder,
            $this->totals->recommendedTotalsForRead($repairOrder),
            $settings,
            useSnapshot: false,
        );
    }

    public function suggestedDepositCents(RepairOrder $repairOrder, ?ShopSettings $settings = null): int
    {
        return $this->defaultDepositCalculator->forRepairOrder($repairOrder, $settings)->totalCents;
    }

    public function calculatedDepositCents(RepairOrder $repairOrder, ?ShopSettings $settings = null): int
    {
        return $this->suggestedDepositCents($repairOrder, $settings);
    }

    public function freezeRequiredDepositSnapshot(RepairOrder $repairOrder, ?ShopSettings $settings = null): void
    {
        $approvedCents = $this->approvedAmountCents($repairOrder);
        if ($approvedCents <= 0) {
            return;
        }

        $repairOrder->forceFill([
            'required_deposit_snapshot_cents' => $this->requiredDepositCentsForBasis(
                $repairOrder,
                $this->approvedTotals($repairOrder),
                $settings,
                useSnapshot: false,
            ),
            'required_deposit_snapshot_approved_cents' => $approvedCents,
        ])->save();
    }

    public function freezeOpenRequiredDepositSnapshots(?ShopSettings $settings = null): void
    {
        RepairOrder::query()
            ->whereNull('required_deposit_snapshot_cents')
            ->orderBy('id')
            ->each(function (RepairOrder $repairOrder) use ($settings): void {
                $this->freezeRequiredDepositSnapshot($repairOrder, $settings);
            });
    }

    private function requiredDepositCentsForBasis(
        RepairOrder $repairOrder,
        EstimateTotals $basis,
        ?ShopSettings $settings = null,
        bool $useSnapshot = true,
    ): int {
        $settings ??= ShopSettings::current();
        $basisTotalCents = max(0, $basis->totalCents());
        $requested = $this->explicitlyRequestedDepositCents($repairOrder);

        if ($repairOrder->requested_deposit_cents !== null) {
            return min(max(0, (int) $repairOrder->requested_deposit_cents), max($basisTotalCents, $requested));
        }

        if ($repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value) {
            return 0;
        }

        if (
            $useSnapshot
            && $repairOrder->required_deposit_snapshot_cents !== null
            && (int) ($repairOrder->required_deposit_snapshot_approved_cents ?? 0) === $basisTotalCents
        ) {
            return min(max(0, (int) $repairOrder->required_deposit_snapshot_cents), $basisTotalCents);
        }

        return $this->liveCalculatedDepositCents($repairOrder, $basis, $settings);
    }

    private function liveCalculatedDepositCents(
        RepairOrder $repairOrder,
        EstimateTotals $basis,
        ?ShopSettings $settings = null,
    ): int {
        $settings ??= ShopSettings::current();
        $basisTotalCents = max(0, $basis->totalCents());
        $mode = $this->mode($repairOrder, $settings);

        return match ($mode) {
            ShopDepositPolicyMode::None => 0,
            ShopDepositPolicyMode::Manual => $this->explicitlyRequestedDepositCents($repairOrder),
            ShopDepositPolicyMode::AutomaticParts => $this->legacyAutomaticAmountCents(
                $settings,
                $this->legacyAutomaticPartsBasisCents($repairOrder, $settings, max(0, $basis->partsCents())),
                $basisTotalCents,
            ),
            ShopDepositPolicyMode::AutomaticTotal => $this->legacyAutomaticAmountCents(
                $settings,
                $basisTotalCents,
                $basisTotalCents,
            ),
            ShopDepositPolicyMode::Automatic => $this->automaticAmountCents($repairOrder, $basis, $settings),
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

        // Unapplied deposits already net deposit refunds. Subtracting refunds again
        // would understate money still held toward the deposit.
        return max(0, $balance->unappliedDepositsCents + $balance->paymentsAppliedCents);
    }

    public function approvedAmountCents(RepairOrder $repairOrder): int
    {
        return max(0, $this->totals->approvedTotalsForRead($repairOrder)->totalCents());
    }

    public function approvedPartsSubtotalCents(RepairOrder $repairOrder): int
    {
        return max(0, $this->totals->approvedTotalsForRead($repairOrder)->partsCents());
    }

    public function approvedLaborSubtotalCents(RepairOrder $repairOrder): int
    {
        return max(0, $this->totals->approvedTotalsForRead($repairOrder)->laborCents());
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

        $this->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);
    }

    private function approvedTotals(RepairOrder $repairOrder): EstimateTotals
    {
        return $this->totals->approvedTotalsForRead($repairOrder);
    }

    private function automaticAmountCents(
        RepairOrder $repairOrder,
        EstimateTotals $basis,
        ShopSettings $settings,
    ): int {
        $repairOrder->loadMissing('customer');
        $amountKind = ShopDepositAmountKind::tryFrom((string) ($repairOrder->deposit_amount_kind ?? ''))
            ?? $settings->depositAmountKind();

        $partsPercent = $repairOrder->deposit_parts_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_parts_percent))
            : $settings->depositPartsPercent();
        $laborPercent = $repairOrder->deposit_labor_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_labor_percent))
            : $settings->depositLaborPercent();
        $fixedCents = $repairOrder->deposit_fixed_cents !== null
            ? max(0, (int) $repairOrder->deposit_fixed_cents)
            : $settings->depositFixedCents();

        if ($amountKind === ShopDepositAmountKind::Full) {
            $amountKind = ShopDepositAmountKind::Percent;
            if ($repairOrder->deposit_parts_percent === null && $settings->deposit_parts_percent === null) {
                $partsPercent = 100;
            }
            if ($repairOrder->deposit_labor_percent === null && $settings->deposit_labor_percent === null) {
                $laborPercent = 100;
            }
        }

        return $this->calculation->automaticCents(
            approvedPartsCents: max(0, $basis->partsCents()),
            approvedLaborCents: max(0, $basis->laborCents()),
            approvedPackageCents: max(0, $basis->packageCents()),
            approvedTaxCents: max(0, $basis->taxCents()),
            approvedFeeCents: max(0, $basis->feesCents()),
            approvedTotalCents: max(0, $basis->totalCents()),
            partsPercent: $partsPercent,
            laborPercent: $laborPercent,
            amountKind: $amountKind,
            fixedCents: $fixedCents,
            includeTaxAndFees: $settings->depositIncludeTaxAndFees(),
            minApprovedPartsCents: $settings->depositMinApprovedPartsCents(),
            minApprovedRepairCents: $settings->depositMinApprovedRepairCents(),
            minDepositCents: $settings->depositMinAmountCents(),
            maxDepositCents: $settings->depositMaxAmountCents(),
            excludedBillingClassKeys: $settings->depositExcludedBillingClassKeys(),
            billingClassKey: $repairOrder->customer?->billingClassKey(),
        );
    }

    private function legacyAutomaticPartsBasisCents(
        RepairOrder $repairOrder,
        ShopSettings $settings,
        int $approvedPartsCents,
    ): int {
        $repairOrder->loadMissing(['lines.concern']);
        $basisCents = 0;
        foreach ($this->defaultDepositCalculator->workspaceLines($repairOrder, $settings) as $line) {
            if (! $line->includedByDefault) {
                continue;
            }

            $basisCents += $line->sellSubtotalCents + $line->taxCents + $line->shopFeeCents;
        }

        if ($basisCents > 0) {
            return min($basisCents, max($approvedPartsCents, $basisCents));
        }

        return $approvedPartsCents;
    }

    private function legacyAutomaticAmountCents(ShopSettings $settings, int $basisCents, int $approvedCents): int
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
