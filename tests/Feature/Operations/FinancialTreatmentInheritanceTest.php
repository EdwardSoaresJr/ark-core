<?php

use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\EstimatePricing\FinancialTreatmentResolver;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);

    $settings = ShopSettings::current();
    $settings->forceFill([
        'tax_enabled' => true,
        'tax_label' => 'Sales Tax',
        'default_tax_rate' => '10.000',
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'shop_fee_enabled' => true,
        'shop_fee_mode' => 'percent',
        'shop_fee_rate' => '5.000',
        'shop_fee_applies_to' => 'both',
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Shop default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ], [
            'key' => 'state-only',
            'name' => 'State only',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
    ])->save();
});

/**
 * @return array{0: mixed, 1: \App\Ark\Operations\RepairOrders\RepairOrder, 2: RepairOrderConcern, 3: RepairOrderLine, 4: RepairOrderLine}
 */
function financialFixtureWithPartAndLabor(): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Financial concern',
            'observed_summary' => 'Financial concern',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'labor',
            'description' => 'Labor',
            'quantity' => '1.00',
            'labor_entered_hours' => '1.00',
            'unit_price' => '100.00',
        ])
        ->assertRedirect();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => 'Part',
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'unit_price_override' => '1',
        ])
        ->assertRedirect();

    $labor = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('type', RepairOrderLineType::Labor->value)
        ->latest('id')
        ->firstOrFail();
    $part = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('type', RepairOrderLineType::Part->value)
        ->latest('id')
        ->firstOrFail();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    return [$advisor, $repairOrder->fresh(['lines', 'concerns', 'customer']), $concern->fresh(), $labor->fresh(), $part->fresh()];
}

test('T01 parts inherit taxable shop defaults while labor stays non-taxable', function (): void {
    [, , , $labor, $part] = financialFixtureWithPartAndLabor();

    expect((int) $labor->tax_cents)->toBe(0)
        ->and((int) $part->tax_cents)->toBe(1000); // 10% of $100
});

test('T02 changing one part to non-taxable does not affect other parts', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => 'Other part',
            'quantity' => '1.00',
            'unit_price' => '50.00',
            'part_cost' => '20.00',
            'pricing_mode' => 'manual',
            'unit_price_override' => '1',
        ])
        ->assertRedirect();

    $other = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('description', 'Other part')
        ->firstOrFail();

    $part->update([
        'financial_treatment' => (new FinancialTreatment(taxMode: FinancialTreatment::TAX_NON_TAXABLE))->toArray(),
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(0)
        ->and((int) $other->fresh()->tax_cents)->toBe(500);
});

test('T03 selecting an alternate tax group on a line changes only that line', function (): void {
    [, $repairOrder, , , $part] = financialFixtureWithPartAndLabor();

    $part->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'state-only',
        ))->toArray(),
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(400); // 4% of $100
});

test('T04 concern tax override applies to inheriting lines', function (): void {
    [, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    $concern->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'state-only',
        ))->toArray(),
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(400);
});

test('T05 line override inside concern override wins', function (): void {
    [, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    $concern->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'state-only',
        ))->toArray(),
    ]);
    $part->update([
        'financial_treatment' => (new FinancialTreatment(taxMode: FinancialTreatment::TAX_NON_TAXABLE))->toArray(),
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(0);
});

