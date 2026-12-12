<?php

namespace App\Ark\Operations\EstimatePricing;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Concern/line override for tax group selection and shop-fee eligibility.
 * Independent axes: changing tax does not change shop fee and vice versa.
 */
final class FinancialTreatment
{
    public const TAX_INHERIT = 'inherit';

    public const TAX_GROUP = 'group';

    public const TAX_NON_TAXABLE = 'non_taxable';

    public const TAX_CUSTOM = 'custom';

    public const FEE_INHERIT = 'inherit';

    public const FEE_INCLUDE = 'include';

    public const FEE_EXCLUDE = 'exclude';

    /**
     * @param  list<array<string, mixed>>  $customComponents
     * @param  list<array<string, mixed>>  $lastResolved
     */
    public function __construct(
        public readonly string $taxMode = self::TAX_INHERIT,
        public readonly ?string $taxGroupKey = null,
        public readonly array $customComponents = [],
        public readonly string $shopFeeMode = self::FEE_INHERIT,
        public readonly ?string $exemptionReference = null,
        public readonly array $lastResolved = [],
    ) {}

    public static function inherit(): self
    {
        return new self;
    }

    public static function fromStored(mixed $stored): self
    {
        if (! is_array($stored) || $stored === []) {
            return self::inherit();
        }

        $taxMode = (string) ($stored['tax_mode'] ?? self::TAX_INHERIT);
        if (! in_array($taxMode, [self::TAX_INHERIT, self::TAX_GROUP, self::TAX_NON_TAXABLE, self::TAX_CUSTOM], true)) {
            $taxMode = self::TAX_INHERIT;
        }

        $feeMode = (string) ($stored['shop_fee_mode'] ?? self::FEE_INHERIT);
        if (! in_array($feeMode, [self::FEE_INHERIT, self::FEE_INCLUDE, self::FEE_EXCLUDE], true)) {
            $feeMode = self::FEE_INHERIT;
        }

        $custom = [];
        foreach ($stored['custom_components'] ?? [] as $row) {
            if (is_array($row)) {
                $custom[] = $row;
            }
        }

        $lastResolved = is_array($stored['last_resolved'] ?? null) ? $stored['last_resolved'] : [];

        return new self(
            taxMode: $taxMode,
            taxGroupKey: filled($stored['tax_group_key'] ?? null) ? (string) $stored['tax_group_key'] : null,
            customComponents: $custom,
            shopFeeMode: $feeMode,
            exemptionReference: filled($stored['exemption_reference'] ?? null)
                ? (string) $stored['exemption_reference']
                : null,
            lastResolved: $lastResolved,
        );
    }

    public static function fromRequest(Request $request, string $prefix = 'financial'): self
    {
        $selection = (string) $request->input($prefix.'_tax_selection', '');
        $taxMode = (string) $request->input($prefix.'_tax_mode', self::TAX_INHERIT);
        $groupKey = $request->input($prefix.'_tax_group_key');

        if ($selection === 'non_taxable') {
            $taxMode = self::TAX_NON_TAXABLE;
            $groupKey = null;
        } elseif ($selection === 'custom') {
            $taxMode = self::TAX_CUSTOM;
        } elseif (str_starts_with($selection, 'group:')) {
            $taxMode = self::TAX_GROUP;
            $groupKey = substr($selection, 6);
        } elseif ($selection === 'inherit' || $selection === 'inherit_concern' || $selection === '') {
            $taxMode = self::TAX_INHERIT;
            $groupKey = null;
        }

        $custom = $request->input($prefix.'_custom_components', []);
        if (is_string($custom)) {
            $decoded = json_decode($custom, true);
            $custom = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($custom)) {
            $custom = [];
        }

        return new self(
            taxMode: $taxMode,
            taxGroupKey: filled($groupKey) ? (string) $groupKey : null,
            customComponents: array_values(array_filter($custom, 'is_array')),
            shopFeeMode: (string) $request->input($prefix.'_shop_fee_mode', self::FEE_INHERIT),
            exemptionReference: filled($request->input($prefix.'_exemption_reference'))
                ? (string) $request->input($prefix.'_exemption_reference')
                : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function validationRules(Request $request, string $prefix = 'financial'): array
    {
        return [
            $prefix.'_tax_selection' => ['nullable', 'string', 'max:128'],
            $prefix.'_tax_mode' => ['nullable', Rule::in([self::TAX_INHERIT, self::TAX_GROUP, self::TAX_NON_TAXABLE, self::TAX_CUSTOM])],
            $prefix.'_tax_group_key' => ['nullable', 'string', 'max:64'],
            $prefix.'_shop_fee_mode' => ['nullable', Rule::in([self::FEE_INHERIT, self::FEE_INCLUDE, self::FEE_EXCLUDE])],
            $prefix.'_exemption_reference' => ['nullable', 'string', 'max:255'],
            $prefix.'_custom_components' => ['nullable'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'tax_mode' => $this->taxMode,
            'tax_group_key' => $this->taxGroupKey,
            'custom_components' => $this->customComponents === [] ? null : $this->customComponents,
            'shop_fee_mode' => $this->shopFeeMode,
            'exemption_reference' => $this->exemptionReference,
            'last_resolved' => $this->lastResolved === [] ? null : $this->lastResolved,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function isTaxOverride(): bool
    {
        return $this->taxMode !== self::TAX_INHERIT;
    }

    public function isShopFeeOverride(): bool
    {
        return $this->shopFeeMode !== self::FEE_INHERIT;
    }

    /**
     * @param  list<array<string, mixed>>  $resolved
     */
    public function withLastResolved(array $snapshot): self
    {
        return new self(
            taxMode: $this->taxMode,
            taxGroupKey: $this->taxGroupKey,
            customComponents: $this->customComponents,
            shopFeeMode: $this->shopFeeMode,
            exemptionReference: $this->exemptionReference,
            lastResolved: $snapshot,
        );
    }

    /**
     * Override keys only (no calculator snapshot).
     *
     * @return array<string, mixed>|null
     */
    public function toStoredOverrides(): ?array
    {
        if (! $this->isTaxOverride() && ! $this->isShopFeeOverride() && $this->exemptionReference === null) {
            return null;
        }

        return array_filter([
            'tax_mode' => $this->taxMode,
            'tax_group_key' => $this->taxGroupKey,
            'custom_components' => $this->customComponents === [] ? null : $this->customComponents,
            'shop_fee_mode' => $this->shopFeeMode,
            'exemption_reference' => $this->exemptionReference,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function assertAuthorizedCustom(bool $mayCustomizeRates): void
    {
        if ($this->taxMode !== self::TAX_CUSTOM) {
            return;
        }

        if (! $mayCustomizeRates) {
            throw ValidationException::withMessages([
                'financial_tax_mode' => 'Custom tax treatment requires pricing or settings authority.',
            ]);
        }
    }
}
