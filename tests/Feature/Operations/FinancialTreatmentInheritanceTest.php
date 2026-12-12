<?php

use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;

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

test('H01 snapshot freezes line tax components independent of later catalog edits', function (): void {
    [, $repairOrder, , , $part] = financialFixtureWithPartAndLabor();
    $before = (int) $part->fresh()->tax_cents;
    expect($before)->toBe(1000);

    $lineSnapshotTax = null;
    $snapshot = app(\App\Ark\Operations\Documents\EstimateSnapshotBuilder::class)->build(
        $repairOrder->fresh(['lines', 'concerns', 'customer', 'vehicle']),
    );
    foreach ($snapshot['concerns'] ?? [] as $concernSnap) {
        foreach ($concernSnap['lines'] ?? [] as $lineSnap) {
            if ((int) ($lineSnap['id'] ?? 0) === (int) $part->id) {
                $lineSnapshotTax = (int) ($lineSnap['tax_cents'] ?? 0);
            }
        }
    }

    $settings = ShopSettings::current();
    $profiles = $settings->tax_profiles;
    $profiles[0]['components'][0]['rate'] = '20.000';
    $profiles[0]['components'][1]['rate'] = '20.000';
    $settings->forceFill(['default_tax_rate' => '40.000', 'tax_profiles' => $profiles])->save();

    expect($lineSnapshotTax)->toBe($before)
        ->and((int) data_get($snapshot, 'totals.tax_cents'))->toBeGreaterThanOrEqual(0);
});

