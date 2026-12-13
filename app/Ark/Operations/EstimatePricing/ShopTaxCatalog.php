<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shop-level catalog of tax groups (stored as `tax_profiles`) and jurisdiction library (`tax_jurisdictions`).
 * RO stamps use TaxProfile schema 2 (frozen catalog snapshot). Schema 1 stamps remain readable.
 */
final class ShopTaxCatalog
{
    public const CATALOG_SCHEMA = 1;

    public const MAX_PROFILES = 25;

    public const MAX_COMPONENTS_PER_PROFILE = 12;

    public const MAX_JURISDICTIONS = 64;

    public const PRESENTATION_COMBINED = 'combined';

    public const PRESENTATION_ITEMIZED = 'itemized';

    /** @var list<string> */
    public const JURISDICTION_TYPES = [
        'state',
        'county',
        'city',
        'special_district',
        'other',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function profilesFromShopSettings(ShopSettings $settings): array
    {
        $stored = $settings->tax_profiles;

        if (is_array($stored) && $stored !== []) {
            return self::normalizeProfiles($stored, preserveInactiveComponents: true);
        }

        return [self::legacySingleProfile($settings)];
    }

    public static function documentPresentation(ShopSettings $settings): string
    {
        $value = (string) ($settings->tax_document_presentation ?? self::PRESENTATION_COMBINED);

        return in_array($value, [self::PRESENTATION_COMBINED, self::PRESENTATION_ITEMIZED], true)
            ? $value
            : self::PRESENTATION_COMBINED;
    }

    /**
     * @param  list<array<string, mixed>>  $profiles
     * @return array{
     *     tax_label: string,
     *     default_tax_rate: string,
     *     taxable_labor: bool,
     *     taxable_parts: bool,
     *     taxable_shop_fees: bool
     * }
     */
    public static function projectLegacyColumns(array $profiles): array
    {
        $default = collect($profiles)->first(
            fn (array $profile): bool => (bool) ($profile['is_default'] ?? false) && (bool) ($profile['is_active'] ?? true),
        ) ?? collect($profiles)->first(
            fn (array $profile): bool => (bool) ($profile['is_active'] ?? true),
        ) ?? ($profiles[0] ?? null);

        if (! is_array($default)) {
            return [
                'tax_label' => 'Tax',
                'default_tax_rate' => '0.000',
                'taxable_labor' => false,
                'taxable_parts' => true,
                'taxable_shop_fees' => false,
            ];
        }

        return [
            'tax_label' => (string) ($default['name'] ?? 'Tax'),
            'default_tax_rate' => self::combinedRate($default),
            'taxable_labor' => (bool) ($default['taxable_labor'] ?? false),
            'taxable_parts' => (bool) ($default['taxable_parts'] ?? true),
            'taxable_shop_fees' => (bool) ($default['taxable_shop_fees'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public static function combinedRate(array $profile): string
    {
        $total = BigDecimal::zero();

        foreach ($profile['components'] ?? [] as $component) {
            if (! is_array($component) || ! ($component['is_active'] ?? true)) {
                continue;
            }

            $total = $total->plus(BigDecimal::of((string) ($component['rate'] ?? '0')));
        }

        return $total->toScale(3, RoundingMode::HALF_UP)->__toString();
    }

    /**
     * @param  list<array<string, mixed>>|array<int, array<string, mixed>>  $input
     * @return list<array<string, mixed>>
     */
    public static function normalizeProfiles(array $input, bool $preserveInactiveComponents = true, ?array $jurisdictions = null): array
    {
        if (count($input) > self::MAX_PROFILES) {
            throw ValidationException::withMessages([
                'tax_profiles' => 'Keep tax profiles to '.self::MAX_PROFILES.' or fewer.',
            ]);
        }

        if ($input === []) {
            throw ValidationException::withMessages([
                'tax_profiles' => 'Add at least one tax profile.',
            ]);
        }

        $seenKeys = [];
        $profiles = [];
        $defaultKey = null;

        foreach (array_values($input) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $key = self::normalizeKey((string) ($raw['key'] ?? ''), 'profile-'.($index + 1));
            if (isset($seenKeys[$key])) {
                $key = $key.'-'.($index + 1);
            }
            $seenKeys[$key] = true;

            $name = trim((string) ($raw['name'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages([
                    "tax_profiles.{$index}.name" => 'Enter a tax profile name.',
                ]);
            }

            $isActive = filter_var($raw['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $isDefault = filter_var($raw['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($isDefault && $isActive) {
                $defaultKey = $key;
            }

            $components = self::normalizeComponents(
                is_array($raw['components'] ?? null) ? $raw['components'] : [],
                $index,
                $preserveInactiveComponents,
                $jurisdictions,
            );

            if ($isActive && $components === []) {
                throw ValidationException::withMessages([
                    "tax_profiles.{$index}.components" => 'Each active tax profile needs at least one tax component.',
                ]);
            }

            $profiles[] = [
                'key' => $key,
                'name' => Str::limit($name, 64, ''),
                'is_default' => false,
                'is_active' => $isActive,
                'state' => self::nullableTrimmedString($raw['state'] ?? null, 2),
                'counties' => self::normalizeStringList($raw['counties'] ?? [], 32),
                'cities' => self::normalizeStringList($raw['cities'] ?? [], 32),
                'zip_codes' => self::normalizeZipList($raw['zip_codes'] ?? []),
                'service_area_description' => self::nullableTrimmedString($raw['service_area_description'] ?? null, 255),
                'reporting_code' => self::nullableTrimmedString($raw['reporting_code'] ?? null, 64),
                'taxable_labor' => filter_var($raw['taxable_labor'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'taxable_parts' => filter_var($raw['taxable_parts'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'taxable_shop_fees' => filter_var($raw['taxable_shop_fees'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'components' => $components,
                'catalog_schema' => self::CATALOG_SCHEMA,
            ];
        }

        if ($profiles === []) {
            throw ValidationException::withMessages([
                'tax_profiles' => 'Add at least one tax profile.',
            ]);
        }

        if ($defaultKey === null) {
            foreach ($profiles as $profile) {
                if ($profile['is_active']) {
                    $defaultKey = $profile['key'];
                    break;
                }
            }
            $defaultKey ??= $profiles[0]['key'];
        }

        foreach ($profiles as &$profile) {
            $profile['is_default'] = $profile['key'] === $defaultKey;
            if ($profile['is_default']) {
                $profile['is_active'] = true;
            }
        }
        unset($profile);

        return array_values($profiles);
    }

    /**
     * @return array<string, mixed>
     */
    public static function legacySingleProfile(ShopSettings $settings): array
    {
        $label = filled($settings->tax_label) ? (string) $settings->tax_label : 'Sales Tax';
        $rate = filled($settings->default_tax_rate) ? (string) $settings->default_tax_rate : '0';

        return [
            'key' => 'shop-default',
            'name' => $label,
            'is_default' => true,
            'is_active' => true,
            'state' => null,
            'counties' => [],
            'cities' => [],
            'zip_codes' => [],
            'service_area_description' => null,
            'reporting_code' => null,
            'taxable_labor' => (bool) $settings->taxable_labor,
            'taxable_parts' => (bool) $settings->taxable_parts,
            'taxable_shop_fees' => (bool) $settings->taxable_shop_fees,
            'components' => [[
                'id' => 'legacy-combined',
                'name' => $label,
                'rate' => BigDecimal::of($rate)->toScale(3, RoundingMode::HALF_UP)->__toString(),
                'jurisdiction_type' => 'other',
                'reporting_code' => null,
                'sort_order' => 1,
                'is_active' => true,
            ]],
            'catalog_schema' => self::CATALOG_SCHEMA,
        ];
    }

    /**
     * Build catalog profiles from the pre-multi-profile tax.update payload.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function profilesFromLegacyRequest(array $data, ShopSettings $settings): array
    {
        $existing = self::profilesFromShopSettings($settings);
        $default = collect($existing)->firstWhere('is_default', true) ?? $existing[0];
        $label = trim((string) ($data['tax_label'] ?? $default['name'] ?? 'Tax')) ?: 'Tax';
        $rate = BigDecimal::of((string) ($data['default_tax_rate'] ?? '0'))
            ->toScale(3, RoundingMode::HALF_UP)
            ->__toString();

        $components = $default['components'] ?? [];
        if (count($components) === 1) {
            $components[0]['name'] = $label;
            $components[0]['rate'] = $rate;
            $components[0]['is_active'] = true;
        } else {
            $components = [[
                'id' => (string) ($components[0]['id'] ?? 'legacy-combined'),
                'name' => $label,
                'rate' => $rate,
                'jurisdiction_type' => 'other',
                'reporting_code' => null,
                'sort_order' => 1,
                'is_active' => true,
            ]];
        }

        $default['name'] = $label;
        $default['taxable_labor'] = (bool) ($data['taxable_labor'] ?? false);
        $default['taxable_parts'] = (bool) ($data['taxable_parts'] ?? false);
        $default['taxable_shop_fees'] = (bool) ($data['taxable_shop_fees'] ?? false);
        $default['components'] = $components;
        $default['is_default'] = true;
        $default['is_active'] = true;

        $others = collect($existing)
            ->reject(fn (array $profile): bool => $profile['key'] === $default['key'])
            ->values()
            ->all();

        return self::normalizeProfiles([$default, ...$others]);
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @param  list<array<string, mixed>>|null  $jurisdictions
     * @return list<array<string, mixed>>
     */
    private static function normalizeComponents(array $input, int $profileIndex, bool $preserveInactive, ?array $jurisdictions = null): array
    {
        $jurisdictionById = self::jurisdictionIndex($jurisdictions);
        if (count($input) > self::MAX_COMPONENTS_PER_PROFILE) {
            throw ValidationException::withMessages([
                "tax_profiles.{$profileIndex}.components" => 'Keep tax components to '.self::MAX_COMPONENTS_PER_PROFILE.' or fewer per profile.',
            ]);
        }

        $seenIds = [];
        $components = [];

        foreach (array_values($input) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $isActive = filter_var($raw['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN);
            if (! $preserveInactive && ! $isActive) {
                continue;
            }

            $id = trim((string) ($raw['id'] ?? ''));
            if ($id === '' || isset($seenIds[$id])) {
                $id = (string) Str::uuid();
            }
            $seenIds[$id] = true;

            $jurisdictionId = trim((string) ($raw['jurisdiction_id'] ?? ''));
            $library = $jurisdictionId !== '' ? ($jurisdictionById[$jurisdictionId] ?? null) : null;

            $name = trim((string) ($raw['name'] ?? ($library['name'] ?? '')));
            if ($name === '' && is_array($library)) {
                $name = (string) ($library['name'] ?? '');
            }
            if ($name === '') {
                throw ValidationException::withMessages([
                    "tax_profiles.{$profileIndex}.components.{$index}.name" => 'Enter a tax component name or choose a jurisdiction.',
                ]);
            }

            $type = (string) ($raw['jurisdiction_type'] ?? ($library['jurisdiction_type'] ?? 'other'));
            if (! in_array($type, self::JURISDICTION_TYPES, true)) {
                $type = 'other';
            }

            $rateSource = (string) ($raw['rate'] ?? ($library['rate'] ?? '0'));
            try {
                $rate = BigDecimal::of($rateSource);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    "tax_profiles.{$profileIndex}.components.{$index}.rate" => 'Enter a valid tax component rate.',
                ]);
            }

            if ($rate->isNegative() || $rate->isGreaterThan(100)) {
                throw ValidationException::withMessages([
                    "tax_profiles.{$profileIndex}.components.{$index}.rate" => 'Tax component rates must be between 0 and 100.',
                ]);
            }

            $reportingCode = self::nullableTrimmedString(
                $raw['reporting_code'] ?? ($library['reporting_code'] ?? null),
                64,
            );

            if (is_array($library)) {
                $name = (string) ($library['name'] ?? $name);
                $type = (string) ($library['jurisdiction_type'] ?? $type);
                $rate = BigDecimal::of((string) ($library['rate'] ?? $rateSource));
                $reportingCode = self::nullableTrimmedString($library['reporting_code'] ?? $reportingCode, 64);
            }

            $components[] = [
                'id' => $id,
                'jurisdiction_id' => $jurisdictionId !== '' ? $jurisdictionId : null,
                'name' => Str::limit($name, 64, ''),
                'rate' => $rate->toScale(3, RoundingMode::HALF_UP)->__toString(),
                'jurisdiction_type' => $type,
                'reporting_code' => $reportingCode,
                'sort_order' => $index + 1,
                'is_active' => $isActive,
            ];
        }

        return $components;
    }

    private static function normalizeKey(string $key, string $fallback): string
    {
        $key = Str::slug($key);
        if ($key === '') {
            $key = Str::slug($fallback);
        }

        return $key !== '' ? $key : 'tax-profile';
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private static function normalizeStringList(mixed $value, int $maxItems): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\n,]+/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->map(fn ($item): string => trim((string) $item))
            ->filter()
            ->unique()
            ->take($maxItems)
            ->values()
            ->all();
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private static function normalizeZipList(mixed $value): array
    {
        return collect(self::normalizeStringList($value, 64))
            ->map(function (string $zip): ?string {
                $zip = strtoupper(preg_replace('/\s+/', '', $zip) ?? '');
                if ($zip === '') {
                    return null;
                }

                return Str::limit($zip, 16, '');
            })
            ->filter()
            ->values()
            ->all();
    }

    private static function nullableTrimmedString(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : Str::limit($trimmed, $max, '');
    }

    /**
     * Shop-level jurisdiction library (tax authorities). Tax groups (profiles) reference these.
     *
     * @return list<array<string, mixed>>
     */
    public static function jurisdictionsFromShopSettings(ShopSettings $settings): array
    {
        $stored = $settings->tax_jurisdictions;

        if (is_array($stored) && $stored !== []) {
            return self::normalizeJurisdictions($stored);
        }

        return self::jurisdictionsHarvestedFromProfiles(self::profilesFromShopSettings($settings));
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @return list<array<string, mixed>>
     */
    public static function normalizeJurisdictions(array $input, bool $strict = false): array
    {
        if ($strict && count($input) > self::MAX_JURISDICTIONS) {
            throw ValidationException::withMessages([
                'tax_jurisdictions' => 'Keep jurisdictions to '.self::MAX_JURISDICTIONS.' or fewer.',
            ]);
        }

        $seen = [];
        $out = [];

        foreach (array_values($input) as $index => $raw) {
            if (! is_array($raw)) {
                if ($strict) {
                    throw ValidationException::withMessages([
                        "tax_jurisdictions.{$index}" => 'Each jurisdiction must be a valid row.',
                    ]);
                }

                continue;
            }

            $id = trim((string) ($raw['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                if ($strict && $id !== '' && isset($seen[$id])) {
                    throw ValidationException::withMessages([
                        "tax_jurisdictions.{$index}.id" => 'Duplicate jurisdiction id.',
                    ]);
                }
                $id = (string) Str::uuid();
            }
            $seen[$id] = true;

            $name = trim((string) ($raw['name'] ?? ''));
            if ($name === '') {
                if ($strict) {
                    throw ValidationException::withMessages([
                        "tax_jurisdictions.{$index}.name" => 'Enter a jurisdiction name.',
                    ]);
                }

                continue;
            }

            $type = (string) ($raw['jurisdiction_type'] ?? 'other');
            if (! in_array($type, self::JURISDICTION_TYPES, true)) {
                $type = 'other';
            }

            try {
                $rate = BigDecimal::of((string) ($raw['rate'] ?? '0'));
            } catch (\Throwable) {
                if ($strict) {
                    throw ValidationException::withMessages([
                        "tax_jurisdictions.{$index}.rate" => 'Enter a valid jurisdiction rate.',
                    ]);
                }

                continue;
            }

            if ($rate->isNegative() || $rate->isGreaterThan(100)) {
                if ($strict) {
                    throw ValidationException::withMessages([
                        "tax_jurisdictions.{$index}.rate" => 'Jurisdiction rates must be between 0 and 100.',
                    ]);
                }

                continue;
            }

            $out[] = [
                'id' => $id,
                'name' => Str::limit($name, 64, ''),
                'rate' => $rate->toScale(3, RoundingMode::HALF_UP)->__toString(),
                'jurisdiction_type' => $type,
                'reporting_code' => self::nullableTrimmedString($raw['reporting_code'] ?? null, 64),
                'is_active' => filter_var($raw['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'sort_order' => $index + 1,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function jurisdictionIndex(?array $jurisdictions): array
    {
        if ($jurisdictions === null) {
            return [];
        }

        $index = [];
        foreach ($jurisdictions as $jurisdiction) {
            if (! is_array($jurisdiction)) {
                continue;
            }
            $id = trim((string) ($jurisdiction['id'] ?? ''));
            if ($id !== '') {
                $index[$id] = $jurisdiction;
            }
        }

        return $index;
    }

    /**
     * @return list<string>
     */
    public static function taxJurisdictionsValidationRules(string $prefix = 'tax_jurisdictions'): array
    {
        return [
            $prefix => ['nullable', 'array', 'max:'.self::MAX_JURISDICTIONS],
            $prefix.'.*.id' => ['nullable', 'string', 'max:64'],
            $prefix.'.*.name' => ['required_with:'.$prefix, 'string', 'max:64'],
            $prefix.'.*.rate' => ['required_with:'.$prefix, 'numeric', 'min:0', 'max:100'],
            $prefix.'.*.jurisdiction_type' => ['nullable', 'string', Rule::in(self::JURISDICTION_TYPES)],
            $prefix.'.*.reporting_code' => ['nullable', 'string', 'max:64'],
            $prefix.'.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $profiles
     * @param  list<array<string, mixed>>  $jurisdictions
     * @return list<array<string, mixed>>
     */
    public static function syncProfileComponentsWithJurisdictions(array $profiles, array $jurisdictions): array
    {
        return self::normalizeProfiles($profiles, preserveInactiveComponents: true, jurisdictions: $jurisdictions);
    }

    /**
     * @return list<string>
     */
    public static function referencedJurisdictionIds(ShopSettings $settings): array
    {
        $ids = [];

        foreach (self::profilesFromShopSettings($settings) as $profile) {
            if (! ($profile['is_active'] ?? true)) {
                continue;
            }
            foreach ($profile['components'] ?? [] as $component) {
                if (! is_array($component) || ! ($component['is_active'] ?? true)) {
                    continue;
                }
                self::collectJurisdictionIdsFromRow($ids, $component);
            }
        }

        \App\Ark\Operations\RepairOrders\RepairOrder::query()
            ->whereNotNull('tax_profile')
            ->select(['id', 'tax_profile'])
            ->orderBy('id')
            ->chunkById(200, function ($orders) use (&$ids): void {
                foreach ($orders as $order) {
                    $stamp = $order->tax_profile;
                    if (! is_array($stamp)) {
                        continue;
                    }
                    foreach ($stamp['components'] ?? [] as $component) {
                        if (is_array($component)) {
                            self::collectJurisdictionIdsFromRow($ids, $component);
                        }
                    }
                }
            });

        foreach (['repair_order_concerns', 'repair_order_lines'] as $table) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table) || ! \Illuminate\Support\Facades\Schema::hasColumn($table, 'financial_treatment')) {
                continue;
            }

            \Illuminate\Support\Facades\DB::table($table)
                ->whereNotNull('financial_treatment')
                ->select(['id', 'financial_treatment'])
                ->orderBy('id')
                ->chunkById(200, function ($rows) use (&$ids): void {
                    foreach ($rows as $row) {
                        $stored = json_decode((string) $row->financial_treatment, true);
                        if (! is_array($stored)) {
                            continue;
                        }
                        foreach ($stored['custom_components'] ?? [] as $component) {
                            if (is_array($component)) {
                                self::collectJurisdictionIdsFromRow($ids, $component);
                            }
                        }
                        foreach ($stored['last_resolved'] ?? [] as $component) {
                            if (is_array($component)) {
                                self::collectJurisdictionIdsFromRow($ids, $component);
                            }
                        }
                    }
                });
        }

        return array_keys($ids);
    }

    /**
     * @param  array<string, true>  $ids
     * @param  array<string, mixed>  $row
     */
    private static function collectJurisdictionIdsFromRow(array &$ids, array $row): void
    {
        foreach (['jurisdiction_id', 'id'] as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            if ($value !== '') {
                $ids[$value] = true;
            }
        }
    }

    public static function assertJurisdictionDestroyable(string $jurisdictionId, ShopSettings $settings): void
    {
        if (! in_array($jurisdictionId, self::referencedJurisdictionIds($settings), true)) {
            return;
        }

        throw ValidationException::withMessages([
            'tax_jurisdictions' => 'This jurisdiction is still referenced on a repair order, line, concern, or active tax group. Deactivate it instead of deleting.',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $profiles
     * @return list<array<string, mixed>>
     */
    public static function jurisdictionsHarvestedFromProfiles(array $profiles): array
    {
        $byId = [];

        foreach ($profiles as $profile) {
            foreach ($profile['components'] ?? [] as $component) {
                if (! is_array($component)) {
                    continue;
                }
                $id = trim((string) ($component['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $byId[$id] = [
                    'id' => $id,
                    'name' => (string) ($component['name'] ?? 'Tax'),
                    'rate' => (string) ($component['rate'] ?? '0'),
                    'jurisdiction_type' => (string) ($component['jurisdiction_type'] ?? 'other'),
                    'reporting_code' => $component['reporting_code'] ?? null,
                    'is_active' => (bool) ($component['is_active'] ?? true),
                    'sort_order' => (int) ($component['sort_order'] ?? count($byId) + 1),
                ];
            }
        }

        return self::normalizeJurisdictions(array_values($byId));
    }

    /**
     * Resolve a tax group's components to full jurisdiction rows (rates from library when linked).
     *
     * @param  array<string, mixed>  $profile
     * @param  list<array<string, mixed>>  $jurisdictions
     * @return list<array<string, mixed>>
     */
    public static function resolveGroupComponents(array $profile, array $jurisdictions): array
    {
        $byId = [];
        foreach ($jurisdictions as $jurisdiction) {
            $byId[(string) ($jurisdiction['id'] ?? '')] = $jurisdiction;
        }

        $resolved = [];
        foreach ($profile['components'] ?? [] as $index => $component) {
            if (! is_array($component)) {
                continue;
            }

            $jurisdictionId = (string) ($component['jurisdiction_id'] ?? $component['id'] ?? '');
            $library = $byId[$jurisdictionId] ?? null;
            $row = $library ?? $component;

            if (! ($row['is_active'] ?? true) && ! ($component['is_active'] ?? true)) {
                continue;
            }

            $resolved[] = [
                'id' => $jurisdictionId !== '' ? $jurisdictionId : (string) ($row['id'] ?? 'component-'.($index + 1)),
                'name' => (string) ($row['name'] ?? $component['name'] ?? 'Tax'),
                'rate' => (string) ($row['rate'] ?? $component['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($row['jurisdiction_type'] ?? $component['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $row['reporting_code'] ?? $component['reporting_code'] ?? null,
                'sort_order' => (int) ($component['sort_order'] ?? $index + 1),
                'is_active' => true,
                'jurisdiction_id' => $jurisdictionId !== '' ? $jurisdictionId : null,
            ];
        }

        return $resolved;
    }
}
