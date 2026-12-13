<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\EstimatePricing\FinancialTreatmentResolver;
use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\PricingAuthority;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative tax preview for line/concern financial controls (no client-side tax engine).
 */
class RepairOrderLineFinancialPreviewController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        EstimateTotalsCalculator $calculator,
        FinancialTreatmentResolver $resolver,
    ): JsonResponse {
        $repairOrder->ensureOpenForEditing();
        $repairOrder->loadMissing(['concerns', 'customer', 'lines']);

        $data = $request->validate([
            'repair_order_concern_id' => [
                'required',
                Rule::exists('repair_order_concerns', 'id')->where('repair_order_id', $repairOrder->id),
            ],
            'repair_order_line_id' => [
                'nullable',
                'integer',
                Rule::exists('repair_order_lines', 'id')->where('repair_order_id', $repairOrder->id),
            ],
            'preview_scope' => ['nullable', 'in:line,concern'],
            'type' => ['nullable', Rule::enum(RepairOrderLineType::class)],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'standing_discount_cents' => ['nullable', 'integer', 'min:0'],
            'shop_fee_cents' => ['nullable', 'integer', 'min:0'],
            ...FinancialTreatment::validationRules($request),
        ]);

        $concern = $repairOrder->concerns->firstWhere('id', (int) $data['repair_order_concern_id']);
        abort_unless($concern instanceof RepairOrderConcern, 404);

        $line = null;
        if (filled($data['repair_order_line_id'] ?? null)) {
            $line = $repairOrder->lines->firstWhere('id', (int) $data['repair_order_line_id']);
        }

        $previewScope = (string) ($data['preview_scope'] ?? ($line ? 'line' : 'concern'));
        if ($previewScope === 'line' && ! filled($data['type'] ?? null)) {
            throw ValidationException::withMessages([
                'type' => 'Line type is required for line previews.',
            ]);
        }

        $treatment = FinancialTreatment::fromRequest($request);
        $mayCustom = PricingAuthority::allows($request->user())
            || $request->user()?->can('settings.manage') === true;
        $treatment->assertAuthorizedCustom($mayCustom);
        $settings = ShopSettings::current();

        if ($treatment->taxMode === FinancialTreatment::TAX_CUSTOM) {
            $existing = FinancialTreatment::fromStored($line?->financial_treatment ?? $concern->financial_treatment);
            $treatment = $treatment->withPreservedCustomFrom($existing);
        }

        // Preview validates custom/group when explicitly selected; empty custom is rejected.
        if ($treatment->isTaxOverride()) {
            $treatment->assertValidForPersist($settings);
        }

        $pricingContext = $repairOrder->pricingContext($settings);
        $taxSettings = $calculator->settingsWithTaxOverlay($repairOrder, $settings, $pricingContext->taxProfile());

        if ($previewScope === 'concern' && $line === null) {
            return $this->concernAggregatePreview(
                $repairOrder,
                $concern,
                $treatment,
                $calculator,
                $resolver,
                $settings,
                $pricingContext,
                $taxSettings,
            );
        }

        $lineType = $data['type'] instanceof RepairOrderLineType
            ? $data['type']
            : RepairOrderLineType::from((string) $data['type']);

        $previewLine = $line?->replicate() ?? new RepairOrderLine([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $concern->id,
            'type' => $lineType,
            'description' => 'preview',
            'quantity' => (string) ($data['quantity'] ?? '1'),
            'unit_price_cents' => $this->dollarsToCents($data['unit_price'] ?? '0'),
            'subtotal_cents' => 0,
            'standing_discount_cents' => (int) ($data['standing_discount_cents'] ?? 0),
            'shop_fee_cents' => (int) ($data['shop_fee_cents'] ?? 0),
            'tax_cents' => 0,
            'total_cents' => 0,
        ]);
        $previewLine->type = $lineType;
        $previewLine->setRelation('repairOrder', $repairOrder);
        $previewLine->setRelation('concern', $concern);
        $previewLine->financial_treatment = $treatment->toStoredOverrides();
        if (array_key_exists('quantity', $data) && $data['quantity'] !== null) {
            $previewLine->quantity = (string) $data['quantity'];
        }
        if (array_key_exists('unit_price', $data) && $data['unit_price'] !== null) {
            $previewLine->unit_price_cents = $this->dollarsToCents($data['unit_price']);
        }
        if ($line !== null) {
            $previewLine->id = $line->id;
            $previewLine->standing_discount_cents = (int) ($data['standing_discount_cents'] ?? $line->standing_discount_cents ?? 0);
            $previewLine->shop_fee_cents = (int) ($data['shop_fee_cents'] ?? $line->shop_fee_cents ?? 0);
        }

        $qty = BigDecimal::of((string) ($previewLine->quantity ?: '0'));
        $unit = (int) $previewLine->unit_price_cents;
        $subtotal = $qty->multipliedBy($unit)->toScale(0, RoundingMode::HALF_UP)->toInt();
        $standing = (int) ($previewLine->standing_discount_cents ?? 0);
        $net = max(0, $subtotal - $standing);
        $shopFee = (int) ($previewLine->shop_fee_cents ?? 0);

        $resolved = $resolver->resolve(
            $repairOrder,
            $concern,
            $previewLine,
            $settings,
            $pricingContext->taxProfile(),
            shopFeeEligibleByPolicy: true,
        );

        [$taxCents, $breakdown] = $calculator->previewTaxCentsForLine(
            $previewLine,
            $net,
            $shopFee,
            $taxSettings,
            $pricingContext->shopFeeProfile(),
            $resolved,
        );

        return response()->json($this->previewPayload($taxCents, $breakdown, $resolved, $settings));
    }

    /**
     * Concern toolbar preview: sum effective tax across lines, preserving per-line overrides.
     *
     * @param  mixed  $pricingContext
     */
    private function concernAggregatePreview(
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        FinancialTreatment $proposedConcernTreatment,
        EstimateTotalsCalculator $calculator,
        FinancialTreatmentResolver $resolver,
        ShopSettings $settings,
        $pricingContext,
        ShopSettings $taxSettings,
    ): JsonResponse {
        $concern->loadMissing('lines');
        $previewConcern = $concern->replicate();
        $previewConcern->id = $concern->id;
        $previewConcern->financial_treatment = $proposedConcernTreatment->isTaxOverride()
            || $proposedConcernTreatment->isShopFeeOverride()
            ? $proposedConcernTreatment->toStoredOverrides()
            : null;
        $previewConcern->setRelation('lines', $concern->lines);
        $previewConcern->setRelation('repairOrder', $repairOrder);

        $taxCents = 0;
        $breakdownByKey = [];

        foreach ($concern->lines as $line) {
            if ($line->type?->isNote() || $line->isAllocatedShopFeeRollupLine()) {
                continue;
            }

            $previewLine = $line->replicate();
            $previewLine->id = $line->id;
            $previewLine->setRelation('repairOrder', $repairOrder);
            $previewLine->setRelation('concern', $previewConcern);
            $previewLine->financial_treatment = $line->financial_treatment;

            $net = max(0, (int) $line->subtotal_cents - (int) ($line->standing_discount_cents ?? 0));
            $shopFee = (int) ($line->shop_fee_cents ?? 0);

            $resolved = $resolver->resolve(
                $repairOrder,
                $previewConcern,
                $previewLine,
                $settings,
                $pricingContext->taxProfile(),
                shopFeeEligibleByPolicy: true,
            );

            [$lineTax, $lineBreakdown] = $calculator->previewTaxCentsForLine(
                $previewLine,
                $net,
                $shopFee,
                $taxSettings,
                $pricingContext->shopFeeProfile(),
                $resolved,
            );
            $taxCents += $lineTax;

            foreach ($lineBreakdown as $row) {
                $key = (string) ($row['id'] ?? $row['name'] ?? 'tax');
                if (! isset($breakdownByKey[$key])) {
                    $breakdownByKey[$key] = [
                        'id' => (string) ($row['id'] ?? ''),
                        'name' => (string) ($row['name'] ?? 'Tax'),
                        'rate' => (string) ($row['rate'] ?? '0'),
                        'tax_cents' => 0,
                    ];
                }
                $breakdownByKey[$key]['tax_cents'] += (int) ($row['tax_cents'] ?? 0);
            }
        }

        $resolvedStub = $resolver->resolve(
            $repairOrder,
            $previewConcern,
            null,
            $settings,
            $pricingContext->taxProfile(),
            shopFeeEligibleByPolicy: true,
        );

        return response()->json($this->previewPayload(
            $taxCents,
            array_values($breakdownByKey),
            $resolvedStub,
            $settings,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $breakdown
     * @return array<string, mixed>
     */
    private function previewPayload(
        int $taxCents,
        array $breakdown,
        mixed $resolved,
        ShopSettings $settings,
    ): array {
        return [
            'ok' => true,
            'tax_cents' => $taxCents,
            'tax' => '$'.number_format($taxCents / 100, 2, '.', ''),
            'taxable' => (bool) ($resolved->taxable ?? $taxCents > 0),
            'combined_rate' => $resolved->combinedRate ?? null,
            'tax_source' => $resolved->taxSource ?? null,
            'tax_group_label' => $resolved->taxGroupLabel ?? null,
            'breakdown' => array_map(static fn (array $row): array => [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? 'Tax'),
                'rate' => (string) ($row['rate'] ?? '0'),
                'tax_cents' => (int) ($row['tax_cents'] ?? 0),
                'amount' => '$'.number_format(((int) ($row['tax_cents'] ?? 0)) / 100, 2, '.', ''),
            ], $breakdown),
            'jurisdictions' => array_values(array_filter(
                ShopTaxCatalog::jurisdictionsFromShopSettings($settings),
                static fn (array $j): bool => (bool) ($j['is_active'] ?? true),
            )),
        ];
    }

    private function dollarsToCents(mixed $dollars): int
    {
        try {
            return BigDecimal::of((string) $dollars)
                ->multipliedBy(100)
                ->toScale(0, RoundingMode::HALF_UP)
                ->toInt();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'unit_price' => 'Enter a valid unit price.',
            ]);
        }
    }
}
