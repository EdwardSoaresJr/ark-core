<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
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
     *     breakdown: list<array{name: string, rate: string, tax_cents: int}>
     * }
     */
    public function forLine(
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        ?RepairOrderLine $line,
        ?ShopSettings $settings = null,
    ): array {
        $settings ??= ShopSettings::current();
        $profile = $repairOrder->pricingContext($settings)->taxProfile();
        $resolved = $this->resolver->resolve($repairOrder, $concern, $line, $settings, $profile);

        $shopRate = BigDecimal::of((string) ($profile->rate ?: '0'))->toScale(3, RoundingMode::HALF_UP)->__toString();
        $shopLabel = filled($profile->label) ? (string) $profile->label : 'Shop default';
        $shopTaxableParts = $profile->taxableParts ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable';
        $shopTaxableLabor = $profile->taxableLabor ? $shopLabel.' ('.$shopRate.'%)' : 'Non-taxable';

        $taxOptions = [
            [
                'value' => 'inherit',
                'label' => 'Use shop default — '.$shopTaxableParts.' (parts) / '.$shopTaxableLabor.' (labor)',
            ],
        ];

        $concernTreatment = FinancialTreatment::fromStored($concern->financial_treatment ?? null);
        if ($concernTreatment->isTaxOverride()) {
            $taxOptions[] = [
                'value' => 'inherit_concern',
                'label' => 'Use concern default — '.$this->describeTreatment($concernTreatment, $settings, $profile),
            ];
        }

        foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $group) {
            if (! ($group['is_active'] ?? true)) {
                continue;
            }
            $rate = ShopTaxCatalog::combinedRate($group);
            $taxOptions[] = [
                'value' => 'group:'.(string) $group['key'],
                'label' => (string) $group['name'].' — '.$rate.'%',
            ];
        }

        $taxOptions[] = ['value' => 'non_taxable', 'label' => 'Non-taxable — 0.00%'];
        $taxOptions[] = ['value' => 'custom', 'label' => 'Custom tax treatment'];

        $feeRule = $this->describeShopFeeRule($repairOrder, $settings);
        $feeOptions = [
            ['value' => 'inherit', 'label' => 'Use shop default — '.$feeRule],
        ];
        if ($concernTreatment->isShopFeeOverride()) {
            $feeOptions[] = [
                'value' => 'inherit',
                'label' => 'Use concern default — '.($concernTreatment->shopFeeMode === FinancialTreatment::FEE_EXCLUDE ? 'Excluded' : 'Included'),
            ];
        }
        $feeOptions[] = ['value' => FinancialTreatment::FEE_INCLUDE, 'label' => 'Include in shop fee calculation'];
        $feeOptions[] = ['value' => FinancialTreatment::FEE_EXCLUDE, 'label' => 'Exclude from shop fee calculation'];

        $selectedTax = match ($resolved->taxSource) {
            'line' => $this->selectionValueFromTreatment(FinancialTreatment::fromStored($line?->financial_treatment)),
            'concern' => 'inherit_concern',
            default => 'inherit',
        };
        if ($selectedTax === 'inherit' && ($line?->financial_treatment['tax_mode'] ?? null) === FinancialTreatment::TAX_INHERIT) {
            $selectedTax = 'inherit';
        }

        $lineTreatment = FinancialTreatment::fromStored($line?->financial_treatment ?? null);
        $selectedFee = $lineTreatment->shopFeeMode !== FinancialTreatment::FEE_INHERIT
            ? $lineTreatment->shopFeeMode
            : FinancialTreatment::FEE_INHERIT;

        $breakdown = [];
        $previewTax = 0;
        if ($line !== null) {
            $previewTax = (int) $line->tax_cents;
            foreach ($resolved->components as $component) {
                $breakdown[] = [
                    'name' => (string) ($component['name'] ?? 'Tax'),
                    'rate' => (string) ($component['rate'] ?? '0'),
                    'tax_cents' => (int) ($component['tax_cents'] ?? 0),
                ];
            }
        }

        return [
            'tax_options' => $taxOptions,
            'fee_options' => array_values(array_unique($feeOptions, SORT_REGULAR)),
            'selected_tax_value' => $selectedTax,
            'selected_fee_value' => $selectedFee,
            'preview_tax_cents' => $previewTax,
            'breakdown' => $breakdown,
        ];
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

        if ($treatment->taxMode === FinancialTreatment::TAX_GROUP && filled($treatment->taxGroupKey)) {
            foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $group) {
                if (($group['key'] ?? null) === $treatment->taxGroupKey) {
                    return (string) $group['name'].' ('.ShopTaxCatalog::combinedRate($group).'%)';
                }
            }
        }

        return (string) $profile->label.' ('.(string) $profile->rate.'%)';
    }

    private function describeShopFeeRule(RepairOrder $repairOrder, ShopSettings $settings): string
    {
        $fee = $repairOrder->pricingContext($settings)->shopFeeProfile();
        if (! $fee->enabled) {
            return 'Excluded (shop fees off)';
        }

        return match ($fee->mode) {
            'flat' => 'Included (flat)',
            'per_concern' => 'Included (per concern)',
            default => 'Included ('.(string) $fee->rate.'%)',
        };
    }
}
