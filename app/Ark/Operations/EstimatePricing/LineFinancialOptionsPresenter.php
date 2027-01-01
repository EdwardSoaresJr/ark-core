<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\RepairOrders\ConcernBillingPosture;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Builds compact dropdown options that always show the effective inherited rule.
 */
final class LineFinancialOptionsPresenter
{
    public function __construct(
        private readonly FinancialTreatmentResolver $resolver,
    ) {}

    /**
     * @return array{
     *     tax_options: list<array{value: string, label: string}>,
     *     fee_options: list<array{value: string, label: string}>,
     *     selected_tax_value: string,
     *     selected_fee_value: string,
     *     preview_tax_cents: int,
     *     breakdown: list<array{name: string, rate: string, tax_cents: int}>,
     *     jurisdictions: list<array<string, mixed>>,
     *     custom_components: list<array<string, mixed>>,
     *     may_customize: bool,
     *     inherited_tax_label: string,
     *     inherited_fee_label: string
     * }
     */
    public function forLine(
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        ?RepairOrderLine $line,
        ?ShopSettings $settings = null,
        bool $mayCustomize = false,
    ): array {
        $settings ??= ShopSettings::current();
        $profile = $repairOrder->pricingContext($settings)->taxProfile();
        $resolved = $this->resolver->resolve($repairOrder, $concern, $line, $settings, $profile);

        $shopRate = BigDecimal::of((string) ($profile->rate ?: '0'))->toScale(3, RoundingMode::HALF_UP)->__toString();
        $shopLabel = filled($profile->label) ? (string) $profile->label : 'Shop Default';
        $partsLabel = $profile->taxableParts ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable for parts';
        $laborLabel = $profile->taxableLabor ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable for labor';
        $typeHint = $this->typeTaxHint($line?->type, $profile, $shopLabel, $shopRate);

        $inheritedTaxLabel = $typeHint;
        $taxOptions = [
            [
                'value' => 'inherit',
                'label' => 'Use shop default — '.$typeHint.' (parts: '.$partsLabel.'; labor: '.$laborLabel.')',
            ],
        ];

        $concernTreatment = FinancialTreatment::fromStored($concern->financial_treatment ?? null);
        if ($line !== null && $concernTreatment->isTaxOverride()) {
            $concernTaxLabel = $this->describeTreatment($concernTreatment, $settings, $profile);
            $inheritedTaxLabel = $concernTaxLabel;
            $taxOptions[] = [
                'value' => 'inherit_concern',
                'label' => 'Use concern default — '.$concernTaxLabel,
            ];
        } elseif ($line === null && $concernTreatment->isTaxOverride()) {
            $inheritedTaxLabel = $this->describeTreatment($concernTreatment, $settings, $profile);
        }

        foreach ($this->taxGroupOptions($settings) as $groupOption) {
            $taxOptions[] = $groupOption;
        }

        $taxOptions[] = ['value' => 'non_taxable', 'label' => 'Non-taxable — 0.00%'];
        if ($mayCustomize) {
            $taxOptions[] = ['value' => 'custom', 'label' => 'Custom tax treatment…'];
        }

        $feeRule = $this->describeShopFeeRule($repairOrder, $settings, $line?->type, $concern);
        $inheritedFeeLabel = $feeRule;
        $feeOptions = [
            ['value' => 'inherit', 'label' => 'Use shop default — '.$feeRule],
        ];
        // Concern-level editors set the concern default; inherit_concern is only for line editors.
        if ($line !== null && $concernTreatment->isShopFeeOverride()) {
            $concernFeeLabel = $concernTreatment->shopFeeMode === FinancialTreatment::FEE_EXCLUDE
                ? 'Excluded'
                : 'Included';
            $inheritedFeeLabel = $concernFeeLabel;
            $feeOptions[] = [
                'value' => 'inherit_concern',
                'label' => 'Use concern default — '.$concernFeeLabel,
            ];
        }
        $feeOptions[] = ['value' => FinancialTreatment::FEE_INCLUDE, 'label' => 'Include in Shop Fee Calculation'];
        $feeOptions[] = ['value' => FinancialTreatment::FEE_EXCLUDE, 'label' => 'Exclude from Shop Fee Calculation'];

        $lineTreatment = FinancialTreatment::fromStored($line?->financial_treatment ?? null);
        if ($line === null) {
            // Concern toolbar: selected value is the concern treatment itself (or shop inherit).
            $selectedTax = $concernTreatment->isTaxOverride()
                ? $this->selectionValueFromTreatment($concernTreatment)
                : 'inherit';
            $selectedFee = $concernTreatment->isShopFeeOverride()
                ? $concernTreatment->shopFeeMode
                : FinancialTreatment::FEE_INHERIT;
        } else {
            $selectedTax = match (true) {
                $lineTreatment->isTaxOverride() => $this->selectionValueFromTreatment($lineTreatment),
                $concernTreatment->isTaxOverride() => 'inherit_concern',
                default => 'inherit',
            };

            $selectedFee = match (true) {
                $lineTreatment->isShopFeeOverride() => $lineTreatment->shopFeeMode,
                $concernTreatment->isShopFeeOverride() => 'inherit_concern',
                default => FinancialTreatment::FEE_INHERIT,
            };
        }

        $breakdown = [];
        $previewTax = 0;
        if ($line !== null) {
            $previewTax = (int) $line->tax_cents;
            $last = $lineTreatment->lastResolved;
            $storedBreakdown = is_array($last['components'] ?? null) ? $last['components'] : [];
            if ($storedBreakdown !== []) {
                foreach ($storedBreakdown as $component) {
                    $breakdown[] = [
                        'name' => (string) ($component['name'] ?? 'Tax'),
                        'rate' => (string) ($component['rate'] ?? '0'),
                        'tax_cents' => (int) ($component['tax_cents'] ?? 0),
                    ];
                }
            } else {
                foreach ($resolved->components as $component) {
                    $breakdown[] = [
                        'name' => (string) ($component['name'] ?? 'Tax'),
                        'rate' => (string) ($component['rate'] ?? '0'),
                        'tax_cents' => (int) ($component['tax_cents'] ?? 0),
                    ];
                }
            }
        } else {
            // Concern toolbar: authoritative sum across current lines (line overrides preserved in stored tax_cents).
            $concern->loadMissing('lines');
            foreach ($concern->lines as $concernLine) {
                if ($concernLine->type?->isNote()) {
                    continue;
                }
                $previewTax += (int) $concernLine->tax_cents;
            }
        }

        $customComponents = $lineTreatment->taxMode === FinancialTreatment::TAX_CUSTOM
            ? $lineTreatment->customComponents
            : ($concernTreatment->taxMode === FinancialTreatment::TAX_CUSTOM
                ? $concernTreatment->customComponents
                : []);

        return [
            'tax_options' => $taxOptions,
            'fee_options' => $feeOptions,
            'selected_tax_value' => $selectedTax,
            'selected_fee_value' => $selectedFee,
            'preview_tax_cents' => $previewTax,
            'breakdown' => $breakdown,
            'jurisdictions' => $this->taxJurisdictions($settings),
            'custom_components' => $customComponents,
            'may_customize' => $mayCustomize,
            'inherited_tax_label' => $inheritedTaxLabel,
            'inherited_fee_label' => $inheritedFeeLabel,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function taxGroupOptions(ShopSettings $settings): array
    {
        return app(\App\Ark\Operations\RepairOrders\RepairOrderReadCache::class)->remember(
            'tax-group-options:'.spl_object_id($settings),
            function () use ($settings): array {
                $options = [];
                foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $group) {
                    if (! ($group['is_active'] ?? true)) {
                        continue;
                    }
                    $rate = ShopTaxCatalog::combinedRate($group);
                    $options[] = [
                        'value' => 'group:'.(string) $group['key'],
                        'label' => (string) $group['name'].' — '.$rate.'%',
                    ];
                }

                return $options;
            },
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taxJurisdictions(ShopSettings $settings): array
    {
        return app(\App\Ark\Operations\RepairOrders\RepairOrderReadCache::class)->remember(
            'tax-jurisdictions:'.spl_object_id($settings),
            fn (): array => ShopTaxCatalog::jurisdictionsFromShopSettings($settings),
        );
    }

    private function selectionValueFromTreatment(FinancialTreatment $treatment): string
    {
        return match ($treatment->taxMode) {
            FinancialTreatment::TAX_NON_TAXABLE => 'non_taxable',
            FinancialTreatment::TAX_CUSTOM => 'custom',
            FinancialTreatment::TAX_GROUP => 'group:'.(string) $treatment->taxGroupKey,
            default => 'inherit',
        };
    }

    private function describeTreatment(FinancialTreatment $treatment, ShopSettings $settings, TaxProfile $profile): string
    {
        if ($treatment->taxMode === FinancialTreatment::TAX_NON_TAXABLE) {
            return 'Non-taxable (0.00%)';
        }

        if ($treatment->taxMode === FinancialTreatment::TAX_CUSTOM) {
            return 'Custom treatment';
        }

        if ($treatment->taxMode === FinancialTreatment::TAX_GROUP && filled($treatment->taxGroupKey)) {
            foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $group) {
                if (($group['key'] ?? null) === $treatment->taxGroupKey) {
                    return (string) $group['name'].' ('.ShopTaxCatalog::combinedRate($group).'%)';
                }
            }

            return 'Tax group unavailable — shop default will apply';
        }

        return (string) $profile->label.' ('.(string) $profile->rate.'%)';
    }

    private function typeTaxHint(?RepairOrderLineType $type, TaxProfile $profile, string $shopLabel, string $shopRate): string
    {
        if ($type === null) {
            return $profile->taxableParts || $profile->taxableLabor
                ? $shopLabel.' ('.$shopRate.'%)'
                : 'Non-taxable';
        }

        if ($type === RepairOrderLineType::Part) {
            return $profile->taxableParts ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable for parts';
        }

        if ($type->countsTowardLaborRollup() || $type->isPackage()) {
            return $profile->taxableLabor ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable for labor';
        }

        return $shopLabel.' ('.$shopRate.'%)';
    }

    private function describeShopFeeRule(
        RepairOrder $repairOrder,
        ShopSettings $settings,
        ?RepairOrderLineType $type,
        RepairOrderConcern $concern,
    ): string {
        $fee = $repairOrder->pricingContext($settings)->shopFeeProfile();
        if (! $fee->enabled) {
            return 'Excluded (shop fees off)';
        }

        $posture = $concern->billing_posture instanceof ConcernBillingPosture
            ? $concern->billing_posture
            : ConcernBillingPosture::Default;
        $policy = $repairOrder->shopFeePolicyFor($posture, $settings);
        if (! ($policy['enabled'] ?? true)) {
            return 'Excluded for this concern billing posture';
        }

        if ($type !== null && ! $fee->appliesToLineType($type)) {
            return 'Excluded for this item type (shop default)';
        }

        return match ($fee->mode) {
            'flat' => 'Included (flat)',
            'per_concern' => 'Included (per concern)',
            default => 'Included ('.(string) $fee->rate.'%)',
        };
    }
}