test('T06 restoring inherit returns shop treatment', function (): void {
    [, $repairOrder, , , $part] = financialFixtureWithPartAndLabor();

    $part->update([
        'financial_treatment' => (new FinancialTreatment(taxMode: FinancialTreatment::TAX_NON_TAXABLE))->toArray(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    expect((int) $part->fresh()->tax_cents)->toBe(0);

    $part->update(['financial_treatment' => null]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(1000);
});

test('F03 excluding a part from shop fee removes its contribution', function (): void {
    [, $repairOrder, , $labor, $part] = financialFixtureWithPartAndLabor();

    expect((int) $part->shop_fee_cents)->toBeGreaterThan(0);

    $part->update([
        'financial_treatment' => (new FinancialTreatment(shopFeeMode: FinancialTreatment::FEE_EXCLUDE))->toArray(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->shop_fee_cents)->toBe(0)
        ->and((int) $labor->fresh()->shop_fee_cents)->toBeGreaterThan(0);
});

test('A01 custom tax treatment is rejected without pricing or settings authority', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    test()->actingAs($technician)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $part->description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
            'financial_custom_components' => [[
                'id' => 'state',
                'jurisdiction_id' => 'state',
                'included' => true,
                'rate' => '3.500',
            ]],
        ])
        ->assertForbidden();

    $settingsManager = User::factory()->create();
    $settingsManagerPermissions = collect(config('ark-permissions.roles.'.ArkRole::Advisor->value))
        ->reject(fn (string $permission): bool => $permission === ArkCapability::PricingOverride->value)
        ->push(ArkCapability::SettingsManage->value)
        ->unique()
        ->map(fn (string $permission): Permission => Permission::findByName($permission))
        ->all();
    $settingsManager->givePermissionTo($settingsManagerPermissions);

    test()->actingAs($settingsManager)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $part->description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
            'financial_custom_components' => [[
                'id' => 'state',
                'jurisdiction_id' => 'state',
                'included' => true,
                'rate' => '3.500',
            ]],
        ])
        ->assertRedirect();

    expect(data_get($part->fresh()->financial_treatment, 'tax_mode'))->toBe(FinancialTreatment::TAX_CUSTOM)
        ->and((int) $part->fresh()->tax_cents)->toBe(350);

    test()->actingAs($advisor);
});

test('T07 custom treatment calculates included jurisdictions and rejects empty custom matrix', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $part->description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
            'financial_custom_components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'included' => true, 'rate' => '2.500'],
                ['id' => 'city', 'jurisdiction_id' => 'city', 'included' => false],
            ],
        ])
        ->assertRedirect();

    expect((int) $part->fresh()->tax_cents)->toBe(250);

    $treatment = FinancialTreatment::fromRequest(\Illuminate\Http\Request::create('/', 'POST', [
        'financial_tax_selection' => 'custom',
        'financial_custom_components' => [],
    ]));

    expect(fn (): mixed => $treatment->assertValidForPersist(ShopSettings::current()))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('T08 inactive or unknown custom jurisdictions are rejected on save', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $part->description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
            'financial_custom_components' => [[
                'id' => 'missing',
                'jurisdiction_id' => 'missing',
                'included' => true,
                'rate' => '1.000',
            ]],
        ])
        ->assertSessionHasErrors('financial_custom_components.0');

    ShopSettings::current()->update([
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => false],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
    ]);

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $part->description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
            'financial_custom_components' => [[
                'id' => 'state',
                'jurisdiction_id' => 'state',
                'included' => true,
                'rate' => '4.000',
            ]],
        ])
        ->assertSessionHasErrors('financial_custom_components.0');
});

test('T09 unrelated line edits preserve authorized custom treatment components', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    $part->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_CUSTOM,
            customComponents: [[
                'id' => 'state',
                'jurisdiction_id' => 'state',
                'included' => true,
                'rate' => '3.250',
            ]],
        ))->toStoredOverrides(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => 'Renamed part only',
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'financial_tax_selection' => 'custom',
        ])
        ->assertRedirect();

    $stored = $part->fresh()->financial_treatment;
    expect(data_get($stored, 'tax_mode'))->toBe(FinancialTreatment::TAX_CUSTOM)
        ->and(data_get($stored, 'custom_components.0.rate'))->toBe('3.250')
        ->and((int) $part->fresh()->tax_cents)->toBe(325);
});

