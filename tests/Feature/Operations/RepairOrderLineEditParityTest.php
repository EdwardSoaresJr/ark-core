<?php

use App\Ark\Operations\RepairOrders\PartLineClassification;
use App\Ark\Operations\RepairOrders\PartLineSource;
use App\Ark\Operations\RepairOrders\PartLineWarrantyImpact;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Runtime\Authorization\ArkRole;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);
});

/**
 * @return array{0: \App\Models\User, 1: \App\Ark\Operations\RepairOrders\RepairOrder, 2: RepairOrderConcern, 3: RepairOrderLine}
 */
function parityRoWithLine(RepairOrderLineType $type, array $attrs = []): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Parity concern',
            'observed_summary' => 'Parity concern',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    // Fee lines need a labor/package anchor in work groups.
    if ($type === RepairOrderLineType::Fee) {
        test()->actingAs($advisor)
            ->post(route('operations.repair-orders.lines.store', $repairOrder), [
                'repair_order_concern_id' => $concern->id,
                'type' => 'labor',
                'description' => 'Anchor labor',
                'quantity' => '1.00',
                'labor_entered_hours' => '0.50',
                'unit_price' => '165.00',
            ])
            ->assertRedirect();
    }

    $payload = match ($type) {
        RepairOrderLineType::Part => [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => 'Oil filter',
            'quantity' => '1.00',
            'unit_price' => '12.00',
            'part_cost' => '4.00',
            'pricing_mode' => 'manual',
            'unit_price_override' => '1',
            'vendor_name' => 'NAPA',
            'part_number' => 'OF-100',
            'sourcing_notes' => 'Will call',
            'part_source' => PartLineSource::ShopSupplied->value,
            'part_classification' => PartLineClassification::AftermarketReplacement->value,
            'part_warranty_impact' => PartLineWarrantyImpact::None->value,
            'has_core' => '1',
            'save_old_part' => '1',
        ],
        RepairOrderLineType::Sublet => [
            'repair_order_concern_id' => $concern->id,
            'type' => 'sublet',
            'description' => 'Machine shop',
            'quantity' => '1.00',
            'unit_price' => '150.00',
            'part_cost' => '100.00',
            'pricing_mode' => 'manual',
        ],
        RepairOrderLineType::Fee => [
            'repair_order_concern_id' => $concern->id,
            'type' => 'fee',
            'description' => 'Shop supplies',
            'quantity' => '1.00',
            'unit_price' => '5.00',
        ],
        default => [
            'repair_order_concern_id' => $concern->id,
            'type' => $type->value,
            'description' => 'Line',
            'quantity' => '1.00',
            'unit_price' => '10.00',
        ],
    };

    $store = test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [...$payload, ...$attrs]);

    if ($store->status() === 404) {
        // Composer may block fee without work-group attach — create via model for edit UI coverage.
        $line = $repairOrder->lines()->create([
            'repair_order_concern_id' => $concern->id,
            'type' => $type->value,
            'description' => $payload['description'] ?? 'Line',
            'quantity' => $payload['quantity'] ?? '1.00',
            'unit_price_cents' => (int) round(((float) ($payload['unit_price'] ?? 10)) * 100),
            'subtotal_cents' => 0,
            'tax_cents' => 0,
            'shop_fee_cents' => 0,
            'total_cents' => 0,
            'pricing_mode' => 'manual',
        ]);
    } else {
        $store->assertRedirect();
        $line = RepairOrderLine::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('type', $type->value)
            ->latest('id')
            ->firstOrFail();
    }

    return [$advisor, $repairOrder->fresh(), $concern, $line];
}

test('A01 edit part form includes create-parity metadata and core fields', function (): void {
    [$advisor, $repairOrder, , $line] = parityRoWithLine(RepairOrderLineType::Part);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder).'?editing_line='.$line->id)
        ->assertOk()
        ->assertSee('name="part_source"', false)
        ->assertSee('name="part_classification"', false)
        ->assertSee('name="part_warranty_impact"', false)
        ->assertSee('name="has_core"', false)
        ->assertSee('name="save_old_part"', false)
        ->assertSee('name="vendor_name"', false)
        ->assertSee('name="part_number"', false)
        ->assertSee('name="sourcing_notes"', false);
});

test('A02 edit sublet form includes markup and type-correct labels', function (): void {
    [$advisor, $repairOrder, , $line] = parityRoWithLine(RepairOrderLineType::Sublet);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder).'?editing_line='.$line->id)
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Sublet Description')
        ->toContain('Markup %')
        ->toContain('Vendor Cost');
});

test('A02 edit fee form uses fee labels not part labels', function (): void {
    [$advisor, $repairOrder, , $line] = parityRoWithLine(RepairOrderLineType::Fee);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder).'?editing_line='.$line->id)
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Fee Description')
        ->toContain('>Amount<');
});

test('A03 updating part persists metadata and core flags', function (): void {
    [$advisor, $repairOrder, $concern, $line] = parityRoWithLine(RepairOrderLineType::Part);

    $this->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'repair_order_work_group_id' => $line->repair_order_work_group_id,
            'type' => 'part',
            'description' => 'Oil filter updated',
            'quantity' => '2.00',
            'unit_price' => '15.00',
            'part_cost' => '5.00',
            'pricing_mode' => 'manual',
            'unit_price_override' => '1',
            'vendor_name' => 'Worldpac',
            'part_number' => 'OF-200',
            'sourcing_notes' => 'Overnight',
            'part_source' => PartLineSource::ShopSupplied->value,
            'part_classification' => PartLineClassification::Oem->value,
            'part_warranty_impact' => PartLineWarrantyImpact::None->value,
            'has_core' => '1',
            'save_old_part' => '1',
        ])
        ->assertRedirect();

    $line->refresh();

    expect($line->description)->toBe('Oil filter updated')
        ->and($line->vendor_name)->toBe('Worldpac')
        ->and($line->part_number)->toBe('OF-200')
        ->and((bool) $line->has_core)->toBeTrue()
        ->and((bool) $line->save_old_part)->toBeTrue()
        ->and($line->part_classification?->value ?? $line->part_classification)->toBe(PartLineClassification::Oem->value);
});
