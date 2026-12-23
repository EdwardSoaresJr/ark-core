<?php

namespace App\Ark\Operations\Financial;

/**
 * Authoritative automatic deposit math.
 *
 * Order:
 * 1. Billing-class exclusion returns zero.
 * 2. Eligible bases are approved net parts and approved net labor
 *    (labor includes sublet; packages follow the labor percentage).
 *    Standing discounts are already removed from those nets.
 * 3. Applicable taxes and fees are added to each included base only
 *    when the shop includes them.
 * 4. A minimum approved-parts threshold zeros the parts base when unmet.
 * 5. A minimum approved-repair threshold returns zero when unmet.
 * 6. Fixed-dollar deposits use the configured amount. Percentage deposits
 *    round each base independently to the nearest cent.
 * 7. A zero eligible calculation never becomes a required deposit, even
 *    when a minimum deposit amount is configured.
 * 8. A positive amount below the minimum is raised to the minimum.
 * 9. The maximum automatic amount caps a positive calculation.
 * 10. The result never exceeds the approved collectible total.
 */
final class DepositPolicyCalculation
{
    /**
     * @param  list<string>  $excludedBillingClassKeys
     */
    public function automaticCents(
        int $approvedPartsCents,
        int $approvedLaborCents,
        int $approvedPackageCents,
        int $approvedTaxCents,
        int $approvedFeeCents,
        int $approvedTotalCents,
        int $partsPercent,
        int $laborPercent,
        ShopDepositAmountKind $amountKind,
        int $fixedCents,
        bool $includeTaxAndFees,
        int $minApprovedPartsCents,
        int $minApprovedRepairCents,
        int $minDepositCents,
        int $maxDepositCents,
        array $excludedBillingClassKeys = [],
        ?string $billingClassKey = null,
    ): int {
        $approvedPartsCents = max(0, $approvedPartsCents);
        $approvedLaborCents = max(0, $approvedLaborCents);
        $approvedPackageCents = max(0, $approvedPackageCents);
        $approvedTaxCents = max(0, $approvedTaxCents);
        $approvedFeeCents = max(0, $approvedFeeCents);
        $approvedTotalCents = max(0, $approvedTotalCents);

        if ($billingClassKey !== null && in_array($billingClassKey, $excludedBillingClassKeys, true)) {
            return 0;
        }

        if ($minApprovedRepairCents > 0 && $approvedTotalCents < $minApprovedRepairCents) {
            return 0;
        }

        $partsBase = $approvedPartsCents;
        if ($minApprovedPartsCents > 0 && $approvedPartsCents < $minApprovedPartsCents) {
            $partsBase = 0;
        }

        $laborBase = $approvedLaborCents + $approvedPackageCents;
        if ($includeTaxAndFees) {
            [$partsTaxFees, $laborTaxFees] = $this->allocateTaxAndFees(
                $approvedPartsCents,
                $laborBase,
                $approvedTaxCents + $approvedFeeCents,
            );
            $partsBase += $partsTaxFees;
            $laborBase += $laborTaxFees;
        }

        $amount = $amountKind === ShopDepositAmountKind::Fixed
            ? max(0, $fixedCents)
            : $this->percentOf($partsBase, $partsPercent) + $this->percentOf($laborBase, $laborPercent);

        if ($amountKind !== ShopDepositAmountKind::Fixed && $partsBase <= 0 && $laborBase <= 0) {
            return 0;
        }

        if ($amountKind === ShopDepositAmountKind::Fixed && $partsBase <= 0 && $laborBase <= 0 && $approvedTotalCents <= 0) {
            return 0;
        }

        if ($amount <= 0) {
            return 0;
        }

        if ($minDepositCents > 0) {
            $amount = max($amount, $minDepositCents);
        }

        if ($maxDepositCents > 0) {
            $amount = min($amount, $maxDepositCents);
        }

        return min($amount, $approvedTotalCents);
    }

    public function percentOf(int $basisCents, int $percent): int
    {
        $percent = max(0, min(100, $percent));

        return (int) round(max(0, $basisCents) * ($percent / 100));
    }

    public function lineBasisCents(
        int $sellSubtotalCents,
        int $taxCents,
        int $shopFeeCents,
        bool $includeTaxAndFees,
    ): int {
        $basis = max(0, $sellSubtotalCents);

        if ($includeTaxAndFees) {
            $basis += max(0, $taxCents) + max(0, $shopFeeCents);
        }

        return $basis;
    }

    public function lineContributionCents(
        int $sellSubtotalCents,
        int $taxCents,
        int $shopFeeCents,
        int $percent,
        bool $includeTaxAndFees,
    ): int {
        return $this->percentOf(
            $this->lineBasisCents($sellSubtotalCents, $taxCents, $shopFeeCents, $includeTaxAndFees),
            $percent,
        );
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function allocateTaxAndFees(int $partsCents, int $laborCents, int $taxAndFeeCents): array
    {
        $taxAndFeeCents = max(0, $taxAndFeeCents);
        $partsCents = max(0, $partsCents);
        $laborCents = max(0, $laborCents);
        $base = $partsCents + $laborCents;

        if ($taxAndFeeCents <= 0 || $base <= 0) {
            return [0, 0];
        }

        $partsShare = (int) round($taxAndFeeCents * ($partsCents / $base));

        return [$partsShare, $taxAndFeeCents - $partsShare];
    }
}
