<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Support\Collection;

/**
 * Line-level deposit calculation. Suggested deposits and the breakdown
 * use these lines so settings, the repair-order panel, and the modal share
 * one source.
 */
final class RepairOrderDefaultDepositCalculator
{
    public function __construct(
        private readonly DepositPolicyCalculation $calculation = new DepositPolicyCalculation,
    ) {}

    public function forRepairOrder(RepairOrder $repairOrder, ?ShopSettings $settings = null): RepairOrderDefaultDepositResult
    {
        $settings ??= ShopSettings::current();

        if (! $settings->depositSuggestionsEnabled()) {
            return new RepairOrderDefaultDepositResult(
                enabled: false,
                totalCents: 0,
                partsCents: 0,
                diagnosticsCents: 0,
            );
        }

        $repairOrder->loadMissing(['lines.concern', 'customer']);

        if ($this->billingClassExcluded($repairOrder, $settings)) {
            return new RepairOrderDefaultDepositResult(
                enabled: true,
                totalCents: 0,
                partsCents: 0,
                diagnosticsCents: 0,
            );
        }

        $workspace = $this->workspaceLines($repairOrder, $settings);
        $included = array_values(array_filter(
            $workspace,
            fn (RepairOrderDefaultDepositLine $line): bool => $line->includedByDefault,
        ));

        $partsCents = 0;
        $diagnosticsCents = 0;
        $laborCents = 0;

        foreach ($included as $line) {
            if ($line->category === 'part') {
                $partsCents += $line->amountCents;
            } elseif ($line->category === 'diagnostic') {
                $diagnosticsCents += $line->amountCents;
            } else {
                $laborCents += $line->amountCents;
            }
        }

        $candidateTotalCents = $this->candidateTotalCents($repairOrder);
        $totalCents = $this->applyThresholds(
            $partsCents + $diagnosticsCents + $laborCents,
            $partsCents,
            $candidateTotalCents,
            $settings,
        );

        if ($repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value) {
            $totalCents = 0;
        } elseif ($repairOrder->deposit_amount_kind === ShopDepositAmountKind::Fixed->value
            && $repairOrder->deposit_fixed_cents !== null
        ) {
            $totalCents = $this->fixedAmountCents(
                max(0, (int) $repairOrder->deposit_fixed_cents),
                $candidateTotalCents,
                $settings,
            );
        }

        return new RepairOrderDefaultDepositResult(
            enabled: true,
            totalCents: $totalCents,
            partsCents: $partsCents,
            diagnosticsCents: $diagnosticsCents + $laborCents,
            lines: $included,
        );
    }

    public function portalDepositCents(RepairOrder $repairOrder, int $approvedAmountCents, ?ShopSettings $settings = null): int
    {
        $result = $this->forRepairOrder($repairOrder, $settings);

        if (! $result->enabled || ! $result->hasAmount()) {
            return max(0, $approvedAmountCents);
        }

        if ($approvedAmountCents <= 0) {
            return $result->totalCents;
        }

        return min($result->totalCents, $approvedAmountCents);
    }

