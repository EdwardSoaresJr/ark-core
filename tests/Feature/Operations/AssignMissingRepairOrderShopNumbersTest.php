<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

function missingShopNumberRepairOrder(): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'History',
        'phone' => '7195550701',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Toyota',
        'model' => 'Tacoma',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Closed synthetic history',
    ]);

    DB::table('repair_orders')->where('id', $repairOrder->id)->update([
        'repair_order_id' => null,
        'public_id' => null,
    ]);

    return $repairOrder->fresh();
}

test('dry run reports repair orders missing shop numbers without saving', function (): void {
    $repairOrder = missingShopNumberRepairOrder();

    $this->artisan('ark:assign-missing-repair-order-shop-numbers', ['--dry-run' => true])
        ->expectsOutputToContain('Would update 1 repair order(s).')
        ->assertSuccessful();

    expect($repairOrder->fresh()->repair_order_id)->toBeNull()
        ->and($repairOrder->fresh()->public_id)->toBeNull();
});

test('missing shop numbers are assigned so the repair order can be opened', function (): void {
    $kept = RepairOrder::query()->create([
        'customer_id' => Customer::query()->create([
            'first_name' => 'Kept',
            'last_name' => 'Number',
            'phone' => '7195550702',
        ])->id,
        'vehicle_id' => Vehicle::query()->create([
            'customer_id' => Customer::query()->latest('id')->value('id'),
            'year' => 2018,
            'make' => 'Honda',
            'model' => 'Civic',
        ])->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Already numbered',
    ]);
    $missing = missingShopNumberRepairOrder();

    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.repair-orders.index'))
        ->assertOk()
        ->assertSee('/app/repair-orders/'.$kept->repair_order_id, false)
        ->assertSee('Closed synthetic history');

    $this->artisan('ark:assign-missing-repair-order-shop-numbers')
        ->expectsOutputToContain('Updated 1 repair order(s).')
        ->assertSuccessful();

    $missing->refresh();
    $kept->refresh();

    expect($missing->repair_order_id)->toBeInt()
        ->and($missing->repair_order_id)->toBeGreaterThan($kept->repair_order_id)
        ->and($missing->public_id)->not->toBeEmpty()
        ->and($kept->repair_order_id)->not->toBeNull();

    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.repair-orders.show', $missing))
        ->assertOk()
        ->assertSee('RO #'.$missing->repair_order_id);

    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.repair-orders.index'))
        ->assertOk()
        ->assertSee('/app/repair-orders/'.$missing->repair_order_id, false);
});
