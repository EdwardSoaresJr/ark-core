<?php

use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Operations\Vendors\Actions\DeactivateVendor;
use App\Ark\Operations\Vendors\Vendor;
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
 * @return array{0: \App\Models\User, 1: \App\Ark\Operations\RepairOrders\RepairOrder, 2: RepairOrderConcern}
 */
function vendorLineWorkspace(): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Vendor line workspace',
            'observed_summary' => 'Vendor line workspace',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    return [$advisor, $repairOrder, $concern];
}

test('part line store snapshots vendor_name from vendor_id and clearing vendor_id clears the name', function (): void {
    [$advisor, $repairOrder, $concern] = vendorLineWorkspace();
    $vendor = Vendor::query()->create(['name' => 'WorldPac']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Brake pads',
            'quantity' => '1.00',
            'unit_price' => '68.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('description', 'Brake pads')
        ->firstOrFail();

    expect($line->vendor_id)->toBe($vendor->id)
        ->and($line->vendor_name)->toBe('WorldPac');

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Brake pads',
            'quantity' => '1.00',
            'unit_price' => '68.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'vendor_id' => '',
        ])
        ->assertRedirect();

    $line->refresh();
    expect($line->vendor_id)->toBeNull()
        ->and($line->vendor_name)->toBeNull();
});

test('sublet line can store vendor_id', function (): void {
    [$advisor, $repairOrder, $concern] = vendorLineWorkspace();
    $vendor = Vendor::query()->create(['name' => 'Local Machine Shop']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Sublet->value,
            'description' => 'Resurface rotors',
            'quantity' => '1.00',
            'part_cost' => '40.00',
            'unit_price' => '75.00',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('type', RepairOrderLineType::Sublet)
        ->firstOrFail();

    expect($line->vendor_id)->toBe($vendor->id)
        ->and($line->vendor_name)->toBe('Local Machine Shop');
});

test('inactive vendor stays linked on an existing line but cannot be newly selected on another line', function (): void {
    [$advisor, $repairOrder, $concern] = vendorLineWorkspace();
    $vendor = Vendor::query()->create(['name' => 'Retired Supplier']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Linked pads',
            'quantity' => '1.00',
            'unit_price' => '50.00',
            'part_cost' => '30.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    $linked = RepairOrderLine::query()->where('description', 'Linked pads')->firstOrFail();
    app(DeactivateVendor::class)->handle($vendor->fresh());

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $linked]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Linked pads',
            'quantity' => '1.00',
            'unit_price' => '55.00',
            'part_cost' => '30.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    expect($linked->fresh()->vendor_id)->toBe($vendor->id)
        ->and($linked->fresh()->vendor_name)->toBe('Retired Supplier');

    test()->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Fresh line',
            'quantity' => '1.00',
            'unit_price' => '20.00',
            'part_cost' => '10.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder))
        ->assertSessionHasErrors('vendor_id');
});