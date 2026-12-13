<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Settings\ShopSettings;
final class FinancialTreatmentResolver
{
    public function resolve(
        RepairOrder $repairOrder,
        ?RepairOrderConcern $concern,
        ?RepairOrderLine $line,
        ShopSettings $settings,
        TaxProfile $roTaxProfile,
        bool $shopFeeEligibleByPolicy = true,
    ): ResolvedFinancialTreatment {
        // Promote last_resolved → tax_group_snapshot in memory when the stamp is missing.
        // Never restamp from live ShopSettings here — that is the P1 integrity defect.
        $lineTreatment = $this->withPromotedGroupSnapshot(
            FinancialTreatment::fromStored($line?->financial_treatment ?? null),
        );
        $concernTreatment = $this->withPromotedGroupSnapshot(
            FinancialTreatment::fromStored($concern?->financial_treatment ?? null),
        );

        [$taxable, $components, $taxSource, $groupKey, $groupLabel] = $this->resolveTax(
            $lineTreatment,
            $concernTreatment,
            $line?->type,
            $settings,
            $roTaxProfile,
        );

        $combined = '0.000';
        if ($taxable && $components !== []) {
            $combined = ShopTaxCatalog::combinedRate(['components' => $components]);
        }

        [$feeEligible, $feeSource] = $this->resolveShopFee(
            $lineTreatment,
            $concernTreatment,
            $shopFeeEligibleByPolicy,
        );

        return new ResolvedFinancialTreatment(
            taxable: $taxable,
            components: $components,
            combinedRate: $combined,
            taxSource: $taxSource,
            taxGroupKey: $groupKey,
            taxGroupLabel: $groupLabel,
            shopFeeEligible: $feeEligible,
            shopFeeSource: $feeSource,
        );
    }

    /**
     * @return array{0: bool, 1: list<array<string, mixed>>, 2: string, 3: ?string, 4: ?string}
     */
    private function resolveTax(
        FinancialTreatment $lineTreatment,
        FinancialTreatment $concernTreatment,
        ?RepairOrderLineType $type,
        ShopSettings $settings,
        TaxProfile $roTaxProfile,
    ): array {
        $winning = $lineTreatment->isTaxOverride()
            ? [$lineTreatment, 'line']
            : ($concernTreatment->isTaxOverride()
                ? [$concernTreatment, 'concern']
                : [FinancialTreatment::inherit(), 'shop']);

        /** @var FinancialTreatment $treatment */
        [$treatment, $source] = $winning;

        if ($treatment->taxMode === FinancialTreatment::TAX_NON_TAXABLE) {
            return [false, [], $source, null, 'Non-taxable'];
        }

        if ($treatment->taxMode === FinancialTreatment::TAX_CUSTOM) {
            $components = [];
            foreach ($treatment->customComponents as $row) {
                if (! ($row['included'] ?? true)) {
                    continue;
                }
                $components[] = [
                    'id' => (string) ($row['id'] ?? $row['jurisdiction_id'] ?? ''),
                    'name' => (string) ($row['name'] ?? 'Tax'),
                    'rate' => (string) ($row['rate'] ?? '0'),
                    'jurisdiction_type' => (string) ($row['jurisdiction_type'] ?? 'other'),
                    'reporting_code' => $row['reporting_code'] ?? null,
                    'is_active' => true,
                ];
            }

            // Empty custom must not become a silent exemption during recalc of bad data —
            // fall through to shop/type rules. Persist rejects empty custom.
            if ($components !== []) {
                return [true, $components, $source, null, 'Custom'];
            }
        }

        if ($treatment->taxMode === FinancialTreatment::TAX_GROUP && filled($treatment->taxGroupKey)) {
            $stamped = $this->componentsFromTaxGroupSnapshot($treatment, $type);
            if ($stamped !== null) {
                [$taxable, $components, , $groupKey, $groupLabel] = $stamped;

                return [$taxable, $components, $source, $groupKey, $groupLabel];
            }

            // Legacy path only when no frozen stamp exists yet (brand-new selection before first persist stamp).
            $typeTaxableForGroup = $this->typeIsTaxable($type, $roTaxProfile);
            if (! $typeTaxableForGroup) {
                return [false, [], $source, $treatment->taxGroupKey, null];
            }

            $group = $this->findGroup($settings, (string) $treatment->taxGroupKey);
            if ($group !== null) {
                $components = ShopTaxCatalog::resolveGroupComponents($group, ShopTaxCatalog::jurisdictionsFromShopSettings($settings));

                return [true, $components, $source, (string) $group['key'], (string) $group['name']];
            }
            // Unknown/inactive group on stored data: fall through to RO stamp rather than exempt.
        }

        $typeTaxable = $this->typeIsTaxable($type, $roTaxProfile);
        if (! $typeTaxable) {
            return [false, [], $source === 'shop' ? 'shop' : $source, $roTaxProfile->profileKey ?? null, $roTaxProfile->label];
        }

        // Shop / inherit: RO stamp components.
        $components = $roTaxProfile->components !== []
            ? array_values(array_filter(
                $roTaxProfile->components,
                static fn (array $c): bool => (bool) ($c['is_active'] ?? true),
            ))
            : [[
                'id' => 'combined',
                'name' => $roTaxProfile->label,
                'rate' => $roTaxProfile->rate,
                'jurisdiction_type' => 'other',
                'reporting_code' => null,
                'is_active' => true,
            ]];

        return [
            $roTaxProfile->enabled && $typeTaxable,
            $roTaxProfile->enabled ? $components : [],
            'shop',
            $roTaxProfile->profileKey ?? null,
            $roTaxProfile->label,
        ];
    }

