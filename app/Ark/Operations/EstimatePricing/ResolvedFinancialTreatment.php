<?php

namespace App\Ark\Operations\EstimatePricing;

/**
 * Effective tax + shop-fee treatment after Shop → Concern → Line resolution.
 */
final class ResolvedFinancialTreatment
{
    /**
     * @param  list<array<string, mixed>>  $components
     */
    public function __construct(
        public readonly bool $taxable,
        public readonly array $components,
        public readonly string $combinedRate,
        public readonly string $taxSource,
        public readonly ?string $taxGroupKey,
        public readonly ?string $taxGroupLabel,
        public readonly bool $shopFeeEligible,
        public readonly string $shopFeeSource,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function breakdownForPersistence(): array
    {
        return array_values(array_map(static function (array $component): array {
            return [
                'id' => (string) ($component['id'] ?? ''),
                'name' => (string) ($component['name'] ?? ''),
                'rate' => (string) ($component['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $component['reporting_code'] ?? null,
                'tax_cents' => (int) ($component['tax_cents'] ?? 0),
            ];
        }, $this->components));
    }

    /**
     * @return array<string, mixed>
     */
    public function treatmentSnapshot(int $taxCents): array
    {
        return [
            'taxable' => $this->taxable,
            'combined_rate' => $this->combinedRate,
            'tax_source' => $this->taxSource,
            'tax_group_key' => $this->taxGroupKey,
            'tax_group_label' => $this->taxGroupLabel,
            'tax_cents' => $taxCents,
            'components' => $this->breakdownForPersistence(),
            'shop_fee_eligible' => $this->shopFeeEligible,
            'shop_fee_source' => $this->shopFeeSource,
        ];
    }
}