test('C01 concern tax override applies while line override wins inside the concern', function (): void {
    [, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();

    $concern->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'state-only',
        ))->toArray(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    expect((int) $part->fresh()->tax_cents)->toBe(400);

    $part->update([
        'financial_treatment' => (new FinancialTreatment(taxMode: FinancialTreatment::TAX_NON_TAXABLE))->toArray(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    expect((int) $part->fresh()->tax_cents)->toBe(0);
});

test('F01 fee include override collects shop fee and taxes it when taxable_shop_fees is enabled', function (): void {
    ShopSettings::current()->update([
        'taxable_shop_fees' => true,
        'shop_fee_applies_to' => 'labor',
    ]);

    [, $repairOrder, , $labor, $part] = financialFixtureWithPartAndLabor();

    expect((int) $part->fresh()->shop_fee_cents)->toBe(0)
        ->and((int) $labor->fresh()->shop_fee_cents)->toBeGreaterThan(0);

    $part->update([
        'financial_treatment' => (new FinancialTreatment(shopFeeMode: FinancialTreatment::FEE_INCLUDE))->toArray(),
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    $part = $part->fresh();
    $fee = (int) $part->shop_fee_cents;
    expect($fee)->toBeGreaterThan(0)
        ->and((int) $part->tax_cents)->toBe(1000 + (int) round($fee * 0.10));
});

test('F02 allocated shop fee rollup lines never receive shop fee or tax allocations', function (): void {
    ShopSettings::current()->update([
        'shop_fee_enabled' => false,
    ]);

    [, $repairOrder, $concern] = array_slice(financialFixtureWithPartAndLabor(), 0, 3);

    $rollup = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Fee,
        'description' => 'Shop supplies',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'tax_cents' => 0,
        'shop_fee_cents' => 0,
        'total_cents' => 0,
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    $rollup = $rollup->fresh();
    expect($rollup)->not->toBeNull()
        ->and($rollup->isAllocatedShopFeeRollupLine())->toBeTrue()
        ->and((int) $rollup->shop_fee_cents)->toBe(0)
        ->and((int) $rollup->tax_cents)->toBe(0);
});

test('R3 concern financial options preview sums line taxes instead of hardcoding zero', function (): void {
    [, $repairOrder, $concern, $labor, $part] = financialFixtureWithPartAndLabor();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    $concern = $concern->fresh(['lines']);
    $part = $part->fresh();
    $labor = $labor->fresh();

    $expected = (int) $part->tax_cents + (int) $labor->tax_cents;
    expect($expected)->toBeGreaterThan(0);

    $options = app(\App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter::class)
        ->forLine($repairOrder->fresh(['customer']), $concern, null);

    expect((int) $options['preview_tax_cents'])->toBe($expected)
        ->and($options['selected_tax_value'])->toBe('inherit')
        ->and(collect($options['tax_options'])->pluck('value')->all())->not->toContain('inherit_concern');
});

test('R3 concern aggregate financial preview matches calculator across taxable lines', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    $part = $part->fresh();
    $expected = (int) $repairOrder->fresh(['lines'])->lines
        ->reject(fn ($line) => $line->type?->isNote() || $line->isAllocatedShopFeeRollupLine())
        ->sum(fn ($line) => (int) $line->tax_cents);

    expect($expected)->toBeGreaterThan(0);

    $response = test()->actingAs($advisor)
        ->postJson(route('operations.repair-orders.lines.financial-preview', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'preview_scope' => 'concern',
            'financial_tax_selection' => 'inherit',
            'financial_shop_fee_mode' => 'inherit',
        ])
        ->assertOk()
        ->json();

    expect((int) $response['tax_cents'])->toBe($expected)
        ->and($response['breakdown'])->not->toBeEmpty();

    // Changing concern treatment to non-taxable must zero lines that inherit concern/shop default.
    $nonTaxable = test()->actingAs($advisor)
        ->postJson(route('operations.repair-orders.lines.financial-preview', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'preview_scope' => 'concern',
            'financial_tax_selection' => 'non_taxable',
            'financial_shop_fee_mode' => 'inherit',
        ])
        ->assertOk()
        ->json();

    expect((int) $nonTaxable['tax_cents'])->toBe(0);
});

test('P01 financial preview matches calculator tax cents for tax group selection changes', function (): void {
    [$advisor, $repairOrder, $concern, , $part] = financialFixtureWithPartAndLabor();
    $calculator = app(EstimateTotalsCalculator::class);
    $resolver = app(FinancialTreatmentResolver::class);
    $settings = ShopSettings::current();

    $previewPayload = [
        'repair_order_concern_id' => $concern->id,
        'repair_order_line_id' => $part->id,
        'type' => 'part',
        'quantity' => '1.00',
        'unit_price' => '100.00',
        'financial_tax_selection' => 'group:state-only',
    ];

    $response = test()->actingAs($advisor)
        ->postJson(route('operations.repair-orders.lines.financial-preview', $repairOrder), $previewPayload)
        ->assertOk()
        ->json();

    $part->financial_treatment = (new FinancialTreatment(
        taxMode: FinancialTreatment::TAX_GROUP,
        taxGroupKey: 'state-only',
    ))->toStoredOverrides();
    $part->setRelation('concern', $concern);
    $part->setRelation('repairOrder', $repairOrder);

    $pricingContext = $repairOrder->pricingContext($settings);
    $taxSettings = $calculator->settingsWithTaxOverlay($repairOrder, $settings, $pricingContext->taxProfile());
    $resolved = $resolver->resolve(
        $repairOrder,
        $concern,
        $part,
        $settings,
        $pricingContext->taxProfile(),
        shopFeeEligibleByPolicy: true,
    );
    [$expectedTax, $expectedBreakdown] = $calculator->previewTaxCentsForLine(
        $part,
        10000,
        (int) $part->shop_fee_cents,
        $taxSettings,
        $pricingContext->shopFeeProfile(),
        $resolved,
    );

    expect((int) $response['tax_cents'])->toBe($expectedTax)
        ->and(collect($response['breakdown'])->pluck('tax_cents')->all())
        ->toBe(collect($expectedBreakdown)->pluck('tax_cents')->all());
});