    /**
     * @return list<RepairOrderDefaultDepositLine>
     */
    public function workspaceLines(RepairOrder $repairOrder, ?ShopSettings $settings = null): array
    {
        $settings ??= ShopSettings::current();

        if (! $settings->depositSuggestionsEnabled()) {
            return [];
        }

        $repairOrder->loadMissing(['lines.concern']);

        $candidateLines = $this->depositCandidateLines($repairOrder->lines);
        $partsPercent = $repairOrder->deposit_parts_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_parts_percent))
            : $settings->depositCalculationPartsPercent();
        $laborPercent = $repairOrder->deposit_labor_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_labor_percent))
            : $settings->depositCalculationLaborPercent();
        $diagnosticPercent = $settings->depositCalculationDiagnosticPercent();
        if ($repairOrder->deposit_labor_percent !== null) {
            $diagnosticPercent = $laborPercent > 0 ? $laborPercent : $diagnosticPercent;
        }
        $includeTaxAndFees = $settings->depositCalculationIncludeTaxAndFees();
        $diagnosticKeys = $settings->defaultDepositDiagnosticLaborCategoryKeys();
        $lines = [];

        foreach ($candidateLines as $line) {
            if ($line->type === RepairOrderLineType::Part) {
                $included = $partsPercent > 0;
                $lines[] = $this->depositLine(
                    $line,
                    'part',
                    'Part',
                    includedByDefault: $included,
                    percent: $partsPercent,
                    includeTaxAndFees: $includeTaxAndFees,
                );
            }

            if (in_array($line->type, [RepairOrderLineType::Labor, RepairOrderLineType::Sublet, RepairOrderLineType::Package], true)) {
                $categoryKey = (string) ($line->labor_category_key ?? '');
                $categoryLabel = $settings->laborCategoryByKey($categoryKey)['name'] ?? $line->type->label();
                $isDiagnostic = $this->isDepositDiagnosticLine($line, $settings, $diagnosticKeys);
                $included = $isDiagnostic
                    ? $diagnosticPercent > 0
                    : $laborPercent > 0;
                $percent = $isDiagnostic ? $diagnosticPercent : $laborPercent;

                $lines[] = $this->depositLine(
                    $line,
                    $isDiagnostic ? 'diagnostic' : 'labor',
                    $categoryLabel,
                    includedByDefault: $included,
                    percent: $percent,
                    includeTaxAndFees: $includeTaxAndFees,
                );
            }
        }

        return $lines;
    }

    /**
     * Lines eligible for deposit quoting: Approved + Recommended (open sell path).
     * Excludes Draft / Deferred / Declined - those are not deposit conversation.
     *
     * @param  Collection<int, RepairOrderLine>  $lines
     * @return Collection<int, RepairOrderLine>
     */
    public function depositCandidateLines(Collection $lines): Collection
    {
        return $lines
            ->filter(function (RepairOrderLine $line): bool {
                $disposition = $line->concern?->disposition;

                if ($disposition === null) {
                    return true;
                }

                return in_array($disposition, [
                    RepairOrderConcernDisposition::Approved,
                    RepairOrderConcernDisposition::Recommended,
                ], true);
            })
            ->values();
    }

    private function depositLine(
        RepairOrderLine $line,
        string $category,
        string $categoryLabel,
        bool $includedByDefault,
        int $percent,
        bool $includeTaxAndFees,
    ): RepairOrderDefaultDepositLine {
        $discountCents = max(0, (int) $line->standing_discount_cents);
        $sellSubtotalCents = max(0, (int) $line->subtotal_cents - $discountCents);
        $taxCents = (int) $line->tax_cents;
        $shopFeeCents = (int) $line->shop_fee_cents;
        $selectionPercent = $percent > 0 ? $percent : 100;
        $amountCents = $this->calculation->lineContributionCents(
            $sellSubtotalCents,
            $taxCents,
            $shopFeeCents,
            $includedByDefault ? $percent : $selectionPercent,
            $includeTaxAndFees,
        );

        return new RepairOrderDefaultDepositLine(
            lineId: (int) $line->id,
            description: (string) $line->description,
            category: $category,
            categoryLabel: $categoryLabel,
            sellSubtotalCents: $sellSubtotalCents,
            taxCents: $includeTaxAndFees ? $taxCents : 0,
            shopFeeCents: $includeTaxAndFees ? $shopFeeCents : 0,
            amountCents: $amountCents,
            includedByDefault: $includedByDefault,
            discountCents: $discountCents,
            percent: $selectionPercent,
            includeTaxAndFees: $includeTaxAndFees,
        );
    }

    /**
     * @param  list<string>  $diagnosticKeys
     */
    private function isDepositDiagnosticLine(RepairOrderLine $line, ShopSettings $settings, array $diagnosticKeys): bool
    {
        if (! $settings->defaultDepositIncludeDiagnostics()) {
            return false;
        }

        if ($line->type !== RepairOrderLineType::Labor) {
            return false;
        }

        $concern = $line->concern;

        if ($concern?->recommendationIntent() !== RecommendationIntent::Diagnostic) {
            return false;
        }

        $categoryKey = (string) ($line->labor_category_key ?? '');

        return $categoryKey !== '' && in_array($categoryKey, $diagnosticKeys, true);
    }

    private function billingClassExcluded(RepairOrder $repairOrder, ShopSettings $settings): bool
    {
        $billingClassKey = $repairOrder->customer?->billingClassKey();

        return $billingClassKey !== null
            && in_array($billingClassKey, $settings->depositExcludedBillingClassKeys(), true);
    }

    private function candidateTotalCents(RepairOrder $repairOrder): int
    {
        return (int) $repairOrder->lines
            ->filter(function (RepairOrderLine $line): bool {
                $disposition = $line->concern?->disposition;

                return $disposition === null || in_array($disposition, [
                    RepairOrderConcernDisposition::Approved,
                    RepairOrderConcernDisposition::Recommended,
                ], true);
            })
            ->sum(fn (RepairOrderLine $line): int => (int) $line->total_cents);
    }

    private function applyThresholds(int $amountCents, int $partsCents, int $candidateTotalCents, ShopSettings $settings): int
    {
        if ($amountCents <= 0) {
            return 0;
        }

        if ($settings->depositMinApprovedRepairCents() > 0 && $candidateTotalCents < $settings->depositMinApprovedRepairCents()) {
            return 0;
        }

        if ($settings->depositMinApprovedPartsCents() > 0 && $partsCents < $settings->depositMinApprovedPartsCents()) {
            $amountCents = max(0, $amountCents - $partsCents);
        }

        if ($amountCents <= 0) {
            return 0;
        }

        if ($settings->depositMinAmountCents() > 0) {
            $amountCents = max($amountCents, $settings->depositMinAmountCents());
        }

        if ($settings->depositMaxAmountCents() > 0) {
            $amountCents = min($amountCents, $settings->depositMaxAmountCents());
        }

        return min($amountCents, max($candidateTotalCents, $amountCents));
    }

    private function fixedAmountCents(int $fixedCents, int $candidateTotalCents, ShopSettings $settings): int
    {
        if ($fixedCents <= 0) {
            return 0;
        }

        if ($settings->depositMinAmountCents() > 0) {
            $fixedCents = max($fixedCents, $settings->depositMinAmountCents());
        }

        if ($settings->depositMaxAmountCents() > 0) {
            $fixedCents = min($fixedCents, $settings->depositMaxAmountCents());
        }

        if ($candidateTotalCents > 0) {
            $fixedCents = min($fixedCents, $candidateTotalCents);
        }

        return $fixedCents;
    }
}
