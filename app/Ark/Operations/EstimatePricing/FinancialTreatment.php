<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Concern/line override for tax group selection and shop-fee eligibility.
 * Independent axes: changing tax does not change shop fee and vice versa.
 *
 * Explicit TAX_GROUP selections carry a frozen tax_group_snapshot so approved
 * (and previously calculated) work does not silently reprice when ShopSettings change.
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
     * @param  array<string, mixed>  $taxGroupSnapshot
     * @param  array<string, mixed>  $lastResolved
     */
    public function __construct(
        public readonly string $taxMode = self::TAX_INHERIT,
        public readonly ?string $taxGroupKey = null,
        public readonly array $customComponents = [],
        public readonly string $shopFeeMode = self::FEE_INHERIT,
        public readonly ?string $exemptionReference = null,
        public readonly array $taxGroupSnapshot = [],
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

        $snapshot = is_array($stored['tax_group_snapshot'] ?? null) ? $stored['tax_group_snapshot'] : [];
        $lastResolved = is_array($stored['last_resolved'] ?? null) ? $stored['last_resolved'] : [];

        return new self(
            taxMode: $taxMode,
            taxGroupKey: filled($stored['tax_group_key'] ?? null) ? (string) $stored['tax_group_key'] : null,
            customComponents: $custom,
            shopFeeMode: $feeMode,
            exemptionReference: filled($stored['exemption_reference'] ?? null)
                ? (string) $stored['exemption_reference']
                : null,
            taxGroupSnapshot: $snapshot,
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

        $feeMode = (string) $request->input($prefix.'_shop_fee_mode', self::FEE_INHERIT);
        if ($feeMode === 'inherit_concern') {
            $feeMode = self::FEE_INHERIT;
        }
        if (! in_array($feeMode, [self::FEE_INHERIT, self::FEE_INCLUDE, self::FEE_EXCLUDE], true)) {
            $feeMode = self::FEE_INHERIT;
        }

        return new self(
            taxMode: $taxMode,
            taxGroupKey: filled($groupKey) ? (string) $groupKey : null,
            customComponents: array_values(array_filter($custom, 'is_array')),
            shopFeeMode: $feeMode,
            exemptionReference: filled($request->input($prefix.'_exemption_reference'))
                ? (string) $request->input($prefix.'_exemption_reference')
                : null,
        );
    }

    /**
     * Preserve stored custom components when the request keeps custom mode but omits the matrix
     * (ordinary field edits must not wipe an authorized custom treatment).
     */
    public function withPreservedCustomFrom(?self $existing): self
    {
        if ($this->taxMode !== self::TAX_CUSTOM) {
            return $this;
        }

        if ($this->customComponents !== []) {
            return $this;
        }

        if ($existing === null || $existing->taxMode !== self::TAX_CUSTOM || $existing->customComponents === []) {
            return $this;
        }

        return new self(
            taxMode: $this->taxMode,
            taxGroupKey: $this->taxGroupKey,
            customComponents: $existing->customComponents,
            shopFeeMode: $this->shopFeeMode,
            exemptionReference: $this->exemptionReference,
            taxGroupSnapshot: $this->taxGroupSnapshot,
            lastResolved: $this->lastResolved,
        );
    }

    /**
     * Keep a prior tax-group stamp when the same group remains selected so ordinary edits and
     * catalog churn cannot silently restamp approved calculation inputs from live settings.
     */
    public function withPreservedTaxGroupSnapshotFrom(?self $existing): self
    {
        if ($this->taxMode !== self::TAX_GROUP) {
            return new self(
                taxMode: $this->taxMode,
                taxGroupKey: $this->taxGroupKey,
                customComponents: $this->customComponents,
                shopFeeMode: $this->shopFeeMode,
                exemptionReference: $this->exemptionReference,
                taxGroupSnapshot: [],
                lastResolved: $this->lastResolved,
            );
        }

        if ($existing !== null
            && $existing->taxMode === self::TAX_GROUP
            && $existing->taxGroupKey === $this->taxGroupKey
            && $existing->taxGroupSnapshot !== []) {
            return new self(
                taxMode: $this->taxMode,
                taxGroupKey: $this->taxGroupKey,
                customComponents: $this->customComponents,
                shopFeeMode: $this->shopFeeMode,
                exemptionReference: $this->exemptionReference,
                taxGroupSnapshot: $existing->taxGroupSnapshot,
                lastResolved: $this->lastResolved !== [] ? $this->lastResolved : $existing->lastResolved,
            );
        }

        return $this;
    }

    /**
     * Stamp the selected tax group from the current shop catalog (new selection / first persist).
     */
    public function withTaxGroupSnapshotFromCatalog(ShopSettings $settings): self
    {
        if ($this->taxMode !== self::TAX_GROUP || ! filled($this->taxGroupKey)) {
            return $this;
        }

        if ($this->taxGroupSnapshot !== []) {
            return $this;
        }

        $group = null;
        foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $profile) {
            if (($profile['key'] ?? null) === $this->taxGroupKey) {
                $group = $profile;
                break;
            }
        }

        if ($group === null) {
            return $this;
        }

        return $this->withTaxGroupSnapshot(self::buildTaxGroupSnapshot(
            $group,
            ShopTaxCatalog::resolveGroupComponents($group, ShopTaxCatalog::jurisdictionsFromShopSettings($settings)),
        ));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function withTaxGroupSnapshot(array $snapshot): self
    {
        return new self(
            taxMode: $this->taxMode,
            taxGroupKey: $this->taxGroupKey,
            customComponents: $this->customComponents,
            shopFeeMode: $this->shopFeeMode,
            exemptionReference: $this->exemptionReference,
            taxGroupSnapshot: $snapshot,
            lastResolved: $this->lastResolved,
        );
    }

    /**
     * Backfill a missing group stamp from last_resolved (preferred) or live catalog.
     * Used at authorization / recalculate so legacy TAX_GROUP rows gain historical protection.
     */
    public function withEnsuredTaxGroupSnapshot(ShopSettings $settings): self
    {
        if ($this->taxMode !== self::TAX_GROUP || $this->taxGroupSnapshot !== []) {
            return $this;
        }

        $fromResolved = self::snapshotFromLastResolved($this->taxGroupKey, $this->lastResolved);
        if ($fromResolved !== []) {
            return $this->withTaxGroupSnapshot($fromResolved);
        }

        return $this->withTaxGroupSnapshotFromCatalog($settings);
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  list<array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public static function buildTaxGroupSnapshot(array $group, array $components): array
    {
        return [
            'key' => (string) ($group['key'] ?? ''),
            'name' => (string) ($group['name'] ?? 'Tax group'),
            'taxable_labor' => (bool) ($group['taxable_labor'] ?? false),
            'taxable_parts' => (bool) ($group['taxable_parts'] ?? true),
            'taxable_shop_fees' => (bool) ($group['taxable_shop_fees'] ?? false),
            'components' => array_values(array_map(static function (array $component): array {
                return [
                    'id' => (string) ($component['id'] ?? $component['jurisdiction_id'] ?? ''),
                    'jurisdiction_id' => $component['jurisdiction_id'] ?? ($component['id'] ?? null),
                    'name' => (string) ($component['name'] ?? 'Tax'),
                    'rate' => (string) ($component['rate'] ?? '0'),
                    'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                    'reporting_code' => $component['reporting_code'] ?? null,
                    'sort_order' => (int) ($component['sort_order'] ?? 0),
                    'is_active' => (bool) ($component['is_active'] ?? true),
                ];
            }, $components)),
        ];
    }

    /**
     * @param  array<string, mixed>  $lastResolved
     * @return array<string, mixed>
     */
    public static function snapshotFromLastResolved(?string $groupKey, array $lastResolved): array
    {
        $components = $lastResolved['components'] ?? null;
        if (! is_array($components) || $components === []) {
            return [];
        }

        $key = filled($groupKey)
            ? (string) $groupKey
            : (string) ($lastResolved['tax_group_key'] ?? '');

        if ($key === '') {
            return [];
        }

        return [
            'key' => $key,
            'name' => (string) ($lastResolved['tax_group_label'] ?? 'Tax group'),
            'taxable_labor' => true,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => array_values(array_map(static function (array $component): array {
                return [
                    'id' => (string) ($component['id'] ?? ''),
                    'jurisdiction_id' => $component['jurisdiction_id'] ?? ($component['id'] ?? null),
                    'name' => (string) ($component['name'] ?? 'Tax'),
                    'rate' => (string) ($component['rate'] ?? '0'),
                    'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                    'reporting_code' => $component['reporting_code'] ?? null,
                    'sort_order' => (int) ($component['sort_order'] ?? 0),
                    'is_active' => true,
                ];
            }, array_filter($components, 'is_array'))),
        ];
    }

    /**
     * Prepare a treatment for persistence: preserve prior stamps, then stamp new groups from catalog.
     */
    public function forPersist(ShopSettings $settings, ?self $existing = null): self
    {
        $treatment = $this
            ->withPreservedCustomFrom($existing)
            ->withPreservedTaxGroupSnapshotFrom($existing);

        if ($treatment->taxMode === self::TAX_GROUP && $treatment->taxGroupSnapshot === []) {
            $treatment = $treatment->withTaxGroupSnapshotFromCatalog($settings);
        }

        return $treatment;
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
            $prefix.'_shop_fee_mode' => ['nullable', Rule::in([self::FEE_INHERIT, self::FEE_INCLUDE, self::FEE_EXCLUDE, 'inherit_concern'])],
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
            'tax_group_snapshot' => $this->taxGroupSnapshot === [] ? null : $this->taxGroupSnapshot,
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
     * @param  array<string, mixed>  $snapshot
     */
    public function withLastResolved(array $snapshot): self
    {
        return new self(
            taxMode: $this->taxMode,
            taxGroupKey: $this->taxGroupKey,
            customComponents: $this->customComponents,
            shopFeeMode: $this->shopFeeMode,
            exemptionReference: $this->exemptionReference,
            taxGroupSnapshot: $this->taxGroupSnapshot,
            lastResolved: $snapshot,
        );
    }

    /**
     * Override keys only (no calculator last_resolved output).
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
            'tax_group_snapshot' => $this->taxGroupSnapshot === [] ? null : $this->taxGroupSnapshot,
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

    /**
     * Reject invalid custom/group selections rather than silently falling back or exempting.
     */
    public function assertValidForPersist(ShopSettings $settings): void
    {
        if ($this->taxMode === self::TAX_GROUP) {
            if (! filled($this->taxGroupKey)) {
                throw ValidationException::withMessages([
                    'financial_tax_group_key' => 'Select a tax group.',
                ]);
            }

            // Stamped historical groups remain valid even if the live catalog deactivated them.
            if ($this->taxGroupSnapshot !== [] && ($this->taxGroupSnapshot['key'] ?? null) === $this->taxGroupKey) {
                return;
            }

            $found = false;
            foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $profile) {
                if (($profile['key'] ?? null) === $this->taxGroupKey && ($profile['is_active'] ?? true)) {
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                throw ValidationException::withMessages([
                    'financial_tax_group_key' => 'That tax group is inactive or unavailable.',
                ]);
            }
        }

        if ($this->taxMode === self::TAX_CUSTOM) {
            $this->assertValidCustomComponents($settings);
        }
    }

    public function assertValidCustomComponents(ShopSettings $settings): void
    {
        if ($this->taxMode !== self::TAX_CUSTOM) {
            return;
        }

        $library = collect(ShopTaxCatalog::jurisdictionsFromShopSettings($settings))
            ->keyBy(static fn (array $row): string => (string) ($row['id'] ?? ''));

        $included = [];
        $seenIds = [];

        foreach ($this->customComponents as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = (string) ($row['id'] ?? $row['jurisdiction_id'] ?? '');
            $includedFlag = filter_var($row['included'] ?? true, FILTER_VALIDATE_BOOLEAN);
            if (! $includedFlag) {
                continue;
            }

            if ($id === '' || ! $library->has($id)) {
                throw ValidationException::withMessages([
                    "financial_custom_components.{$index}" => 'Each custom tax component must reference an active jurisdiction.',
                ]);
            }

            $jurisdiction = $library->get($id);
            if (! ($jurisdiction['is_active'] ?? true)) {
                throw ValidationException::withMessages([
                    "financial_custom_components.{$index}" => 'Inactive jurisdictions cannot be used in custom tax treatment.',
                ]);
            }

            if (isset($seenIds[$id])) {
                throw ValidationException::withMessages([
                    "financial_custom_components.{$index}" => 'Duplicate jurisdiction components are not allowed.',
                ]);
            }
            $seenIds[$id] = true;

            $rate = (string) ($row['rate'] ?? $jurisdiction['rate'] ?? '0');
            try {
                $decimal = BigDecimal::of($rate);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    "financial_custom_components.{$index}.rate" => 'Enter a valid tax rate.',
                ]);
            }

            if ($decimal->isLessThan('0') || $decimal->isGreaterThan('100')) {
                throw ValidationException::withMessages([
                    "financial_custom_components.{$index}.rate" => 'Tax rates must be between 0 and 100.',
                ]);
            }

            $included[] = $row;
        }

        if ($included === []) {
            throw ValidationException::withMessages([
                'financial_custom_components' => 'Custom tax treatment requires at least one included jurisdiction. Use Non-taxable for a full exemption.',
            ]);
        }
    }
}
