<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\RepairOrders\ApprovalForecastProjection;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\WorkCompletionAuthorization;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Support\Collection;

/**
 * Customer-facing estimate summary: approved and pending breakdowns plus projected total.
 *
 * Amounts come from EstimateTotalsCalculator read APIs. Declined and deferred work are excluded
 * from pending/projected. Presentation only.
 */
final class CustomerEstimateStatusAwareTotalsPresentation
{
    public function __construct(
        private readonly EstimateTotalsCalculator $calculator,
        private readonly WorkCompletionAuthorization $authorization,
        private readonly ApprovalForecastProjection $approvalForecast,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forRepairOrder(RepairOrder $repairOrder, ?ShopSettings $settings = null): array
    {
        return $this->forRepairOrderConcerns($repairOrder, null, $settings);
    }

    /**
     * @param  list<int>|null  $concernIds  When set, only those concerns contribute to the summary.
     * @return array<string, mixed>
     */
    public function forRepairOrderConcerns(
        RepairOrder $repairOrder,
        ?array $concernIds = null,
        ?ShopSettings $settings = null,
    ): array {
        $repairOrder->loadMissing(['lines.concern', 'concerns', 'customer']);
        $settings ??= $this->calculator->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $customerType = $repairOrder->customer?->customer_type;
        $allowed = $concernIds === null ? null : array_flip(array_map('intval', $concernIds));

        $approved = $this->calculator->approvedTotalsForRead($repairOrder);
        $pending = $this->calculator->recommendedTotalsForRead($repairOrder);

        if ($allowed !== null) {
            $approved = $this->totalsForConcernIds($repairOrder, $approved, $allowed, approved: true);
            $pending = $this->totalsForConcernIds($repairOrder, $pending, $allowed, approved: false);
        }

        $needsAuthorizationCents = $allowed === null
            ? $this->authorization->workOutsideApprovedSalesCents($repairOrder)
            : 0;
        $forecast = $this->approvalForecast->for($repairOrder);
        $pendingConcernCount = (int) ($forecast['pending_concern_count'] ?? 0);

        if ($allowed !== null) {
            $pendingConcernCount = $repairOrder->concerns
                ->filter(fn ($concern): bool => isset($allowed[(int) $concern->id])
                    && $concern->disposition === RepairOrderConcernDisposition::Recommended)
                ->count();
        }

        return $this->present(
            approved: $approved,
            pending: $pending,
            needsAuthorizationCents: $needsAuthorizationCents,
            settings: $settings,
            customerType: is_string($customerType) ? $customerType : null,
            pendingConcernCount: $pendingConcernCount,
        );
    }

    /**
     * @param  array<int, int>  $allowed
     */
    private function totalsForConcernIds(
        RepairOrder $repairOrder,
        EstimateTotals $fallback,
        array $allowed,
        bool $approved,
    ): EstimateTotals {
        $targetDisposition = $approved
            ? RepairOrderConcernDisposition::Approved
            : RepairOrderConcernDisposition::Recommended;

        /** @var Collection<int, RepairOrderLine> $lines */
        $lines = $repairOrder->lines
            ->filter(function (RepairOrderLine $line) use ($allowed, $targetDisposition): bool {
                $concernId = (int) ($line->repair_order_concern_id ?? $line->concern?->id ?? 0);

                return $concernId > 0
                    && isset($allowed[$concernId])
                    && ! $line->type->isNote()
                    && $line->concern?->disposition === $targetDisposition;
            })
            ->values();

        if ($lines->isEmpty()) {
            return new EstimateTotals(Collection::make(), [], 0, 0, 0, 0);
        }

        return $this->calculator->totalsForBillableLines($lines, $repairOrder);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function fromSnapshot(array $snapshot): array
    {
        $summary = $snapshot['customer_financial_summary'] ?? null;

        if (is_array($summary) && isset($summary['mode'])) {
            return $summary;
        }

        return self::legacyFromSnapshot($snapshot);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(
        EstimateTotals $approved,
        EstimateTotals $pending,
        int $needsAuthorizationCents,
        ShopSettings $settings,
        ?string $customerType,
        int $pendingConcernCount,
    ): array {
        $combinedDiscountCents = $approved->standingDiscountCents() + $pending->standingDiscountCents();
        $discountLabel = StandingDiscountPresentation::label($customerType, $combinedDiscountCents)
            ?? StandingDiscountPresentation::label($customerType, $approved->standingDiscountCents())
            ?? StandingDiscountPresentation::label($customerType, $pending->standingDiscountCents())
            ?? 'Discount';

        $hasApproved = $this->scopeHasMoney($approved);
        $hasPending = $this->scopeHasMoney($pending);
        $mode = match (true) {
            $hasApproved && $hasPending => 'mixed',
            $hasPending => 'pending_only',
            default => 'approved_only',
        };

        $showProjected = $mode === 'mixed' || $needsAuthorizationCents > 0;

        $approvedBreakdown = $hasApproved ? $this->scopeBreakdown(
            $approved,
            $settings,
            $discountLabel,
            ($mode === 'approved_only' && ! $showProjected) ? 'Total' : 'Approved total',
            finalEmphasis: $mode === 'approved_only' && ! $showProjected,
            columnLabel: 'Approved',
        ) : null;
        $pendingBreakdown = $hasPending ? $this->scopeBreakdown(
            $pending,
            $settings,
            $discountLabel,
            'Pending total',
            finalEmphasis: $mode === 'pending_only',
            columnLabel: 'Pending',
        ) : null;

        $projectedCents = $approved->totalCents() + $needsAuthorizationCents + $pending->totalCents();
        $formatter = fn (int $cents): string => $approved->format($cents);

        $projectedLabel = $pendingConcernCount === 1
            ? 'If this recommendation is approved'
            : 'If all pending work is approved';

        if ($needsAuthorizationCents > 0 && ! $hasPending) {
            $projectedLabel = 'If these changes are approved';
        }

        $discountNote = $combinedDiscountCents > 0 ? 'Discount applied at shop rates.' : null;

        return [
            'mode' => $mode,
            'show_side_by_side' => $mode === 'mixed',
            'discount_label' => $discountLabel,
            'fees_label' => 'Shop supplies',
            'tax_label' => CustomerEstimateTotalsPresentation::customerTaxLabel($settings),
            'approved' => $approvedBreakdown,
            'pending' => $pendingBreakdown,
            'needs_authorization_cents' => $needsAuthorizationCents,
            'needs_authorization' => $needsAuthorizationCents > 0 ? $formatter($needsAuthorizationCents) : null,
            'needs_authorization_label' => 'Changes awaiting your approval',
            'projected_cents' => $projectedCents,
            'projected' => $formatter($projectedCents),
            'projected_label' => $projectedLabel,
            'show_projected' => $showProjected,
            'combined_discount_cents' => $combinedDiscountCents,
            'combined_discount' => $formatter($combinedDiscountCents),
            'combined_fees_cents' => $approved->feesCents() + $pending->feesCents(),
            'combined_fees' => $formatter($approved->feesCents() + $pending->feesCents()),
            'combined_tax_cents' => $approved->taxCents() + $pending->taxCents(),
            'combined_tax' => $formatter($approved->taxCents() + $pending->taxCents()),
            'discount_note' => $discountNote,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scopeBreakdown(
        EstimateTotals $totals,
        ShopSettings $settings,
        string $discountLabel,
        string $totalLabel,
        bool $finalEmphasis,
        string $columnLabel,
    ): array {
        $breakdown = CustomerEstimateTotalsPresentation::fromEstimateTotals(
            $totals,
            $settings,
            $discountLabel,
        );
        $breakdown['total_label'] = $totalLabel;
        $breakdown['final_emphasis'] = $finalEmphasis;
        $breakdown['column_label'] = $columnLabel;
        $breakdown['discount_note'] = null;

        return $breakdown;
    }

    private function scopeHasMoney(EstimateTotals $totals): bool
    {
        return $totals->totalCents() > 0
            || $totals->grossLaborCents() > 0
            || $totals->grossPartsCents() > 0
            || $totals->standingDiscountCents() > 0
            || $totals->feesCents() > 0
            || $totals->taxCents() > 0;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private static function legacyFromSnapshot(array $snapshot): array
    {
        $totals = CustomerEstimateTotalsPresentation::fromSnapshotTotals(
            $snapshot['totals'] ?? [],
            data_get($snapshot, 'customer.customer_type'),
        );
        $forecast = is_array($snapshot['approval_forecast'] ?? null) ? $snapshot['approval_forecast'] : [];
        $approvedCents = (int) ($forecast['approved_cents'] ?? $totals['total_cents'] ?? 0);
        $pendingCents = (int) ($forecast['pending_cents'] ?? 0);
        $needsAuthorizationCents = (int) ($forecast['needs_authorization_cents'] ?? 0);
        $projectedCents = (int) ($forecast['projected_cents'] ?? ($approvedCents + $pendingCents + $needsAuthorizationCents));

        $totals['total_label'] = 'Approved total';
        $totals['final_emphasis'] = false;
        $totals['column_label'] = 'Approved';

        $hasPending = $pendingCents > 0;
        $mode = $hasPending && $approvedCents > 0 ? 'mixed' : ($hasPending ? 'pending_only' : 'approved_only');

        return [
            'mode' => $mode,
            'show_side_by_side' => false,
            'discount_label' => $totals['standing_discount_label'] ?? 'Discount',
            'fees_label' => $totals['fees_label'] ?? 'Shop supplies',
            'tax_label' => $totals['customer_tax_label'] ?? 'Sales tax',
            'approved' => $approvedCents > 0 || ! $hasPending ? $totals : null,
            'pending' => null,
            'needs_authorization_cents' => $needsAuthorizationCents,
            'needs_authorization' => $needsAuthorizationCents > 0
                ? ($forecast['needs_authorization_label'] ?? null)
                : null,
            'needs_authorization_label' => 'Changes awaiting your approval',
            'projected_cents' => $projectedCents,
            'projected' => $forecast['projected_label'] ?? $totals['total'] ?? null,
            'projected_label' => 'If all pending work is approved',
            'show_projected' => $hasPending || $needsAuthorizationCents > 0,
            'combined_discount_cents' => (int) ($totals['standing_discount_cents'] ?? 0),
            'combined_discount' => $totals['standing_discount'] ?? null,
            'combined_fees_cents' => (int) ($totals['fees_cents'] ?? 0),
            'combined_fees' => $totals['fees'] ?? null,
            'combined_tax_cents' => (int) ($totals['tax_cents'] ?? 0),
            'combined_tax' => $totals['tax'] ?? null,
            'legacy' => true,
        ];
    }
}
