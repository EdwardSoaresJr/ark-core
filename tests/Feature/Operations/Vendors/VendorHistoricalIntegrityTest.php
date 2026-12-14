<?php

use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLinePricing;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Operations\Vendors\Actions\DeactivateVendor;
use App\Ark\Operations\Vendors\Actions\UpsertVendor;
use App\Ark\Operations\Vendors\ResolveLineVendor;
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
function vendorIntegrityWorkspace(): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Vendor integrity workspace',
            'observed_summary' => 'Vendor integrity workspace',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    return [$advisor, $repairOrder, $concern];
}

test('renaming a vendor does not rewrite historical vendor_name when an unrelated field is edited', function (): void {
    [$advisor, $repairOrder, $concern] = vendorIntegrityWorkspace();
    $vendor = Vendor::query()->create(['name' => 'WorldPac Original']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Pads historical',
            'quantity' => '1.00',
            'unit_price' => '68.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()->where('description', 'Pads historical')->firstOrFail();
    expect($line->vendor_name)->toBe('WorldPac Original');

    app(UpsertVendor::class)->handle(['name' => 'WorldPac Denver Hub'], $vendor->fresh());
    expect($vendor->fresh()->name)->toBe('WorldPac Denver Hub');

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Pads historical (note)',
            'quantity' => '1.00',
            'unit_price' => '68.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
            'vendor_name' => 'WorldPac Denver Hub',
        ])
        ->assertRedirect();

    $line->refresh();
    expect($line->vendor_id)->toBe($vendor->id)
        ->and($line->vendor_name)->toBe('WorldPac Original')
        ->and($line->description)->toBe('Pads historical (note)')
        ->and($line->unit_price_cents)->toBe(6800)
        ->and($line->part_cost_cents)->toBe(4000);
});

test('explicitly selecting a different vendor updates id and acquisition snapshot to the current directory name', function (): void {
    [$advisor, $repairOrder, $concern] = vendorIntegrityWorkspace();
    $first = Vendor::query()->create(['name' => 'NAPA Counter']);
    $second = Vendor::query()->create(['name' => 'RockAuto']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Switch vendor part',
            'quantity' => '1.00',
            'unit_price' => '50.00',
            'part_cost' => '25.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $first->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()->where('description', 'Switch vendor part')->firstOrFail();

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Switch vendor part',
            'quantity' => '1.00',
            'unit_price' => '50.00',
            'part_cost' => '25.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $second->id,
        ])
        ->assertRedirect();

    $line->refresh();
    expect($line->vendor_id)->toBe($second->id)
        ->and($line->vendor_name)->toBe('RockAuto')
        ->and($line->unit_price_cents)->toBe(5000)
        ->and($line->part_cost_cents)->toBe(2500);
});

test('vendor-only change does not reprice a matrix-priced part', function (): void {
    [$advisor, $repairOrder, $concern] = vendorIntegrityWorkspace();
    $first = Vendor::query()->create(['name' => 'Matrix Vendor A']);
    $second = Vendor::query()->create(['name' => 'Matrix Vendor B']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Matrix pads',
            'quantity' => '2.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'matrix',
            'vendor_id' => $first->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()->where('description', 'Matrix pads')->firstOrFail();
    $before = [
        'unit' => $line->unit_price_cents,
        'cost' => $line->part_cost_cents,
        'matrix_key' => $line->pricing_matrix_key,
        'matrix_name' => $line->pricing_matrix_name,
        'qty' => (string) $line->quantity,
        'mode' => $line->pricing_mode,
    ];

    expect($before['unit'])->toBeGreaterThan(0);

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Matrix pads',
            'quantity' => $before['qty'],
            'part_cost' => number_format(((int) $before['cost']) / 100, 2, '.', ''),
            'unit_price' => number_format(((int) $before['unit']) / 100, 2, '.', ''),
            'pricing_mode' => 'matrix',
            'pricing_matrix_key' => $before['matrix_key'],
            'pricing_matrix_explicit' => true,
            'vendor_id' => $second->id,
        ])
        ->assertRedirect();

    $line->refresh();
    expect($line->vendor_id)->toBe($second->id)
        ->and($line->vendor_name)->toBe('Matrix Vendor B')
        ->and($line->unit_price_cents)->toBe($before['unit'])
        ->and($line->part_cost_cents)->toBe($before['cost'])
        ->and($line->pricing_matrix_key)->toBe($before['matrix_key'])
        ->and((string) $line->quantity)->toBe($before['qty']);
});

test('legacy vendor_name without vendor_id exact-matches active directory and preserves unresolved names', function (): void {
    $known = Vendor::query()->create(['name' => 'Exact Match Supply']);
    $resolver = app(ResolveLineVendor::class);

    $matched = $resolver->forLine(['vendor_name' => 'exact match supply']);
    expect($matched['vendor_id'])->toBe($known->id)
        ->and($matched['vendor_name'])->toBe('exact match supply');

    $unresolved = $resolver->forLine(['vendor_name' => 'Unlisted Jobber 99']);
    expect($unresolved['vendor_id'])->toBeNull()
        ->and($unresolved['vendor_name'])->toBe('Unlisted Jobber 99');
});

test('legacy acquisition name change clears a stale vendor_id that no longer matches', function (): void {
    $original = Vendor::query()->create(['name' => 'Old Jobber']);
    $line = new RepairOrderLine([
        'vendor_id' => $original->id,
        'vendor_name' => 'Old Jobber',
    ]);

    $resolved = app(ResolveLineVendor::class)->forLine(
        ['vendor_name' => 'Brand New Importer'],
        $line,
    );

    expect($resolved['vendor_id'])->toBeNull()
        ->and($resolved['vendor_name'])->toBe('Brand New Importer');
});

test('legacy import does not auto-create vendors and deactivated vendors stay linked on open-save', function (): void {
    [$advisor, $repairOrder, $concern] = vendorIntegrityWorkspace();
    $vendor = Vendor::query()->create(['name' => 'Deactivate Later']);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Keep inactive link',
            'quantity' => '1.00',
            'unit_price' => '33.00',
            'part_cost' => '20.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    $line = RepairOrderLine::query()->where('description', 'Keep inactive link')->firstOrFail();
    app(DeactivateVendor::class)->handle($vendor->fresh());
    expect(Vendor::query()->where('name_normalized', 'never created importer')->exists())->toBeFalse();

    $beforeCount = Vendor::query()->count();
    $pricing = app(RepairOrderLinePricing::class)->attributesFor([
        'type' => RepairOrderLineType::Part->value,
        'description' => 'Imported only',
        'quantity' => '1.00',
        'part_cost' => '10.00',
        'unit_price' => '15.00',
        'pricing_mode' => 'manual',
        'repair_order_concern_id' => $concern->id,
        'vendor_name' => 'Never Created Importer',
    ], $repairOrder);

    expect($pricing['vendor_id'])->toBeNull()
        ->and($pricing['vendor_name'])->toBe('Never Created Importer')
        ->and(Vendor::query()->count())->toBe($beforeCount);

    test()->actingAs($advisor)
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part->value,
            'description' => 'Keep inactive link',
            'quantity' => '1.00',
            'unit_price' => '33.00',
            'part_cost' => '20.00',
            'pricing_mode' => 'manual',
            'vendor_id' => $vendor->id,
        ])
        ->assertRedirect();

    expect($line->fresh()->vendor_id)->toBe($vendor->id)
        ->and($line->fresh()->vendor_name)->toBe('Deactivate Later');
});
