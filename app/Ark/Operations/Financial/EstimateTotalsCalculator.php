<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\EstimatePricing\CommercialPricingProfile;
use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\EstimatePricing\FinancialTreatmentResolver;
use App\Ark\Operations\EstimatePricing\ResolvedFinancialTreatment;
use App\Ark\Operations\EstimatePricing\ShopFeeProfile;
use App\Ark\Operations\EstimatePricing\TaxProfile;
use App\Ark\Operations\RepairOrders\ApprovedWorkScope;
use App\Ark\Operations\RepairOrders\ConcernBillingPosture;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\WorkCompletionAuthorization;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Collection;

class EstimateTotalsCalculator
{
    /**
     * Persist authoritative line totals. Call from write paths after estimate mutations.
     */
    public function ensureFinancialTotalsAreCurrent(RepairOrder $repairOrder): void
    {
        if ($repairOrder->isTerminal()) {
            return;
        }

        $this->recalculateRepairOrder($repairOrder);
    }

    /**
     * @return int Number of repair orders recalculated.
     */
    public function recalculateLivingRepairOrders(): int
    {
        $recalculated = 0;

        RepairOrder::query()
            ->where('status', '!=', RepairOrderStatus::Closed->value)
            ->with('lines')
            ->orderBy('id')
            ->chunkById(100, function ($repairOrders) use (&$recalculated): void {
                foreach ($repairOrders as $repairOrder) {
                    $this->recalculateRepairOrder($repairOrder);
                    $recalculated++;
                }
            });

        return $recalculated;
    }

    public function totalsFor(RepairOrder $repairOrder): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $billableLines = $this->billableLines($repairOrder->lines);