    /**
     * @return array{0: bool, 1: list<array<string, mixed>>, 2: string, 3: ?string, 4: ?string}|null
     */
    private function componentsFromTaxGroupSnapshot(
        FinancialTreatment $treatment,
        ?RepairOrderLineType $type,
    ): ?array {
        $snapshot = $treatment->taxGroupSnapshot;
        if ($snapshot === []) {
            return null;
        }

        if (! $this->typeIsTaxableAgainstSnapshot($type, $snapshot)) {
            return [
                false,
                [],
                'placeholder',
                (string) ($snapshot['key'] ?? $treatment->taxGroupKey),
                (string) ($snapshot['name'] ?? 'Tax group'),
            ];
        }

        $components = [];
        foreach ($snapshot['components'] ?? [] as $component) {
            if (! is_array($component) || ! ($component['is_active'] ?? true)) {
                continue;
            }
            $components[] = [
                'id' => (string) ($component['id'] ?? $component['jurisdiction_id'] ?? ''),
                'name' => (string) ($component['name'] ?? 'Tax'),
                'rate' => (string) ($component['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $component['reporting_code'] ?? null,
                'is_active' => true,
                'jurisdiction_id' => $component['jurisdiction_id'] ?? ($component['id'] ?? null),
            ];
        }

        return [
            $components !== [],
            $components,
            'placeholder',
            (string) ($snapshot['key'] ?? $treatment->taxGroupKey),
            (string) ($snapshot['name'] ?? 'Tax group'),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function typeIsTaxableAgainstSnapshot(?RepairOrderLineType $type, array $snapshot): bool
    {
        if ($type === null) {
            return false;
        }

        if (! $type->isTaxableBaseCandidate()) {
            return false;
        }

        if ($type->countsTowardLaborRollup() || $type->isPackage()) {
            return (bool) ($snapshot['taxable_labor'] ?? false);
        }

        if ($type === RepairOrderLineType::Part) {
            return (bool) ($snapshot['taxable_parts'] ?? true);
        }

        return false;
    }

    private function typeIsTaxable(?RepairOrderLineType $type, TaxProfile $profile): bool
    {
        if ($type === null || ! $profile->enabled) {
            return false;
        }

        if (! $type->isTaxableBaseCandidate()) {
            return false;
        }

        if ($type->countsTowardLaborRollup() || $type->isPackage()) {
            return $profile->taxableLabor;
        }

        if ($type === RepairOrderLineType::Part) {
            return $profile->taxableParts;
        }

        return false;
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function resolveShopFee(
        FinancialTreatment $lineTreatment,
        FinancialTreatment $concernTreatment,
        bool $shopFeeEligibleByPolicy,
    ): array {
        if ($lineTreatment->shopFeeMode === FinancialTreatment::FEE_INCLUDE) {
            return [true, 'line'];
        }
        if ($lineTreatment->shopFeeMode === FinancialTreatment::FEE_EXCLUDE) {
            return [false, 'line'];
        }
        if ($concernTreatment->shopFeeMode === FinancialTreatment::FEE_INCLUDE) {
            return [true, 'concern'];
        }
        if ($concernTreatment->shopFeeMode === FinancialTreatment::FEE_EXCLUDE) {
            return [false, 'concern'];
        }

        return [$shopFeeEligibleByPolicy, 'shop'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findGroup(ShopSettings $settings, string $key): ?array
    {
        foreach (ShopTaxCatalog::profilesFromShopSettings($settings) as $profile) {
            if (($profile['key'] ?? null) === $key) {
                return $profile;
            }
        }

        return null;
    }

    private function withPromotedGroupSnapshot(FinancialTreatment $treatment): FinancialTreatment
    {
        if ($treatment->taxMode !== FinancialTreatment::TAX_GROUP || $treatment->taxGroupSnapshot !== []) {
            return $treatment;
        }

        $fromResolved = FinancialTreatment::snapshotFromLastResolved(
            $treatment->taxGroupKey,
            $treatment->lastResolved,
        );

        return $fromResolved === []
            ? $treatment
            : $treatment->withTaxGroupSnapshot($fromResolved);
    }
}