        return $this->totalsForLines($repairOrder->lines, $billableLines, $settings);
    }

    /** Final invoice authority: approved disposition work only. */
    public function totalsForApprovedWork(RepairOrder $repairOrder): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern']);
        $this->recalculateRepairOrder($repairOrder);
        $repairOrder->load(['lines.concern']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $approvedLines = $this->approvedInvoiceableLines($repairOrder);

        return $this->totalsForLines($approvedLines, $approvedLines, $settings);
    }

    public function hasApprovedInvoiceableWork(RepairOrder $repairOrder): bool
    {
        $repairOrder->loadMissing(['lines.concern']);

        return $this->approvedInvoiceableLines($repairOrder)->isNotEmpty();
    }

    /**
     * Read-only approved-work totals for display projections (header / estimate
     * money). Mirrors totalsForApprovedWork() but GET-safe: it reads persisted
     * line totals and never recalculates or persists. Final invoice authority
     * stays with totalsForApprovedWork() (which recalculates before posting).
     */
    public function approvedTotalsForRead(RepairOrder $repairOrder): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $approvedLines = $this->approvedInvoiceableLines($repairOrder);

        return $this->totalsForLines($approvedLines, $approvedLines, $settings);
    }

    /**
     * Read-only "waiting on a decision" totals - recommended work the customer
     * has not yet approved or declined. Deferred opportunity (ARO); GET-safe.
     * Distinct from the estimate total, which drops recommended work once any
     * work is approved (see RepairOrderConcernDisposition::countsTowardEstimateTotal).
     */
    public function recommendedTotalsForRead(RepairOrder $repairOrder): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern', 'customer']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $recommendedLines = $repairOrder->lines
            ->filter(fn (RepairOrderLine $line): bool => $line->concern?->disposition === RepairOrderConcernDisposition::Recommended
                && ! $line->type->isNote())
            ->values();

        return $this->totalsForLines($recommendedLines, $recommendedLines, $settings);
    }

    /**
     * Read-only declined-work totals - customer declined lines. GET-safe.
     */
    public function declinedTotalsForRead(RepairOrder $repairOrder): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern', 'customer']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $declinedLines = $repairOrder->lines
            ->filter(fn (RepairOrderLine $line): bool => $line->concern?->disposition === RepairOrderConcernDisposition::Declined
                && ! $line->type->isNote())
            ->values();

        return $this->totalsForLines($declinedLines, $declinedLines, $settings);
    }

    /**
     * Read-only totals for an explicit billable line set (presentation scopes).
     *
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    public function totalsForBillableLines(Collection $lines, RepairOrder $repairOrder): EstimateTotals
    {
        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $billable = $lines
            ->filter(fn (RepairOrderLine $line): bool => ! $line->type->isNote())
            ->values();

        return $this->totalsForLines($billable, $billable, $settings);
    }

    /**
     * Read-only deferred-work totals. GET-safe.
     */
    public function deferredTotalsForRead(RepairOrder $repairOrder): EstimateTotals
    {
        return $this->dispositionTotalsForRead($repairOrder, RepairOrderConcernDisposition::Deferred);
    }

    /**
     * Read-only draft totals. Draft is not customer-facing. GET-safe.
     */
    public function draftTotalsForRead(RepairOrder $repairOrder): EstimateTotals
    {
        return $this->dispositionTotalsForRead($repairOrder, RepairOrderConcernDisposition::Draft);
    }

    private function dispositionTotalsForRead(RepairOrder $repairOrder, RepairOrderConcernDisposition $disposition): EstimateTotals
    {
        $repairOrder->loadMissing(['lines.concern', 'customer']);

        $settings = $this->settingsWithTaxOverlay($repairOrder, ShopSettings::current());
        $lines = $repairOrder->lines
            ->filter(fn (RepairOrderLine $line): bool => $line->concern?->disposition === $disposition
                && ! $line->type->isNote())
            ->values();

        return $this->totalsForLines($lines, $lines, $settings);
    }

    /**
     * @return Collection<int, RepairOrderLine>
     */
    private function approvedInvoiceableLines(RepairOrder $repairOrder): Collection
    {
        $repairOrder->loadMissing(['lines.concern']);
        $authorization = app(WorkCompletionAuthorization::class);
        $coveredLaborAndParts = $authorization->customerApprovedLaborAndPartIdSet($repairOrder);
        // Prefer recorded amounts for every covered line — not only raised ones — so a
        // fee/tax reallocation caused by an unrelated edit cannot shrink authorization.
        $recordedApproved = $authorization->approvedRecordedAmountsForCoveredLines($repairOrder);
        $settings = ShopSettings::current();
        // While any covered line sits above its recorded ceiling, fee/tax reallocations on
        // siblings must not shrink authorization (F-FIN-01). With no such increase, a fee/tax
        // drop (e.g. Customer Pay → warranty) may bill the lower living amounts.
        $holdFeeTaxDrift = $this->coveredLineRaisedAboveRecordedApproval($repairOrder->lines, $recordedApproved);

        return $repairOrder->lines
            ->filter(function (RepairOrderLine $line) use ($coveredLaborAndParts): bool {
                if ($line->concern?->disposition !== RepairOrderConcernDisposition::Approved || $line->type->isNote()) {
                    return false;
                }

                if ($line->isPart() || $line->type->isLabor()) {
                    return isset($coveredLaborAndParts[(int) $line->id]);
                }

                return true;
            })
            ->map(fn (RepairOrderLine $line): RepairOrderLine => isset($recordedApproved[(int) $line->id])
                ? $this->approvedCopyOfLine($line, $recordedApproved[(int) $line->id], $settings, $holdFeeTaxDrift)
                : $line)
            ->values();
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     * @param  array<int, array{subtotal_cents: int, amounts: array{total_cents: int}|null}>  $recordedApproved
     */
    private function coveredLineRaisedAboveRecordedApproval(Collection $lines, array $recordedApproved): bool
    {
        foreach ($lines as $line) {
            $approved = $recordedApproved[(int) $line->id] ?? null;
            if ($approved === null) {
                continue;
            }

            $approvedTotal = $approved['amounts'] !== null
                ? (int) $approved['amounts']['total_cents']
                : (int) $approved['subtotal_cents'];

            if ($approved['amounts'] !== null && (int) $line->total_cents > $approvedTotal) {
                return true;
            }

            if ($approved['amounts'] === null
                && app(WorkCompletionAuthorization::class)->approvalSubtotalCents($line) > $approvedTotal) {
                return true;
            }
        }

        return false;
    }

    /**
     * An unsaved copy of an approved line at what the customer approved. When the approval
     * kept every priced amount, the copy carries exactly those; otherwise it is the prorated portion.
     *
     * Intentional reductions of that line's own priced work (qty/price/subtotal/discount) may
     * bill below the record while living total stays at or under the ceiling. Once living total
     * exceeds the recorded authorized cents, the ceiling holds until supplemental approval —
     * even if a unit/qty component was cut earlier. Fee/tax-only drops freeze while another
     * covered line is raised (F-FIN-01); without such a raise they bill live (billing posture).
     *
     * @param  array{subtotal_cents: int, amounts: array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}|null}  $approved
     */
    public function approvedCopyOfLine(
        RepairOrderLine $line,
        array $approved,
        ?ShopSettings $settings = null,
        bool $holdFeeTaxDrift = true,
    ): RepairOrderLine {
        if ($approved['amounts'] === null) {
            return $this->approvedPortionOfLine($line, $approved['subtotal_cents'], $settings);
        }

        $amounts = $approved['amounts'];
        $approvedTotalCents = (int) $amounts['total_cents'];
        $livingTotalCents = (int) $line->total_cents;

        // Living above the recorded ceiling is always an unauthorized increase: hold the ceiling.
        if ($livingTotalCents > $approvedTotalCents) {
            return $this->frozenApprovedLineCopy($line, $amounts);
        }

        // Intentional priced-work cut (and living still at/under ceiling): bill the lower amount.
        if ($this->linePricedWorkReducedBelowApproval($line, $amounts)) {
            return $line;
        }

        // Exact match — no copy needed.
        if ($livingTotalCents === $approvedTotalCents
            && (int) $line->subtotal_cents === (int) $amounts['subtotal_cents']
            && (int) $line->shop_fee_cents === (int) $amounts['shop_fee_cents']
            && (int) $line->tax_cents === (int) $amounts['tax_cents']
            && (int) $line->standing_discount_cents === (int) $amounts['standing_discount_cents']) {
            return $line;
        }

        // Fee/tax-only change at/under the ceiling: freeze while an unapproved increase exists
        // elsewhere; otherwise bill living (e.g. warranty removed the shop fee).
        if ($holdFeeTaxDrift) {
            return $this->frozenApprovedLineCopy($line, $amounts);
        }

        return $line;
    }

    /**
     * @param  array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}  $amounts
     */
    private function frozenApprovedLineCopy(RepairOrderLine $line, array $amounts): RepairOrderLine
    {
        $copy = clone $line;
        $copy->setRawAttributes([...$line->getAttributes(), ...$amounts]);

        return $copy;
    }

    /**
     * True when this line's own priced work was reduced below the approval record.
     * Fee/tax-only changes (other lines moving a shared fee pool) are not reductions.
     *
     * @param  array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}  $amounts
     */
    private function linePricedWorkReducedBelowApproval(RepairOrderLine $line, array $amounts): bool
    {
        if ((int) $line->subtotal_cents < (int) $amounts['subtotal_cents']) {
            return true;
        }

        if ((int) $line->unit_price_cents < (int) $amounts['unit_price_cents']) {
            return true;
        }

        if ((int) $line->standing_discount_cents > (int) $amounts['standing_discount_cents']) {
            return true;
        }

        $liveQty = BigDecimal::of((string) $line->quantity);
        $approvedQty = BigDecimal::of((string) $amounts['quantity']);

        return $liveQty->isLessThan($approvedQty);
    }

    /**
     * An unsaved copy of a raised approved line, priced at the subtotal the customer approved.
     * Discount and shop fee shrink in proportion and tax is charged on the capped base.
     * The increase stays on the persisted line, outside approved sales and the invoice.
     */
    public function approvedPortionOfLine(RepairOrderLine $line, int $approvedSubtotalCents, ?ShopSettings $settings = null): RepairOrderLine
    {
        $currentSubtotalCents = (int) $line->subtotal_cents;

        if ($currentSubtotalCents <= $approvedSubtotalCents) {
            return $line;
        }

        $settings ??= ShopSettings::current();
        $scale = fn (int $cents): int => BigDecimal::of($cents)
            ->multipliedBy(max(0, $approvedSubtotalCents))
            ->dividedBy($currentSubtotalCents, 0, RoundingMode::HALF_UP)
            ->toInt();

        $standingDiscountCents = $scale((int) $line->standing_discount_cents);
        $shopFeeCents = $scale((int) $line->shop_fee_cents);
        $netSubtotalCents = max(0, $approvedSubtotalCents - $standingDiscountCents);
        $line->loadMissing('repairOrder');
        $taxSettings = $line->repairOrder instanceof RepairOrder
            ? $this->settingsWithTaxOverlay($line->repairOrder, $settings)
            : $settings;
        $shopFeeProfile = $line->repairOrder instanceof RepairOrder
            ? $line->repairOrder->pricingContext($settings)->shopFeeProfile()
            : null;
        $taxCents = $this->taxCents($line, $netSubtotalCents, $shopFeeCents, $taxSettings, $shopFeeProfile);

        $portion = clone $line;
        $portion->setRawAttributes([
            ...$line->getAttributes(),
            'subtotal_cents' => $approvedSubtotalCents,
            'standing_discount_cents' => $standingDiscountCents,
            'shop_fee_cents' => $shopFeeCents,
            'tax_cents' => $taxCents,
            'total_cents' => $netSubtotalCents + $taxCents + $shopFeeCents,
        ]);

        return $portion;
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $allLines
     * @param  Collection<int, RepairOrderLine>  $billableLines
     */
    private function totalsForLines(Collection $allLines, Collection $billableLines, ShopSettings $settings): EstimateTotals
    {
        // Concern headers show deferred/recommended money for scan, but never draft -
        // draft is unfinished authoring and must not look like it belongs on the bill.
        $concernMoneyLines = $allLines->filter(
            fn (RepairOrderLine $line): bool => $line->concern?->disposition !== RepairOrderConcernDisposition::Draft,
        )->values();

        return new EstimateTotals(
            lines: $allLines,
            concernSubtotals: $this->concernSubtotals($concernMoneyLines),
            laborCents: $this->subtotalCents($billableLines, RepairOrderLineType::Labor)
                + $this->subtotalCents($billableLines, RepairOrderLineType::Sublet),
            partsCents: $this->subtotalCents($billableLines, RepairOrderLineType::Part),
            feesCents: $this->subtotalCents($billableLines, RepairOrderLineType::Fee) + (int) $billableLines->sum('shop_fee_cents'),
            taxCents: (int) $billableLines->sum('tax_cents'),
            taxableSellCents: $this->taxableSellCents($billableLines, $settings),
            allocatedShopFeesCents: (int) $billableLines->sum('shop_fee_cents'),
            standingDiscountCents: (int) $billableLines->sum('standing_discount_cents'),
            grossLaborCents: $this->grossSubtotalCentsForLaborRollup($billableLines),
            grossPartsCents: $this->grossSubtotalCents($billableLines, RepairOrderLineType::Part),
            packageCents: $this->subtotalCents($billableLines, RepairOrderLineType::Package),
            grossPackageCents: $this->grossSubtotalCents($billableLines, RepairOrderLineType::Package),
        );
    }

    public function lineTotalCents(string|float|int $quantity, int $unitPriceCents): int
    {
        return BigDecimal::of((string) $quantity)
            ->multipliedBy($unitPriceCents)
            ->toScale(0, RoundingMode::HALF_UP)
            ->toInt();
    }

    /**
     * Selling subtotal for a line. Manual labor stores an exact charge in unit_price_cents
     * (pricing_mode=manual); hours stay on quantity and must not rescale that charge.
     */
    public function lineSellSubtotalCents(RepairOrderLine $line): int
    {
        if ($line->type->isNote()) {
            return 0;
        }

        if ($line->type->isLabor() && $line->pricing_mode === 'manual') {
            return max(0, (int) $line->unit_price_cents);
        }

        return $this->lineTotalCents($line->quantity ?? 0, (int) $line->unit_price_cents);
    }

    /**
     * @param  array{quantity?: string|float|int|null, unit_price_cents: int, pricing_mode?: string|null, type?: mixed}  $attributes
     */
    public function laborOrLineSubtotalCents(array $attributes, string|float|int $quantity): int
    {
        $type = $attributes['type'] ?? null;
        $isLabor = $type === RepairOrderLineType::Labor
            || $type === RepairOrderLineType::Labor->value
            || (is_string($type) && $type === 'labor');

        if ($isLabor && ($attributes['pricing_mode'] ?? null) === 'manual') {
            return max(0, (int) $attributes['unit_price_cents']);
        }

        return $this->lineTotalCents($quantity, (int) $attributes['unit_price_cents']);
    }

    public function unitPriceCents(string|float|int $unitPrice): int
    {
        return Money::of((string) $unitPrice, 'USD', roundingMode: RoundingMode::HALF_UP)
            ->getMinorAmount()
            ->toInt();
    }

    public function matrixSuggestedPriceCents(int $costCents, ?ShopSettings $settings = null, ?string $matrixKey = null): ?int
    {
        return $this->matrixSuggestionForCost($costCents, $settings, $matrixKey)['suggested_price_cents'] ?? null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function matrixSuggestedPriceCentsForRows(int $costCents, array $rows): ?int
    {
        if ($costCents < 0) {
            return null;
        }

        $costDollars = BigDecimal::of($costCents)->dividedBy(100, 2, RoundingMode::UNNECESSARY);

        foreach ($rows as $row) {
            $from = BigDecimal::of($row['min_cost']);
            $to = ($row['max_cost'] ?? null) === null || $row['max_cost'] === ''
                ? null
                : BigDecimal::of($row['max_cost']);

            if (! $costDollars->isGreaterThanOrEqualTo($from) || ($to !== null && $costDollars->isGreaterThan($to))) {
                continue;
            }

            return BigDecimal::of($costCents)
                ->multipliedBy(BigDecimal::one()->plus(BigDecimal::of($row['markup_percentage'])->dividedBy(100, 6, RoundingMode::HALF_UP)))
                ->toScale(0, RoundingMode::HALF_UP)
                ->toInt();
        }

        return null;
    }

    /**
     * @return array{
     *     matrix_key: string,
     *     matrix_name: string,
     *     markup_percentage: string|null,
     *     margin_percentage: string|null,
     *     suggested_price_cents: int,
     * }|null
     */
    /**
     * @param  array{key: string, name: string, rows: array<int, array<string, mixed>>}|null  $matrixOverride
     */
    public function matrixSuggestionForCost(
        int $costCents,
        ?ShopSettings $settings = null,
        ?string $matrixKey = null,
        ?array $matrixOverride = null,
    ): ?array {
        if ($costCents < 0) {
            return null;
        }

        $settings ??= ShopSettings::current();
        $matrix = $matrixOverride ?? $settings->partsMatrixByKey($matrixKey);

        if (! $matrix) {
            return null;
        }

        foreach ($matrix['rows'] as $row) {
            $suggestedPriceCents = $this->matrixSuggestedPriceCentsForRows($costCents, [$row]);

            if ($suggestedPriceCents === null) {
                continue;
            }

            return [
                'matrix_key' => $matrix['key'],
                'matrix_name' => $matrix['name'],
                'markup_percentage' => $row['markup_percentage'] ?? null,
                'margin_percentage' => $row['margin_percentage'] ?? null,
                'suggested_price_cents' => $suggestedPriceCents,
            ];
        }

        return null;
    }

    public function grossMarginPercentage(?int $costCents, int $sellCents, int $scale = 0): ?string
    {
        if ($costCents === null || $sellCents <= 0) {
            return null;
        }

        return BigDecimal::of($sellCents - $costCents)
            ->multipliedBy(100)
            ->dividedBy($sellCents, $scale, RoundingMode::HALF_UP)
            ->toScale($scale)
            ->__toString();
    }

    public function costMarkupPercentage(?int $costCents, int $sellCents): ?string
    {
        if ($costCents === null || $costCents <= 0 || $sellCents <= 0) {
            return null;
        }

        return rtrim(rtrim(
            BigDecimal::of($sellCents - $costCents)
                ->multipliedBy(100)
                ->dividedBy($costCents, 2, RoundingMode::HALF_UP)
                ->toScale(2)
                ->__toString(),
            '0',
        ), '.');
    }

    public function recalculateRepairOrder(RepairOrder $repairOrder): void
    {
        // Hard stop: terminal ROs never reprice from live or stamped rules.
        // Stored line cents remain the financial authority for closed/archived work.
        if ($repairOrder->isTerminal()) {
            return;
        }

        $repairOrder->load(['lines', 'customer', 'concerns']);

        $settings = ShopSettings::current();
        $pricingContext = $repairOrder->pricingContext($settings);
        $shopFeeProfile = $pricingContext->shopFeeProfile();
        $taxSettings = $this->settingsWithTaxOverlay($repairOrder, $settings, $pricingContext->taxProfile());

        if ($shopFeeProfile->enabled) {
            $repairOrder->lines
                ->filter(fn (RepairOrderLine $line): bool => $line->isAllocatedShopFeeRollupLine())
                ->each
                ->delete();

            $repairOrder->load('lines');
        }

        $subtotals = $repairOrder->lines
            ->mapWithKeys(fn (RepairOrderLine $line): array => [
                $line->id => $this->subtotalForLine($line),
            ]);
        $commercialProfile = $pricingContext->commercialProfile();
        $standingDiscounts = $this->standingDiscountAllocations(
            $repairOrder,
            $repairOrder->lines,
            $subtotals,
            $settings,
            $commercialProfile,
        );
        $netSubtotals = $subtotals->map(function (int $subtotal, int $lineId) use ($standingDiscounts): int {
            return max(0, $subtotal - ($standingDiscounts[$lineId] ?? 0));
        });
        $shopFees = $this->shopFeeAllocations(
            $repairOrder,
            $repairOrder->lines,
            $netSubtotals,
            $settings,
            $shopFeeProfile,
        );

        $taxProfile = $pricingContext->taxProfile() ?? TaxProfile::fromShopSettings($settings);
        $resolver = app(FinancialTreatmentResolver::class);
        $concernsById = $repairOrder->concerns->keyBy('id');
        $feeSettings = $this->settingsWithShopFeeProfile($settings, $shopFeeProfile);

        // Promote last_resolved components into tax_group_snapshot before resolve so catalog
        // edits cannot reprice explicit TAX_GROUP overrides through live ShopSettings.
        $this->promoteTaxGroupSnapshotsFromLastResolved($repairOrder);

        foreach ($repairOrder->lines as $line) {
            $subtotalCents = $subtotals[$line->id];
            $standingDiscountCents = $standingDiscounts[$line->id] ?? 0;
            $netSubtotalCents = max(0, $subtotalCents - $standingDiscountCents);
            $shopFeeCents = $shopFees[$line->id] ?? 0;
            $concern = $concernsById->get($line->repair_order_concern_id);
            $policyFeeEligible = $this->shopFeePolicyAllowsLine(
                $repairOrder,
                $line,
                $concernsById,
                $feeSettings,
            );
            $resolved = $resolver->resolve(
                $repairOrder,
                $concern,
                $line,
                $settings,
                $taxProfile,
                shopFeeEligibleByPolicy: $policyFeeEligible && $shopFeeProfile->appliesToLineType($line->type),
            );
            [$taxCents, $componentBreakdown] = $this->taxCentsForResolved(
                $netSubtotalCents,
                $shopFeeCents,
                $taxSettings,
                $shopFeeProfile,
                $resolved,
            );

            $snapshot = [
                'taxable' => $resolved->taxable,
                'combined_rate' => $resolved->combinedRate,
                'tax_source' => $resolved->taxSource,
                'tax_group_key' => $resolved->taxGroupKey,
                'tax_group_label' => $resolved->taxGroupLabel,
                'tax_cents' => $taxCents,
                'components' => $componentBreakdown,
                'shop_fee_eligible' => $resolved->shopFeeEligible,
                'shop_fee_source' => $resolved->shopFeeSource,
            ];

            $line->forceFill([
                'subtotal_cents' => $subtotalCents,
                'standing_discount_cents' => $standingDiscountCents,
                'tax_cents' => $taxCents,
                'shop_fee_cents' => $shopFeeCents,
                'financial_treatment' => $this->mergeFinancialLastResolved($line->financial_treatment, $snapshot),
                'total_cents' => $netSubtotalCents + $taxCents + $shopFeeCents,
            ])->save();
        }
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    public function billableEstimateLines(Collection $lines): Collection
    {
        return $this->billableLines($lines);
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    private function billableLines(Collection $lines): Collection
    {
        $hasApprovedWork = $lines->contains(
            fn (RepairOrderLine $line): bool => $line->concern?->disposition === RepairOrderConcernDisposition::Approved,
        );

        return $lines->filter(function (RepairOrderLine $line) use ($hasApprovedWork): bool {
            $disposition = $line->concern?->disposition;

            return $disposition === null || $disposition->countsTowardEstimateTotal($hasApprovedWork);
        })->values();
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    public function estimateSubtotalCents(Collection $lines): int
    {
        return (int) $lines->sum('total_cents');
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    public function concernSubtotalCents(Collection $lines, int $concernId): int
    {
        return $this->estimateSubtotalCents(
            $lines->where('repair_order_concern_id', $concernId),
        );
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     * @return array<int, int>
     */
    private function concernSubtotals(Collection $lines): array
    {
        return $lines
            ->groupBy('repair_order_concern_id')
            ->map(fn (Collection $concernLines): int => $this->estimateSubtotalCents($concernLines))
            ->all();
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    private function subtotalCents(Collection $lines, RepairOrderLineType $type): int
    {
        return (int) $lines
            ->where('type', $type)
            ->sum(fn (RepairOrderLine $line): int => $this->netSubtotalCents($line));
    }

    private function netSubtotalCents(RepairOrderLine $line): int
    {
        return max(0, $line->subtotal_cents - $line->standing_discount_cents);
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    private function grossSubtotalCentsForLaborRollup(Collection $lines): int
    {
        return (int) $lines
            ->filter(fn (RepairOrderLine $line): bool => $line->type->countsTowardLaborRollup())
            ->sum('subtotal_cents');
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    private function grossSubtotalCents(Collection $lines, RepairOrderLineType $type): int
    {
        return (int) $lines
            ->where('type', $type)
            ->sum('subtotal_cents');
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     */
    private function taxableSellCents(Collection $lines, ShopSettings $settings): int
    {
        if (! $settings->tax_enabled) {
            return 0;
        }

        return (int) $lines->sum(function (RepairOrderLine $line) use ($settings): int {
            $netSubtotalCents = $this->netSubtotalCents($line);

            if ($line->type->countsTowardLaborRollup() && $settings->taxable_labor) {
                return $netSubtotalCents;
            }

            // Packages follow labor tax posture - service package, not parts.
            if ($line->type->isPackage() && $settings->taxable_labor) {
                return $netSubtotalCents;
            }

            if ($line->type === RepairOrderLineType::Part && $settings->taxable_parts) {
                return $netSubtotalCents;
            }

            return 0;
        });
    }

    private function subtotalForLine(RepairOrderLine $line): int
    {
        return $this->lineSellSubtotalCents($line);
    }

    private function taxCents(
        RepairOrderLine $line,
        int $subtotalCents,
        int $shopFeeCents,
        ShopSettings $settings,
        ?ShopFeeProfile $shopFeeProfile = null,
    ): int {
        $line->loadMissing(['repairOrder.concerns', 'concern']);
        $repairOrder = $line->repairOrder;
        if (! $repairOrder instanceof RepairOrder) {
            return $this->legacyCombinedTaxCents($line, $subtotalCents, $shopFeeCents, $settings, $shopFeeProfile);
        }

        $pricingContext = $repairOrder->pricingContext($settings);
        $taxProfile = $pricingContext->taxProfile() ?? TaxProfile::fromShopSettings($settings);
        $taxSettings = $this->settingsWithTaxOverlay($repairOrder, $settings, $taxProfile);
        $policyFeeEligible = $this->shopFeePolicyAllowsLine(
            $repairOrder,
            $line,
            $repairOrder->concerns->keyBy('id'),
            $this->settingsWithShopFeeProfile($settings, $pricingContext->shopFeeProfile()),
        );
        $resolved = app(FinancialTreatmentResolver::class)->resolve(
            $repairOrder,
            $line->concern,
            $line,
            $settings,
            $taxProfile,
            shopFeeEligibleByPolicy: $policyFeeEligible,
        );

        return $this->taxCentsForResolved(
            $subtotalCents,
            $shopFeeCents,
            $taxSettings,
            $shopFeeProfile,
            $resolved,
        )[0];
    }

    /**
     * Persist frozen tax-group calculation inputs from prior calculator output only.
     * Does not read live ShopSettings (that would reintroduce the P1 integrity defect).
     */
    private function promoteTaxGroupSnapshotsFromLastResolved(RepairOrder $repairOrder): void
    {
        foreach ($repairOrder->concerns as $concern) {
            $treatment = FinancialTreatment::fromStored($concern->financial_treatment);
            if ($treatment->taxMode !== FinancialTreatment::TAX_GROUP || $treatment->taxGroupSnapshot !== []) {
                continue;
            }

            $promoted = FinancialTreatment::snapshotFromLastResolved(
                $treatment->taxGroupKey,
                $treatment->lastResolved,
            );
            if ($promoted === []) {
                continue;
            }

            $concern->forceFill([
                'financial_treatment' => array_filter([
                    ...($treatment->withTaxGroupSnapshot($promoted)->toStoredOverrides() ?? []),
                    'last_resolved' => $treatment->lastResolved === [] ? null : $treatment->lastResolved,
                ], static fn (mixed $value): bool => $value !== null),
            ])->save();
        }

        $repairOrder->unsetRelation('concerns');
        $repairOrder->load('concerns');

        foreach ($repairOrder->lines as $line) {
            $treatment = FinancialTreatment::fromStored($line->financial_treatment);
            if ($treatment->taxMode !== FinancialTreatment::TAX_GROUP || $treatment->taxGroupSnapshot !== []) {
                continue;
            }

            $promoted = FinancialTreatment::snapshotFromLastResolved(
                $treatment->taxGroupKey,
                $treatment->lastResolved,
            );
            if ($promoted === []) {
                continue;
            }

            $line->forceFill([
                'financial_treatment' => array_filter([
                    ...($treatment->withTaxGroupSnapshot($promoted)->toStoredOverrides() ?? []),
                    'last_resolved' => $treatment->lastResolved === [] ? null : $treatment->lastResolved,
                ], static fn (mixed $value): bool => $value !== null),
            ])->save();
        }

        $repairOrder->unsetRelation('lines');
        $repairOrder->load('lines');
    }

    /**
     * Freeze explicit TAX_GROUP treatments at the customer-authorization boundary.
     * Prefer last_resolved inputs; only fall back to the live catalog when no prior
     * calculation exists (first authorization of a freshly selected group).
     */
    public function freezeTaxGroupSnapshotsForAuthorization(RepairOrder $repairOrder, ShopSettings $settings): void
    {
        $repairOrder->loadMissing(['lines', 'concerns']);

        foreach ($repairOrder->concerns as $concern) {
            $treatment = FinancialTreatment::fromStored($concern->financial_treatment)
                ->withEnsuredTaxGroupSnapshot($settings);
            if ($treatment->taxMode !== FinancialTreatment::TAX_GROUP || $treatment->taxGroupSnapshot === []) {
                continue;
            }

            $concern->forceFill([
                'financial_treatment' => array_filter([
                    ...($treatment->toStoredOverrides() ?? []),
                    'last_resolved' => $treatment->lastResolved === [] ? null : $treatment->lastResolved,
                ], static fn (mixed $value): bool => $value !== null),
            ])->save();
        }

        foreach ($repairOrder->lines as $line) {
            $treatment = FinancialTreatment::fromStored($line->financial_treatment)
                ->withEnsuredTaxGroupSnapshot($settings);
            if ($treatment->taxMode !== FinancialTreatment::TAX_GROUP || $treatment->taxGroupSnapshot === []) {
                continue;
            }

            $line->forceFill([
                'financial_treatment' => array_filter([
                    ...($treatment->toStoredOverrides() ?? []),
                    'last_resolved' => $treatment->lastResolved === [] ? null : $treatment->lastResolved,
                ], static fn (mixed $value): bool => $value !== null),
            ])->save();
        }

        $repairOrder->unsetRelation('lines');
        $repairOrder->unsetRelation('concerns');
        $repairOrder->load(['lines', 'concerns']);
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>|null
     */
    private function mergeFinancialLastResolved(?array $stored, array $snapshot): ?array
    {
        $base = is_array($stored) ? $stored : [];
        unset($base['last_resolved']);
        $treatment = FinancialTreatment::fromStored($base);

        // Persist a frozen tax-group stamp from calculator outputs when missing so later
        // catalog edits cannot reprice through live ShopSettings resolution.
        if ($treatment->taxMode === FinancialTreatment::TAX_GROUP
            && $treatment->taxGroupSnapshot === []
            && is_array($snapshot['components'] ?? null)
            && $snapshot['components'] !== []) {
            $treatment = $treatment->withTaxGroupSnapshot(
                FinancialTreatment::buildTaxGroupSnapshot(
                    [
                        'key' => (string) ($snapshot['tax_group_key'] ?? $treatment->taxGroupKey ?? ''),
                        'name' => (string) ($snapshot['tax_group_label'] ?? 'Tax group'),
                        'taxable_labor' => true,
                        'taxable_parts' => true,
                        'taxable_shop_fees' => false,
                    ],
                    array_values(array_filter($snapshot['components'], 'is_array')),
                ),
            );
        }

        $overrides = $treatment->toStoredOverrides() ?? [];
        $overrides['last_resolved'] = $snapshot;

        return $overrides;
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    private function taxCentsForResolved(
        int $subtotalCents,
        int $shopFeeCents,
        ShopSettings $settings,
        ?ShopFeeProfile $shopFeeProfile,
        ResolvedFinancialTreatment $resolved,
    ): array {
        if (! $settings->tax_enabled || ! $resolved->taxable) {
            return [0, []];
        }

        $taxableBaseCents = $subtotalCents;
        $taxableShopFees = $shopFeeProfile?->taxable ?? (bool) $settings->taxable_shop_fees;

        if ($taxableShopFees && $shopFeeCents > 0) {
            $taxableBaseCents += $shopFeeCents;
        }

        if ($taxableBaseCents === 0) {
            return [0, []];
        }

        $components = $resolved->components;
        if ($components === []) {
            $total = BigDecimal::of($taxableBaseCents)
                ->multipliedBy($resolved->combinedRate !== '' ? $resolved->combinedRate : (string) $settings->default_tax_rate)
                ->dividedBy(100, 0, RoundingMode::HALF_UP)
                ->toInt();

            return [$total, [[
                'id' => 'combined',
                'name' => (string) ($settings->tax_label ?: 'Tax'),
                'rate' => (string) ($resolved->combinedRate ?: $settings->default_tax_rate),
                'jurisdiction_type' => 'other',
                'reporting_code' => null,
                'tax_cents' => $total,
            ]]];
        }

        $breakdown = [];
        $total = 0;
        foreach ($components as $component) {
            $piece = BigDecimal::of($taxableBaseCents)
                ->multipliedBy((string) ($component['rate'] ?? '0'))
                ->dividedBy(100, 0, RoundingMode::HALF_UP)
                ->toInt();
            $total += $piece;
            $breakdown[] = [
                'id' => (string) ($component['id'] ?? ''),
                'name' => (string) ($component['name'] ?? 'Tax'),
                'rate' => (string) ($component['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $component['reporting_code'] ?? null,
                'tax_cents' => $piece,
            ];
        }

        return [$total, $breakdown];
    }

    private function legacyCombinedTaxCents(
        RepairOrderLine $line,
        int $subtotalCents,
        int $shopFeeCents,
        ShopSettings $settings,
        ?ShopFeeProfile $shopFeeProfile = null,
    ): int {
        if (! $settings->tax_enabled) {
            return 0;
        }

        if ($line->type->countsTowardLaborRollup() && ! $settings->taxable_labor) {
            return 0;
        }

        if ($line->type->isPackage() && ! $settings->taxable_labor) {
            return 0;
        }

        if ($line->type === RepairOrderLineType::Part && ! $settings->taxable_parts) {
            return 0;
        }

        if (! $line->type->isTaxableBaseCandidate()) {
            return 0;
        }

        $taxableBaseCents = $subtotalCents;
        $taxableShopFees = $shopFeeProfile?->taxable ?? (bool) $settings->taxable_shop_fees;

        if ($taxableShopFees && $shopFeeCents > 0) {
            $taxableBaseCents += $shopFeeCents;
        }

        if ($taxableBaseCents === 0) {
            return 0;
        }

        return BigDecimal::of($taxableBaseCents)
            ->multipliedBy((string) $settings->default_tax_rate)
            ->dividedBy(100, 0, RoundingMode::HALF_UP)
            ->toInt();
    }

    private function shopFeeProfileFor(RepairOrder $repairOrder, ShopSettings $settings): ShopFeeProfile
    {
        return $repairOrder->pricingContext($settings)->shopFeeProfile();
    }

    private function commercialPricingProfileFor(RepairOrder $repairOrder, ShopSettings $settings): ?CommercialPricingProfile
    {
        return $repairOrder->pricingContext($settings)->commercialProfile();
    }

    /**
     * Overlay the stamped shop-fee profile onto live settings so posture/customer-type
     * rules keep working without reading later fee-setting edits.
     */
    private function settingsWithShopFeeProfile(ShopSettings $settings, ShopFeeProfile $profile): ShopSettings
    {
        $overlay = $settings->replicate();
        $overlay->shop_fee_enabled = $profile->enabled;
        $overlay->shop_fee_mode = $profile->mode;
        $overlay->shop_fee_rate = $profile->rate;
        $overlay->shop_fee_flat_cents = $profile->flatCents;
        $overlay->shop_fee_cap_cents = $profile->capCents;
        $overlay->shop_fee_applies_to = $profile->appliesTo;
        $overlay->taxable_shop_fees = $profile->taxable;

        return $overlay;
    }

    private function settingsWithTaxProfile(ShopSettings $settings, TaxProfile $profile): ShopSettings
    {
        $overlay = $settings->replicate();
        $overlay->tax_enabled = $profile->enabled;
        $overlay->tax_label = $profile->label;
        $overlay->default_tax_rate = $profile->rate;
        $overlay->taxable_labor = $profile->taxableLabor;
        $overlay->taxable_parts = $profile->taxableParts;
        $overlay->taxable_shop_fees = $profile->taxableShopFees;

        return $overlay;
    }

    /**
     * Settings view for documents and labels: tax fields come from the RO stamp
     * (or living fallback), never from a later live catalog edit alone.
     */
    public function settingsWithTaxOverlay(
        RepairOrder $repairOrder,
        ShopSettings $settings,
        ?TaxProfile $taxProfile = null,
    ): ShopSettings {
        $taxProfile ??= $repairOrder->pricingContext($settings)->taxProfile();

        return $taxProfile !== null
            ? $this->settingsWithTaxProfile($settings, $taxProfile)
            : $settings;
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     * @param  Collection<int, int>  $subtotals
     * @return array<int, int>
     */
    private function shopFeeAllocations(
        RepairOrder $repairOrder,
        Collection $lines,
        Collection $subtotals,
        ShopSettings $settings,
        ShopFeeProfile $shopFeeProfile,
    ): array {
        if (! $shopFeeProfile->enabled) {
            return [];
        }

        $feeSettings = $this->settingsWithShopFeeProfile($settings, $shopFeeProfile);
        $concernsById = $repairOrder->concerns->keyBy('id');

        // Do not pre-filter by appliesToLineType: explicit FEE_INCLUDE must win over
        // item-type defaults. shopFeesApplyToLine / resolver handle include|exclude|inherit.
        // Never allocate onto rollup fee lines (prevents recursive shop-fee calculations).
        $eligibleLines = $lines
            ->filter(fn (RepairOrderLine $line): bool => ! $line->isAllocatedShopFeeRollupLine())
            ->filter(fn (RepairOrderLine $line): bool => ($subtotals[$line->id] ?? 0) > 0)
            ->filter(fn (RepairOrderLine $line): bool => $this->shopFeesApplyToLine(
                $repairOrder,
                $line,
                $concernsById,
                $feeSettings,
                $shopFeeProfile,
            ))
            ->values();

        if ($eligibleLines->isEmpty()) {
            return [];
        }

        if ($shopFeeProfile->isFlat()) {
            // Flat per RO is itself the maximum; caps do not apply to this method.
            // Eligibility stays the historical percent/flat line set (no disposition filter).
            return $this->allocateFlatShopFee(
                $eligibleLines,
                $subtotals,
                $shopFeeProfile->flatCents ?? 0,
            );
        }

        if ($shopFeeProfile->isPerConcern()) {
            // Per-concern only. Percentage and flat-per-RO keep the historical line set.
            return $this->allocatePerConcernShopFee(
                $this->perConcernFeeEligibleLines($repairOrder, $eligibleLines, $concernsById),
                $subtotals,
                $shopFeeProfile->flatCents ?? 0,
                $shopFeeProfile->capCents,
            );
        }

        $rawFees = $eligibleLines->mapWithKeys(function (RepairOrderLine $line) use ($repairOrder, $subtotals, $concernsById, $feeSettings): array {
            $rate = $this->shopFeeRateForLine($repairOrder, $line, $concernsById, $feeSettings);

            if (BigDecimal::of($rate)->isZero()) {
                return [$line->id => 0];
            }

            return [
                $line->id => BigDecimal::of($subtotals[$line->id])
                    ->multipliedBy($rate)
                    ->dividedBy(100, 0, RoundingMode::HALF_UP)
                    ->toInt(),
            ];
        });

        if ($repairOrder->usesPerLineShopFees()) {
            return $this->perLineShopFees($rawFees, $shopFeeProfile->capCents);
        }

        $totalFeeCents = (int) $rawFees->sum();

        if ($shopFeeProfile->capCents !== null && $totalFeeCents > $shopFeeProfile->capCents) {
            $totalFeeCents = $shopFeeProfile->capCents;
        }

        if ($totalFeeCents === 0) {
            return [];
        }

        return $this->allocatePooledShopFee($eligibleLines, $subtotals, $totalFeeCents);
    }

    /**
     * Per-concern fee base (percentage/flat keep the historical unfiltered line set):
     * - declined / deferred / draft never count
     * - before any ApprovedWorkScope exists: recommended (or null) and Approved count
     *   so the pre-authorization estimate and first-authorization stamp see the same base
     * - after at least one scope exists: only Approved concerns count
     *   (recommended/unauthorized additions cannot raise the fee; a concern flipped to
     *   Approved during supplemental authorization counts before its scope row is written)
     *
     * @param  Collection<int, RepairOrderLine>  $eligibleLines
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     * @return Collection<int, RepairOrderLine>
     */
    private function perConcernFeeEligibleLines(
        RepairOrder $repairOrder,
        Collection $eligibleLines,
        Collection $concernsById,
    ): Collection {
        $hasRecordedScopes = ApprovedWorkScope::query()
            ->where('repair_order_id', $repairOrder->id)
            ->exists();

        if ($hasRecordedScopes) {
            return $eligibleLines
                ->filter(function (RepairOrderLine $line) use ($concernsById): bool {
                    return $concernsById->get($line->repair_order_concern_id)?->disposition
                        === RepairOrderConcernDisposition::Approved;
                })
                ->values();
        }

        return $eligibleLines
            ->filter(function (RepairOrderLine $line) use ($concernsById): bool {
                $disposition = $concernsById->get($line->repair_order_concern_id)?->disposition;

                return $disposition === null
                    || $disposition === RepairOrderConcernDisposition::Recommended
                    || $disposition === RepairOrderConcernDisposition::Approved;
            })
            ->values();
    }

    /**
     * Flat dollar fee once per RO, spread across eligible lines by subtotal share.
     *
     * @param  Collection<int, RepairOrderLine>  $eligibleLines
     * @param  Collection<int, int>  $subtotals
     * @return array<int, int>
     */
    private function allocateFlatShopFee(
        Collection $eligibleLines,
        Collection $subtotals,
        int $flatCents,
    ): array {
        $totalFeeCents = max(0, $flatCents);

        if ($totalFeeCents === 0) {
            return [];
        }

        return $this->allocatePooledShopFee($eligibleLines, $subtotals, $totalFeeCents);
    }

    /**
     * Fixed dollars once per eligible concern on that concern's lines (not pooled across the RO).
     * Cap applies to the aggregate of those concern fees. Concerns are charged in ascending id
     * order so earlier authorized concerns keep their full per-concern amount and a later
     * concern under a binding cap receives only the remaining room (supplemental auth).
     *
     * @param  Collection<int, RepairOrderLine>  $eligibleLines
     * @param  Collection<int, int>  $subtotals
     * @return array<int, int>
     */
    private function allocatePerConcernShopFee(
        Collection $eligibleLines,
        Collection $subtotals,
        int $flatCentsPerConcern,
        ?int $capCents,
    ): array {
        $perConcernCents = max(0, $flatCentsPerConcern);

        if ($perConcernCents === 0) {
            return [];
        }

        $linesByConcernId = $eligibleLines
            ->filter(fn (RepairOrderLine $line): bool => $line->repair_order_concern_id !== null)
            ->groupBy(fn (RepairOrderLine $line): int => (int) $line->repair_order_concern_id)
            ->sortKeys();

        if ($linesByConcernId->isEmpty()) {
            return [];
        }

        $allocated = [];
        $remainingCapCents = $capCents;

        foreach ($linesByConcernId as $concernLines) {
            $feeForConcern = $perConcernCents;

            if ($remainingCapCents !== null) {
                $feeForConcern = min($feeForConcern, max(0, $remainingCapCents));
                $remainingCapCents -= $feeForConcern;
            }

            if ($feeForConcern === 0) {
                continue;
            }

            $allocated += $this->allocatePooledShopFee($concernLines->values(), $subtotals, $feeForConcern);
        }

        return $allocated;
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $eligibleLines
     * @param  Collection<int, int>  $subtotals
     * @return array<int, int>
     */
    private function allocatePooledShopFee(
        Collection $eligibleLines,
        Collection $subtotals,
        int $totalFeeCents,
    ): array {
        $eligibleSubtotalCents = (int) $eligibleLines->sum(fn (RepairOrderLine $line): int => $subtotals[$line->id]);
        $allocated = [];
        $allocatedCents = 0;

        foreach ($eligibleLines as $index => $line) {
            if ($index === $eligibleLines->count() - 1) {
                $allocated[$line->id] = $totalFeeCents - $allocatedCents;

                continue;
            }

            $lineFeeCents = BigDecimal::of($totalFeeCents)
                ->multipliedBy($subtotals[$line->id])
                ->dividedBy($eligibleSubtotalCents, 0, RoundingMode::HALF_UP)
                ->toInt();

            $allocated[$line->id] = $lineFeeCents;
            $allocatedCents += $lineFeeCents;
        }

        return $allocated;
    }

    /**
     * Each line keeps the fee its own rate produced. Only an exceeded cap reduces them, in
     * proportion to those fees, with leftover cents going to the largest remainders.
     *
     * @param  Collection<int, int>  $rawFees
     * @return array<int, int>
     */
    private function perLineShopFees(Collection $rawFees, ?int $capCents): array
    {
        $fees = $rawFees->filter(fn (int $fee): bool => $fee > 0);
        $totalFeeCents = (int) $fees->sum();

        if ($capCents === null || $totalFeeCents <= $capCents) {
            return $fees->all();
        }

        $allocated = [];
        $remainders = [];

        foreach ($fees as $lineId => $fee) {
            $allocated[$lineId] = intdiv($fee * $capCents, $totalFeeCents);
            $remainders[$lineId] = ($fee * $capCents) % $totalFeeCents;
        }

        $leftoverCents = $capCents - array_sum($allocated);
        arsort($remainders);

        foreach (array_keys($remainders) as $lineId) {
            if ($leftoverCents <= 0) {
                break;
            }

            $allocated[$lineId]++;
            $leftoverCents--;
        }

        return array_filter($allocated, fn (int $fee): bool => $fee > 0);
    }

    /**
     * @param  Collection<int, RepairOrderLine>  $lines
     * @param  Collection<int, int>  $subtotals
     * @return array<int, int>
     */
    private function standingDiscountAllocations(
        RepairOrder $repairOrder,
        Collection $lines,
        Collection $subtotals,
        ShopSettings $settings,
        ?CommercialPricingProfile $commercialProfile = null,
    ): array {
        $commercialProfile ??= $this->commercialPricingProfileFor($repairOrder, $settings);
        $policy = $commercialProfile?->standingDiscountPolicy($repairOrder->customer?->customer_type);

        if ($policy === null) {
            return [];
        }

        $concernsById = $repairOrder->concerns->keyBy('id');
        $percent = BigDecimal::of($policy['percent']);

        $allocations = [];

        foreach ($lines as $line) {
            if (! $this->standingDiscountAppliesToLine($line, $policy, $concernsById)) {
                continue;
            }

            $grossSubtotalCents = $subtotals[$line->id] ?? 0;

            if ($grossSubtotalCents <= 0) {
                continue;
            }

            $allocations[$line->id] = BigDecimal::of($grossSubtotalCents)
                ->multipliedBy($percent)
                ->dividedBy(100, 0, RoundingMode::HALF_UP)
                ->toInt();
        }

        return $allocations;
    }

    /**
     * @param  array{type: string, percent: string}  $policy
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     */
    private function standingDiscountAppliesToLine(
        RepairOrderLine $line,
        array $policy,
        Collection $concernsById,
    ): bool {
        if (! $line->type->isShopFeeEligible()) {
            return false;
        }

        if (! $this->billingPostureForLine($line, $concernsById)->acceptsStandingDiscount()) {
            return false;
        }

        return match ($policy['type']) {
            'labor' => $line->type->countsTowardLaborRollup() || $line->type->isPackage(),
            'parts' => $line->type === RepairOrderLineType::Part,
            'both' => true,
            default => false,
        };
    }

    /**
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     */
    private function shopFeesApplyToLine(
        RepairOrder $repairOrder,
        RepairOrderLine $line,
        Collection $concernsById,
        ShopSettings $settings,
        ?ShopFeeProfile $shopFeeProfile = null,
    ): bool {
        if ($line->isAllocatedShopFeeRollupLine()) {
            return false;
        }

        $shopFeeProfile ??= $repairOrder->pricingContext($settings)->shopFeeProfile();
        $policyEligible = $this->shopFeePolicyAllowsLine($repairOrder, $line, $concernsById, $settings);
        $concern = $concernsById->get($line->repair_order_concern_id);
        $taxProfile = $repairOrder->pricingContext($settings)->taxProfile()
            ?? TaxProfile::fromShopSettings($settings);
        // Policy eligibility for inherit: billing posture AND item-type filter.
        // Explicit include/exclude in FinancialTreatmentResolver ignore this flag.
        $resolved = app(FinancialTreatmentResolver::class)->resolve(
            $repairOrder,
            $concern,
            $line,
            $settings,
            $taxProfile,
            shopFeeEligibleByPolicy: $policyEligible && $shopFeeProfile->appliesToLineType($line->type),
        );

        return $resolved->shopFeeEligible;
    }

    /**
     * Public preview helper — reuses the same Brick HALF_UP path as recalculate.
     *
     * @param  array{0?: int, 1?: list<array<string, mixed>>}|ResolvedFinancialTreatment  $resolved
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    public function previewTaxCentsForLine(
        RepairOrderLine $line,
        int $subtotalCents,
        int $shopFeeCents,
        ShopSettings $settings,
        ?ShopFeeProfile $shopFeeProfile,
        ResolvedFinancialTreatment $resolved,
    ): array {
        unset($line);

        return $this->taxCentsForResolved(
            $subtotalCents,
            $shopFeeCents,
            $settings,
            $shopFeeProfile,
            $resolved,
        );
    }

    /**
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     */
    private function shopFeePolicyAllowsLine(
        RepairOrder $repairOrder,
        RepairOrderLine $line,
        Collection $concernsById,
        ShopSettings $settings,
    ): bool {
        $posture = $this->billingPostureForLine($line, $concernsById);

        return $repairOrder->shopFeePolicyFor($posture, $settings)['enabled'];
    }

    /**
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     */
    private function shopFeeRateForLine(
        RepairOrder $repairOrder,
        RepairOrderLine $line,
        Collection $concernsById,
        ShopSettings $settings,
    ): string {
        $posture = $this->billingPostureForLine($line, $concernsById);
        $policy = $repairOrder->shopFeePolicyFor($posture, $settings);

        if (! $policy['enabled']) {
            return '0';
        }

        return $policy['rate'] ?? (string) $settings->shop_fee_rate;
    }

    /**
     * @param  Collection<int, RepairOrderConcern>  $concernsById
     */
    private function billingPostureForLine(
        RepairOrderLine $line,
        Collection $concernsById,
    ): ConcernBillingPosture {
        return $concernsById->get($line->repair_order_concern_id)?->billing_posture
            ?? ConcernBillingPosture::Default;
    }
}
